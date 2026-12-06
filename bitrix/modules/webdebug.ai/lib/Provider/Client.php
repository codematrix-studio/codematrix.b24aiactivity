<?php

declare(strict_types=1);

namespace WD\AI\Provider;

use Throwable;

use WD\AI\Audit\ExecutionContext;
use WD\AI\Audit\ProviderLog;
use WD\AI\Http\Exception\HttpException;
use WD\AI\Http\TransportError;
use WD\AI\Http\UrlPolicy;
use WD\AI\Provider\Adapter\AbstractAdapter;
use WD\AI\Support\Json;
use WD\AI\Provider\Exception\ProviderException;

/**
 * Sends chat requests to a provider instance through its adapter.
 *
 * The API key is resolved from the instance settings and never leaves the
 * request headers.
 */
final class Client
{
	private const RETRY_DELAY_MICROSECONDS = 500_000;

	private const MAX_AUTO_TOKENS = 32768;

	private const RETRY_TARGET_TOKENS = 16384;

	public function __construct(
		private readonly Manager $manager,
		private readonly Registry $registry,
		private readonly ProviderLog $log,
		private readonly UrlPolicy $urlPolicy = new UrlPolicy(),
	) {
	}

	/**
	 * Fetch the provider account balance.
	 *
	 * Returns null when the adapter has no balance endpoint or the request
	 * fails. Balance refresh must not break the chat.
	 *
	 * @param string|null $instanceId
	 * @return array<string, mixed>|null
	 */
	public function balance(?string $instanceId = null): ?array
	{
		if ($instanceId === null || $instanceId === '') {
			$instanceId = $this->manager->getDefaultId();
		}

		if ($instanceId === '') {
			return null;
		}

		$settings = $this->manager->getInstance($instanceId);

		if ($settings === null) {
			return null;
		}

		$class = $this->registry->get((string)($settings['adapter'] ?? ''));

		if ($class === null) {
			return null;
		}

		$endpoint = $class::getBalanceEndpoint($settings);

		if ($endpoint === null || $endpoint === '') {
			return null;
		}

		$key = $this->manager->getKey($instanceId) ?? '';

		if ($key === '' && $class::requiresKeyFor($settings)) {
			return null;
		}

		try {
			$data = $this->get(
				$endpoint,
				$class::getHeaders($key, $settings),
				min(10, max(1, (int)($settings['timeout'] ?? 10))),
				$this->manager->getProxyConfig($instanceId, $settings)
			);

			if ($data['status'] < 200 || $data['status'] >= 300) {
				return null;
			}

			$balance = $class::parseBalance($data['body']);
		} catch (Throwable) {
			return null;
		}

		return $this->normalizeBalance($balance);
	}

	/**
	 * @param array<string, mixed>|null $balance
	 * @return array<string, mixed>|null
	 */
	private function normalizeBalance(?array $balance): ?array
	{
		if ($balance === null) {
			return null;
		}

		$amount = isset($balance['AMOUNT']) ? trim((string)$balance['AMOUNT']) : '';
		$currency = isset($balance['CURRENCY']) ? trim((string)$balance['CURRENCY']) : '';

		if ($amount === '' || $currency === '') {
			return null;
		}

		return [
			'AMOUNT' => $amount,
			'AVAILABLE' => $this->optionalBalanceValue($balance['AVAILABLE'] ?? null),
			'CURRENCY' => $currency,
			'RESERVED' => $this->optionalBalanceValue($balance['RESERVED'] ?? null),
			'SPENT' => $this->optionalBalanceValue($balance['SPENT'] ?? null),
			'UPDATED_AT' => $this->optionalBalanceValue($balance['UPDATED_AT'] ?? null),
		];
	}

	private function optionalBalanceValue(mixed $value): ?string
	{
		if ($value === null) {
			return null;
		}

		$value = trim((string)$value);

		return $value === '' ? null : $value;
	}

