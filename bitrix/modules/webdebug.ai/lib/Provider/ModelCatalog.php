<?php

declare(strict_types=1);

namespace WD\AI\Provider;

use InvalidArgumentException;
use Throwable;

use Bitrix\Main\Data\Cache;

use WD\AI\Bitrix\User;
use WD\AI\Http\Exception\HttpException;
use WD\AI\Http\TransportError;
use WD\AI\Http\UrlPolicy;
use WD\AI\Provider\Adapter\AbstractAdapter;
use WD\AI\Provider\Exception\ProviderException;

/**
 * Provider model catalog.
 *
 * Known models come from the adapter, the live list is requested from the
 * provider `/models` endpoint and cached for an hour. Unknown models stay
 * usable but get no native tool support.
 */
final class ModelCatalog
{
	private const CACHE_DIR = '/wd_ai/providers';

	private const CACHE_TTL = 3600;

	private const CHECK_TIMEOUT = 5;

	public function __construct(
		private readonly Registry $adapters,
		private readonly Manager $providers,
		private readonly Settings $settings,
		private readonly UrlPolicy $urlPolicy = new UrlPolicy(),
	) {
	}

	/**
	 * Get the merged model list of an instance.
	 *
	 * @throws InvalidArgumentException
	 * @throws ProviderException
	 * @return list<array<string, mixed>>
	 */
	public function get(string $instanceId, bool $refresh = false): array
	{
		$settings = $this->providers->getInstance($instanceId);

		if ($settings === null) {
			throw new InvalidArgumentException("Provider instance `{$instanceId}` is not found.");
		}

		$class = $this->adapters->get((string)($settings['adapter'] ?? ''));

		if ($class === null) {
			throw new InvalidArgumentException("Provider adapter of `{$instanceId}` is not found.");
		}

		$models = $class::getModels();

		if (!$this->providers->hasSecret($instanceId) && $class::requiresKeyFor($settings)) {
			return self::merge($models, $this->cached($instanceId));
		}

		$live = $refresh ? $this->fetch($instanceId, $settings) : $this->cached($instanceId);

		return self::merge($class::getModels(), $live);
	}

	/**
	 * Check unsaved settings, for example from the provider form.
	 *
	 * @param array<string, mixed> $data
	 * @param string $instanceId Instance used to resolve a stored key
	 * @param string|null $key Key from the form; overrides the stored key
	 * @throws InvalidArgumentException
	 * @return array{
	 *     ok: bool,
	 *     message: string,
	 *     models: int|null,
	 *     balance: array<string, mixed>|null,
	 *     request: array{method: string, url: string, status: int, response: string}|null
	 * }
	 */
	public function checkSettings(array $data, string $instanceId = '', ?string $key = null): array
	{
		$instanceId = $this->reusableInstance($instanceId, $data);
		$settings = $this->settings->normalize($this->providers->resolveHeaders($instanceId, $data));
		$settings['timeout'] = self::CHECK_TIMEOUT;

		return $this->checkSettingsInternal($instanceId, $settings, $key);
	}

	/**
	 * Build the model list for unsaved settings.
	 *
	 * The list is always requested live; a provider failure is returned as an error.
	 *
	 * @param array<string, mixed> $data
	 * @param string $instanceId Instance used to resolve a stored key
	 * @param string|null $key Key from the form; overrides the stored key
	 * @throws InvalidArgumentException
	 * @return list<array<string, mixed>>
	 */
	public function listSettings(array $data, string $instanceId = '', ?string $key = null): array
	{
		$instanceId = $this->reusableInstance($instanceId, $data);
		$settings = $this->settings->normalize($this->providers->resolveHeaders($instanceId, $data));
		$settings['timeout'] = self::CHECK_TIMEOUT;

		$class = $this->adapters->get((string)($settings['adapter'] ?? ''));

		if ($class === null) {
			throw new InvalidArgumentException("Provider adapter of `{$instanceId}` is not found.");
		}

		$known = $class::getModels();
		$resolvedKey = $key !== null && $key !== '' ? $key : $this->storedKey($instanceId);

		$response = $this->requestModels($instanceId, $settings, $resolvedKey);
		$status = $response['status'];

		if ($status < 200 || $status >= 300) {
			throw new ProviderException(
				self::failureMessage($class, 'Provider models request', $status, $response['body'])
			);
		}

		$live = $class::parseModels($response['body']);

		return self::mergeKnown($known, $live);
	}

	/**
	 * Merge static metadata only into models actually returned by the provider.
	 *
	 * @param list<array<string, mixed>> $known
	 * @param list<array<string, mixed>> $live
	 * @return list<array<string, mixed>>
	 */
	private static function mergeKnown(array $known, array $live): array
	{
		$liveIds = [];

		foreach ($live as $item) {
			$id = is_string($item['id'] ?? null) ? $item['id'] : '';

			if ($id !== '') {
				$liveIds[$id] = true;
			}
		}

		$known = array_values(array_filter(
			$known,
			static fn(array $item): bool => isset($liveIds[(string)($item['id'] ?? '')])
		));

		return self::merge($known, $live);
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return array{
	 *     ok: bool,
	 *     message: string,
	 *     models: int|null,
	 *     balance: array<string, mixed>|null,
	 *     request: array{method: string, url: string, status: int, response: string}|null
	 * }
	 */
	private function checkSettingsInternal(
		string $instanceId,
		array $settings,
		?string $key,
	): array {
		$result = [
			'balance' => null,
			'message' => '',
			'models' => null,
			'ok' => false,
			'request' => null,
		];

		$class = $this->adapters->get((string)($settings['adapter'] ?? ''));

		if ($class === null) {
			$result['message'] = "Provider adapter of `{$instanceId}` is not found.";

			return $result;
		}

		$balanceEndpoint = $class::getBalanceEndpoint($settings);

		if ($balanceEndpoint !== null && $balanceEndpoint !== '') {
			return $this->checkBalance($instanceId, $settings, $key, $class, $balanceEndpoint);
		}

		return $this->checkModels($instanceId, $settings, $key, $class);
	}

	/**
	 * Check connection using the models endpoint.
	 *
	 * @param array<string, mixed> $settings
	 * @param class-string<AbstractAdapter> $class
	 * @return array{
	 *     ok: bool,
	 *     message: string,
	 *     models: int|null,
	 *     balance: array<string, mixed>|null,
	 *     request: array{method: string, url: string, status: int, response: string}|null
	 * }
	 */
	private function checkModels(
		string $instanceId,
		array $settings,
		?string $key,
		string $class,
	): array {
		$result = [
			'balance' => null,
			'message' => '',
			'models' => null,
			'ok' => false,
			'request' => null,
		];

		$maskedError = !User::isAdmin() && $this->urlPolicy->allowsPrivate(
			$class::getModelsEndpoint($settings),
			UrlPolicy::CONTEXT_PROVIDER
		);

		try {
			$response = $this->requestModels($instanceId, $settings, $key);
		} catch (ProviderException $error) {
			$result['message'] = $maskedError ? 'Provider connection failed.' : $error->getMessage();

			return $result;
		}

		$masked = $response['private'] && !User::isAdmin();

		$result['request'] = [
			'method' => 'GET',
			'response' => $masked ? '' : self::truncate($response['body']),
			'status' => $response['status'],
			'url' => $masked ? self::maskUrl($response['url']) : $response['url'],
		];

		if ($response['status'] < 200 || $response['status'] >= 300) {
			$result['message'] = $masked
				? 'Provider models request failed with HTTP status ' . $response['status'] . '.'
				: self::failureMessage(
					$class,
					'Provider models request',
					$response['status'],
					$response['body']
				);

			return $result;
		}

		try {
			$data = $class::parseModels($response['body']);
		} catch (Throwable) {
			$result['message'] = 'Provider returned an invalid JSON response.';

			return $result;
		}

		$result['message'] = '';
		$result['models'] = count($data);
		$result['ok'] = true;

		return $result;
	}

	/**
	 * Check connection using the balance endpoint.
	 *
	 * @param array<string, mixed> $settings
	 * @param class-string<AbstractAdapter> $class
	 * @return array{
	 *     ok: bool,
	 *     message: string,
	 *     models: int|null,
	 *     balance: array<string, mixed>|null,
	 *     request: array{method: string, url: string, status: int, response: string}|null
	 * }
	 */
	private function checkBalance(
		string $instanceId,
		array $settings,
		?string $key,
		string $class,
		string $endpoint,
	): array {
		$result = [
			'balance' => null,
			'message' => '',
			'models' => null,
			'ok' => false,
			'request' => null,
		];

		$maskedError = !User::isAdmin() && $this->urlPolicy->allowsPrivate(
			$endpoint,
			UrlPolicy::CONTEXT_PROVIDER
		);

		try {
			$response = $this->requestUrl($instanceId, $settings, $key, $endpoint);
		} catch (ProviderException $error) {
			$result['message'] = $maskedError ? 'Provider connection failed.' : $error->getMessage();

			return $result;
		}

		$masked = $response['private'] && !User::isAdmin();

		$result['request'] = [
			'method' => 'GET',
			'response' => $masked ? '' : self::truncate($response['body']),
			'status' => $response['status'],
			'url' => $masked ? self::maskUrl($response['url']) : $response['url'],
		];

		if ($response['status'] < 200 || $response['status'] >= 300) {
			$result['message'] = $masked
				? 'Provider balance request failed with HTTP status ' . $response['status'] . '.'
				: self::failureMessage(
					$class,
					'Provider balance request',
					$response['status'],
					$response['body']
				);

			return $result;
		}

		try {
			$balance = $class::parseBalance($response['body']);
		} catch (Throwable) {
			$result['message'] = 'Provider returned an invalid balance response.';

			return $result;
		}

		if ($balance === null) {
			return $this->checkModels($instanceId, $settings, $key, $class);
		}

		if (is_string($balance['ERROR'] ?? null) && $balance['ERROR'] !== '') {
			$result['message'] = $balance['ERROR'];

			return $result;
		}

		$amount = trim((string)($balance['AVAILABLE'] ?? $balance['AMOUNT'] ?? ''));
		$currency = trim((string)($balance['CURRENCY'] ?? ''));

		$result['balance'] = $balance;
		$result['ok'] = true;
		$result['message'] = $amount === '' || $currency === ''
			? 'OK'
			: $amount . ' ' . $currency;

		return $result;
	}

	/**
	 * Keep the saved instance only when the settings point to it.
	 *
	 * @param array<string, mixed> $data
	 * @return string
	 */
	private function reusableInstance(string $instanceId, array $data): string
	{
		return $this->providers->isSameEndpoint($instanceId, $data) ? $instanceId : '';
	}

	/**
	 * Resolve a key only for a confirmed saved instance.
	 *
	 * @return string|null
	 */
	private function storedKey(string $instanceId): ?string
	{
		return $instanceId === '' ? null : $this->providers->getKey($instanceId);
	}

	/**
	 * Request the model list without parsing it.
	 *
	 * @param array<string, mixed> $settings
	 * @param string|null $overrideKey
	 * @throws ProviderException
	 * @return array{url: string, status: int, body: string, private: bool}
	 */
	private function requestModels(
		string $instanceId,
		array $settings,
		?string $overrideKey = null,
	): array {
		$class = $this->adapters->get((string)($settings['adapter'] ?? ''));

		if ($class === null) {
			throw new ProviderException("Provider adapter of `{$instanceId}` is not found.");
		}

		return $this->requestUrl(
			$instanceId,
			$settings,
			$overrideKey,
			$class::getModelsEndpoint($settings)
		);
	}

	/**
	 * Request a provider GET endpoint without parsing the response.
	 *
	 * @param array<string, mixed> $settings
	 * @param string|null $overrideKey
	 * @throws ProviderException
	 * @return array{url: string, status: int, body: string, private: bool}
	 */
	private function requestUrl(
		string $instanceId,
		array $settings,
		?string $overrideKey,
		string $url,
	): array {
		$class = $this->adapters->get((string)($settings['adapter'] ?? ''));

		if ($class === null) {
			throw new ProviderException("Provider adapter of `{$instanceId}` is not found.");
		}

		$key = $overrideKey !== null && $overrideKey !== ''
			? $overrideKey
			: $this->storedKey($instanceId);

		$providerName = $instanceId !== '' ? "provider `{$instanceId}`" : 'provider';

		if ($key === null && $class::requiresKeyFor($settings)) {
			throw new ProviderException("API key of {$providerName} is not configured.");
		}

		$key ??= '';

		if ($key !== '' && !Secrets::isValidKey($key)) {
			throw new ProviderException(
				"API key of {$providerName} contains spaces or line breaks. Save it again."
			);
		}

		$timeout = max(1, (int)($settings['timeout'] ?? 30));

		try {
			$this->urlPolicy->assertAllowed($url, UrlPolicy::CONTEXT_PROVIDER);
		} catch (HttpException $error) {
			throw new ProviderException($error->getMessage(), 0, $error);
		}

		$proxy = $this->providers->getProxyConfig($instanceId, $settings);
		$privateIp = $this->urlPolicy->allowsPrivate($url, UrlPolicy::CONTEXT_PROVIDER);
		$http = $proxy->createClient([
			'privateIp' => $privateIp,
			'redirect' => false,
			'socketTimeout' => $timeout,
			'streamTimeout' => $timeout,
		]);

		foreach ($class::getHeaders($key, $settings) as $name => $value) {
			$http->setHeader($name, $value);
		}

		$http->get($url);
		$errors = $http->getError();

		if ($errors !== []) {
			throw new ProviderException(TransportError::describe($errors));
		}

		if ($privateIp) {
			return [
				'body' => (string)$http->getResult(),
				'private' => true,
				'status' => (int)$http->getStatus(),
				'url' => $url,
			];
		}

		// The resolved address is checked after the connection attempt to
		// catch DNS rebinding between validation and the actual request.
		$peer = $http->getPeerAddress();

		if (!is_string($peer) || $peer === '') {
			throw new ProviderException('The remote address of the provider cannot be verified.');
		}

		try {
			$this->urlPolicy->assertPublicPeer($url, UrlPolicy::CONTEXT_PROVIDER, $peer);
		} catch (HttpException $error) {
			throw new ProviderException($error->getMessage(), 0, $error);
		}

		return [
			'body' => (string)$http->getResult(),
			'private' => false,
			'status' => (int)$http->getStatus(),
			'url' => $url,
		];
	}

	/**
	 * Limit the provider response shown in the interface.
	 */
	private static function truncate(string $value): string
	{
		return mb_strlen($value) > 4000
			? mb_substr($value, 0, 4000) . '…'
			: $value;
	}

	/**
	 * Hide the host and port of a private provider URL.
	 */
	private static function maskUrl(string $url): string
	{
		return preg_replace('~//[^/]+~', '//***', $url, 1) ?? $url;
	}

	/**
	 * @param class-string<AbstractAdapter> $class
	 */
	private static function failureMessage(
		string $class,
		string $label,
		int $status,
		string $body,
	): string {
		$parsed = $class::parseError($body);

		if ($parsed !== null) {
			return $parsed;
		}

		$details = trim($body);

		if ($details !== '') {
			return self::truncate($details);
		}

		return $label . ' failed with HTTP status ' . $status . '.';
	}

	/**
	 * Resolve capabilities of a model.
	 *
	 * Returns null when the model is unknown and the adapter declares its own
	 * models, so the caller must use conservative defaults.
	 *
	 * @return list<string>|null
	 */
	public function capabilities(string $adapterId, string $model, string $instanceId): ?array
	{
		$class = $this->adapters->get($adapterId);

		if ($class === null) {
			return null;
		}

		$known = self::find($class::getModels(), $model);

		if ($known !== null) {
			return self::normalizeCapabilities($known['capabilities'] ?? null);
		}

		if ($class::getModels() === []) {
			return self::normalizeCapabilities($class::getCapabilities());
		}

		$live = self::find($this->cached($instanceId), $model);

		return $live === null
			? null
			: self::normalizeCapabilities($live['capabilities'] ?? null);
	}

	/**
	 * Get the cached live model list.
	 * @return list<array<string, mixed>>
	 */
	public function cached(string $instanceId): array
	{
		$cache = Cache::createInstance();

		if (!$cache->initCache(self::CACHE_TTL, self::cacheKey($instanceId), self::CACHE_DIR)) {
			return [];
		}

		$vars = $cache->getVars();
		$models = is_array($vars) ? ($vars['models'] ?? null) : null;

		return is_array($models) ? array_values(array_filter($models, 'is_array')) : [];
	}

	/**
	 * Merge the adapter models with the provider list.
	 *
	 * @param list<array<string, mixed>> $known
	 * @param list<array<string, mixed>> $live
	 * @return list<array<string, mixed>>
	 */
	public static function merge(array $known, array $live): array
	{
		$liveById = [];

		foreach ($live as $item) {
			$id = is_string($item['id'] ?? null) ? $item['id'] : '';

			if ($id !== '') {
				$liveById[$id] = $item;
			}
		}

		$result = [];

		foreach ($known as $item) {
			$id = is_string($item['id'] ?? null) ? $item['id'] : '';

			if ($id === '') {
				continue;
			}

			$result[$id] = self::normalizeModel($item, $liveById[$id] ?? null, true);
			unset($liveById[$id]);
		}

		foreach ($liveById as $id => $item) {
			$result[$id] = self::normalizeModel(['id' => $id], $item, false);
		}

		return array_values($result);
	}

	/**
	 * Request the model list from the provider and cache it.
	 *
	 * @param array<string, mixed> $settings
	 * @throws ProviderException
	 * @return list<array<string, mixed>>
	 */
	private function fetch(string $instanceId, array $settings): array
	{
		$class = $this->adapters->get((string)($settings['adapter'] ?? ''));

		if ($class === null) {
			throw new ProviderException("Provider adapter of `{$instanceId}` is not found.");
		}

		$response = $this->requestModels($instanceId, $settings);
		$status = $response['status'];
		$body = $response['body'];

		if ($status < 200 || $status >= 300) {
			throw new ProviderException(
				self::failureMessage($class, 'Provider models request', $status, $body)
			);
		}

		$models = $class::parseModels($body);

		$this->store($instanceId, $models);

		return $models;
	}

	/**
	 * @param list<array<string, mixed>> $models
	 * @return void
	 */
	private function store(string $instanceId, array $models): void
	{
		$cache = Cache::createInstance();

		if ($cache->startDataCache(self::CACHE_TTL, self::cacheKey($instanceId), self::CACHE_DIR)) {
			$cache->endDataCache(['models' => $models]);
		}
	}

	/**
	 * @param array<string, mixed> $base
	 * @param array<string, mixed>|null $live
	 * @return array<string, mixed>
	 */
	private static function normalizeModel(array $base, ?array $live, bool $known): array
	{
		$id = (string)($base['id'] ?? '');
		$title = is_string($base['title'] ?? null) && $base['title'] !== '' ? $base['title'] : $id;
		$contextWindow = is_int($base['context_window'] ?? null) ? $base['context_window'] : null;
		$maxOutput = is_int($base['max_output_tokens'] ?? null) ? $base['max_output_tokens'] : null;
		$capabilities = $base['capabilities'] ?? null;

		if (!is_array($capabilities) && $live !== null) {
			$capabilities = $live['capabilities'] ?? null;
		}

		if ($live !== null) {
			if (is_string($live['name'] ?? null) && $live['name'] !== '') {
				$title = $live['name'];
			}

			if (is_int($live['context_window'] ?? null)) {
				$contextWindow = $live['context_window'];
			}

			if (is_int($live['max_output_tokens'] ?? null)) {
				$maxOutput = $live['max_output_tokens'];
			}
		}

		return [
			'capabilities' => self::normalizeCapabilities($capabilities),
			'context_window' => $contextWindow,
			'id' => $id,
			'known' => $known,
			'max_output_tokens' => $maxOutput,
			'title' => $title,
		];
	}

	/**
	 * @param array<mixed> $models
	 * @return array<string, mixed>|null
	 */
	private static function find(array $models, string $id): ?array
	{
		foreach ($models as $item) {
			if (is_array($item) && ($item['id'] ?? null) === $id) {
				return $item;
			}
		}

		return null;
	}

	/**
	 * @return list<string>
	 */
	private static function normalizeCapabilities(mixed $capabilities): array
	{
		return is_array($capabilities)
			? array_values(array_filter($capabilities, 'is_string'))
			: [];
	}

	private static function cacheKey(string $instanceId): string
	{
		return 'models_' . md5($instanceId);
	}
}