	/**
	 * Send a GET request.
	 *
	 * @param array<string, string> $headers
	 * @throws ProviderException
	 * @return array{status: int, body: string}
	 */
	private function get(string $endpoint, array $headers, int $timeout, ProxyConfig $proxy): array
	{
		return $this->request('GET', $endpoint, $headers, '', $timeout, $proxy);
	}

	/**
	 * Send a chat request.
	 *
	 * @param list<array<string, mixed>> $messages
	 * @param ExecutionContext $context
	 * @param list<array<string, mixed>> $tools Tool definitions in the OpenAI format
	 * @throws ProviderException
	 * @return Response
	 */
	public function chat(
		array $messages,
		ExecutionContext $context,
		array $tools = [],
		?string $instanceId = null,
		?string $model = null,
	): Response {
		if ($instanceId === null || $instanceId === '') {
			$instanceId = $this->manager->getDefaultId();
		}

		if ($instanceId === '') {
			throw new ProviderException('Provider instance is not configured.');
		}

		$settings = $this->manager->getInstance($instanceId);

		if ($settings === null) {
			throw new ProviderException("Provider instance `{$instanceId}` is not found.");
		}

		$class = $this->registry->get((string)($settings['adapter'] ?? ''));

		if ($class === null) {
			throw new ProviderException("Provider adapter of `{$instanceId}` is not found.");
		}

		$key = $this->manager->getKey($instanceId);

		if ($key === null && $class::requiresKeyFor($settings)) {
			throw new ProviderException("API key of provider `{$instanceId}` is not configured.");
		}

		$key ??= '';

		if ($key !== '' && !Secrets::isValidKey($key)) {
			throw new ProviderException(
				"API key of provider `{$instanceId}` contains spaces or line breaks. Save it again."
			);
		}

		$headers = $class::getHeaders($key, $settings);
		$proxy = $this->manager->getProxyConfig($instanceId, $settings);

		if (($settings['model'] ?? '') === '' && ($model === null || $model === '')) {
			throw new ProviderException("Model of provider `{$instanceId}` is not configured.");
		}

		$payload = $class::buildRequest($settings, $messages, $tools);

		if ($model !== null && $model !== '') {
			$payload['model'] = $model;
		}

		try {
			$data = $this->send($class, $class::getEndpoint($settings), $headers, $payload, $settings, $proxy);
			$response = $class::parseResponse($data);
		} catch (Throwable $error) {
			$this->log->request($context, $instanceId, $payload, null, 0, $error->getMessage());

			throw $error;
		}

		$logId = $this->log->request(
			$context,
			$instanceId,
			$payload,
			$data,
			$response->usage['total'],
			null
		);
		$response = $response->withLogId($logId);

		if ($response->finishReason === 'length') {
			$retryPayload = self::raiseTokenLimit($payload);

			if ($retryPayload !== null) {
				try {
					$data = $this->send(
						$class,
						$class::getEndpoint($settings),
						$headers,
						$retryPayload,
						$settings,
						$proxy
					);
					$response = $class::parseResponse($data);
				} catch (Throwable $error) {
					$this->log->request(
						$context,
						$instanceId,
						$retryPayload,
						null,
						0,
						$error->getMessage()
					);

					throw $error;
				}

				$logId = $this->log->request(
					$context,
					$instanceId,
					$retryPayload,
					$data,
					$response->usage['total'],
					null
				);
				$response = $response->withLogId($logId);
			}
		}

		return $response;
	}

	/**
	 * Raise the output budget once after a truncated response.
	 *
	 * @param array<string, mixed> $payload
	 * @return array<string, mixed>|null
	 */
	private static function raiseTokenLimit(array $payload): ?array
	{
		$current = max(1, (int)($payload['max_tokens'] ?? 0));
		$next = min(self::MAX_AUTO_TOKENS, max($current * 2, self::RETRY_TARGET_TOKENS));

		if ($next <= $current) {
			return null;
		}

		$payload['max_tokens'] = $next;

		return $payload;
	}

	/**
	 * Send the request with retries on transport errors and temporary failures.
	 *
	 * @param class-string<AbstractAdapter> $class
	 * @param array<string, string> $headers
	 * @param array<string, mixed> $payload
	 * @param array<string, mixed> $settings
	 * @throws ProviderException
	 * @return array<string, mixed>
	 */
	private function send(
		string $class,
		string $endpoint,
		array $headers,
		array $payload,
		array $settings,
		ProxyConfig $proxy,
	): array {
		$timeout = max(1, (int)($settings['timeout'] ?? 30));
		$retries = max(0, (int)($settings['retries'] ?? 5));
		$body = Json::encode($payload);
		$attempt = 0;

		while (true) {
			$response = $this->request('POST', $endpoint, $headers, $body, $timeout, $proxy);

			if ($response['status'] >= 200 && $response['status'] < 300) {
				$data = $this->decode($response['body']);

				return $data;
			}

			if ($attempt >= $retries || !self::isRetryable($response['status'])) {
				throw new ProviderException(self::buildErrorMessage($class, $response['status'], $response['body']));
			}

			$attempt++;
			usleep(self::RETRY_DELAY_MICROSECONDS * $attempt);
		}
	}

	/**
	 * @param array<string, string> $headers
	 * @throws ProviderException
	 * @return array{status: int, body: string}
	 */
	private function request(
		string $method,
		string $endpoint,
		array $headers,
		string $body,
		int $timeout,
		ProxyConfig $proxy,
	): array {
		try {
			$this->urlPolicy->assertAllowed($endpoint, UrlPolicy::CONTEXT_PROVIDER);
		} catch (HttpException $error) {
			throw new ProviderException($error->getMessage(), 0, $error);
		}

		$privateIp = $this->urlPolicy->allowsPrivate($endpoint, UrlPolicy::CONTEXT_PROVIDER);
		$http = $proxy->createClient([
			'privateIp' => $privateIp,
			'redirect' => false,
			'socketTimeout' => $timeout,
			'streamTimeout' => $timeout,
		]);

		foreach ($headers as $name => $value) {
			$http->setHeader($name, $value);
		}

		$http->setHeader('Content-Type', 'application/json');

		if ($method === 'GET') {
			$http->get($endpoint);
		} else {
			$http->post($endpoint, $body);
		}

		$errors = $http->getError();

		if ($errors !== []) {
			throw new ProviderException(TransportError::describe($errors));
		}

		if (!$privateIp) {
			$peer = $http->getPeerAddress();

			if (!is_string($peer) || $peer === '') {
				throw new ProviderException('The remote address of the provider cannot be verified.');
			}

			try {
				$this->urlPolicy->assertPublicPeer($endpoint, UrlPolicy::CONTEXT_PROVIDER, $peer);
			} catch (HttpException $error) {
				throw new ProviderException($error->getMessage(), 0, $error);
			}
		}

		return [
			'body' => (string)$http->getResult(),
			'status' => (int)$http->getStatus(),
		];
	}

	/**
	 * @throws ProviderException
	 * @return array<string, mixed>
	 */
	private function decode(string $body): array
	{
		try {
			$data = Json::decode($body);
		} catch (Throwable $error) {
			throw new ProviderException('Provider returned an invalid JSON response.', 0, $error);
		}

		if (!is_array($data)) {
			throw new ProviderException('Provider returned an unexpected response.');
		}

		return $data;
	}

	/**
	 * Check the response status allows a retry.
	 * @return bool
	 */
	private static function isRetryable(int $status): bool
	{
		return $status === 0 || $status === 429 || $status >= 500;
	}

	private static function buildErrorMessage(string $class, int $status, string $body): string
	{
		$parsed = $class::parseError($body);

		if ($parsed !== null) {
			return $parsed;
		}

		$details = trim($body);

		if (mb_strlen($details) > 4000) {
			$details = mb_substr($details, 0, 4000) . '…';
		}

		return $details !== ''
			? $details
			: "Provider request failed with HTTP status {$status}.";
	}
}
