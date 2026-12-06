<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter;

use WD\AI\Provider\Exception\ProviderException;
use WD\AI\Provider\Response;
use WD\AI\Support\Json;

/**
 * Base class of provider adapters.
 *
 * An adapter describes one API family: metadata, default settings, the settings
 * schema and supported capabilities. Provider instances are declared in the
 * `providers` configuration section and reference an adapter by ID.
 */
abstract class AbstractAdapter
{
	public const CAPABILITY_REASONING = 'reasoning';

	public const CAPABILITY_STREAMING = 'streaming';

	public const CAPABILITY_STRUCTURED_OUTPUT = 'structured_output';

	public const CAPABILITY_TOOLS = 'tools';

	public const CAPABILITY_VISION = 'vision';

	/**
	 * Adapter ID, for example `openai`.
	 * @return string
	 */
	abstract public static function getId(): string;

	/**
	 * Human readable adapter title.
	 * @return string
	 */
	abstract public static function getTitle(): string;

	/**
	 * Default settings of an instance.
	 * @return array<string, mixed>
	 */
	abstract public static function getDefaults(): array;

	/**
	 * JSON Schema of the instance settings.
	 * @return array<string, mixed>
	 */
	abstract public static function getConfigSchema(): array;

	/**
	 * Description written for the administrator.
	 * @return string
	 */
	public static function getDescription(): string
	{
		return '';
	}

	/**
	 * Capabilities supported by the adapter.
	 * @return list<string>
	 */
	public static function getCapabilities(): array
	{
		return [];
	}

	/**
	 * Check several instances of the adapter can be created.
	 * @return bool
	 */
	public static function isMultiInstance(): bool
	{
		return false;
	}

	/**
	 * Check capabilities can be chosen for an instance.
	 *
	 * Only adapters with an arbitrary endpoint need this.
	 *
	 * @return bool
	 */
	public static function isCapabilitiesConfigurable(): bool
	{
		return false;
	}

	/**
	 * Check the adapter requires an API key.
	 * @return bool
	 */
	public static function requiresKey(): bool
	{
		return true;
	}

	/**
	 * Check the instance requires an API key.
	 *
	 * @param array<string, mixed> $settings
	 * @return bool
	 */
	public static function requiresKeyFor(array $settings): bool
	{
		if (array_key_exists('requires_key', $settings)) {
			return (bool)$settings['requires_key'];
		}

		return static::requiresKey();
	}

	/**
	 * HTTP headers of a provider request.
	 *
	 * Additional headers from the settings replace default headers
	 * case-insensitively, so an explicit `Authorization` wins over the
	 * generated bearer token.
	 *
	 * @param string $key
	 * @param array<string, mixed> $settings
	 * @return array<string, string>
	 */
	public static function getHeaders(string $key, array $settings = []): array
	{
		$headers = ['Accept' => 'application/json'];

		if ($key !== '') {
			$headers['Authorization'] = 'Bearer ' . $key;
		}

		return self::mergeCustomHeaders($headers, $settings);
	}

	/**
	 * Merge configured HTTP headers into an adapter header set.
	 *
	 * @param array<string, string> $headers
	 * @param array<string, mixed> $settings
	 * @return array<string, string>
	 */
	protected static function mergeCustomHeaders(array $headers, array $settings): array
	{
		$custom = is_array($settings['headers'] ?? null) ? $settings['headers'] : [];

		foreach ($custom as $name => $value) {
			if (!is_string($name) || !is_string($value) || $name === '') {
				continue;
			}

			foreach (array_keys($headers) as $existing) {
				if (strcasecmp($existing, $name) === 0) {
					unset($headers[$existing]);
				}
			}

			$headers[$name] = $value;
		}

		return $headers;
	}

	/**
	 * Embedded adapter icon as a base64 WebP payload.
	 */
	protected const ICON_WEBP = '';

	/**
	 * Get the adapter icon as a WebP data URL.
	 *
	 * Icons are embedded into the adapter class and must be WebP.
	 *
	 * @return string|null
	 */
	public static function getIcon(): ?string
	{
		$icon = trim(static::ICON_WEBP);

		if ($icon === '') {
			return null;
		}

		$data = base64_decode($icon, true);

		if (
			!is_string($data)
			|| substr($data, 0, 4) !== 'RIFF'
			|| substr($data, 8, 4) !== 'WEBP'
		) {
			return null;
		}

		return 'data:image/webp;base64,' . $icon;
	}

	/**
	 * Get known models of the adapter.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function getModels(): array
	{
		return [];
	}

	/**
	 * Get the balance endpoint URL.
	 *
	 * @param array<string, mixed> $settings
	 * @return string|null
	 */
	public static function getBalanceEndpoint(array $settings): ?string
	{
		unset($settings);

		return null;
	}

	/**
	 * Parse a provider balance response.
	 *
	 * @param string $body
	 * @return array<string, mixed>|null
	 */
	public static function parseBalance(string $body): ?array
	{
		unset($body);

		return null;
	}

	/**
	 * Extract a human-readable message from a provider error response.
	 *
	 * The default implementation supports the OpenAI-compatible
	 * `error.message` shape and a plain `error` string. Adapters with a
	 * different format must override this method.
	 *
	 * @param string $body
	 * @return string|null
	 */
	public static function parseError(string $body): ?string
	{
		try {
			$data = Json::decode($body);
		} catch (\Throwable) {
			return null;
		}

		if (!is_array($data)) {
			return null;
		}

		$error = $data['error'] ?? null;

		if (is_string($error)) {
			$error = trim($error);

			return $error === '' ? null : $error;
		}

		if (is_array($error) && is_string($error['message'] ?? null)) {
			$message = trim($error['message']);

			return $message === '' ? null : $message;
		}

		if (is_string($data['message'] ?? null)) {
			$message = trim($data['message']);

			return $message === '' ? null : $message;
		}

		return null;
	}

	/**
	 * Get the provider registration URL.
	 *
	 * @return string|null
	 */
	public static function getRegistrationUrl(): ?string
	{
		return null;
	}

	/**
	 * Build the models endpoint URL.
	 *
	 * @param array<string, mixed> $settings
	 * @return string
	 */
	public static function getModelsEndpoint(array $settings): string
	{
		$baseUrl = is_string($settings['base_url'] ?? null) ? $settings['base_url'] : '';

		return rtrim($baseUrl, '/') . '/models';
	}

	/**
	 * Parse a provider models response.
	 *
	 * The default implementation expects the OpenAI-compatible `data[]` shape.
	 *
	 * @param string $body
	 * @throws ProviderException
	 * @return list<array<string, mixed>>
	 */
	public static function parseModels(string $body): array
	{
		try {
			$data = Json::decode($body);
		} catch (\Throwable $error) {
			throw new ProviderException('Provider returned an invalid models response.', 0, $error);
		}

		$items = is_array($data) ? ($data['data'] ?? null) : null;

		if (!is_array($items)) {
			throw new ProviderException('Provider returned an unexpected models response.');
		}

		$models = [];

		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}

			$id = is_string($item['id'] ?? null) ? $item['id'] : '';

			if ($id === '') {
				continue;
			}

			$models[] = [
				'context_window' => is_int($item['context_window'] ?? null) ? $item['context_window'] : null,
				'id' => $id,
				'max_output_tokens' => is_int($item['max_output_tokens'] ?? null) ? $item['max_output_tokens'] : null,
				'name' => is_string($item['name'] ?? null) ? $item['name'] : '',
			];
		}

		return $models;
	}

	/**
	 * Get the default model of the adapter.
	 * @return string
	 */
	public static function getDefaultModel(): string
	{
		$models = static::getModels();

		foreach ($models as $model) {
			if (($model['default'] ?? false) === true && is_string($model['id'] ?? null)) {
				return $model['id'];
			}
		}

		$first = $models[0]['id'] ?? '';

		return is_string($first) ? $first : '';
	}

	/**
	 * Get capabilities of a known model.
	 *
	 * An empty list means the model has no declared capabilities; use
	 * `getModels()` to distinguish it from an unknown model.
	 *
	 * @return list<string>
	 */
	public static function getModelCapabilities(string $model): array
	{
		foreach (static::getModels() as $item) {
			if (($item['id'] ?? null) !== $model || !is_array($item['capabilities'] ?? null)) {
				continue;
			}

			return array_values(array_filter($item['capabilities'], 'is_string'));
		}

		return [];
	}

	/**
	 * Build the chat completions endpoint URL.
	 *
	 * @param array<string, mixed> $settings
	 * @return string
	 */
	public static function getEndpoint(array $settings): string
	{
		$baseUrl = is_string($settings['base_url'] ?? null) ? $settings['base_url'] : '';

		return rtrim($baseUrl, '/') . '/chat/completions';
	}

	/**
	 * Build the chat request payload.
	 *
	 * @param array<string, mixed> $settings
	 * @param list<array<string, mixed>> $messages
	 * @param list<array<string, mixed>> $tools
	 * @return array<string, mixed>
	 */
	public static function buildRequest(array $settings, array $messages, array $tools = []): array
	{
		$payload = [
			'max_tokens' => (int)($settings['max_tokens'] ?? 16384),
			'messages' => $messages,
			'model' => (string)($settings['model'] ?? ''),
			'temperature' => (float)($settings['temperature'] ?? 0.7),
		];

		if ($tools !== []) {
			$payload['tool_choice'] = 'auto';
			$payload['tools'] = $tools;
		}

		return $payload;
	}

	/**
	 * Parse the provider response.
	 *
	 * @param array<string, mixed> $data
	 * @throws ProviderException
	 * @return Response
	 */
	public static function parseResponse(array $data): Response
	{
		$choice = is_array($data['choices'][0] ?? null) ? $data['choices'][0] : [];
		$message = is_array($choice['message'] ?? null) ? $choice['message'] : [];
		$content = $message['content'] ?? null;
		$reasoningContent = $message['reasoning_content'] ?? '';
		$usage = is_array($data['usage'] ?? null) ? $data['usage'] : [];
		$input = (int)($usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0);
		$output = (int)($usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0);
		$total = (int)($usage['total_tokens'] ?? 0);

		if ($total <= 0 && ($input > 0 || $output > 0)) {
			$total = $input + $output;
		}

		return new Response(
			text: is_string($content) ? trim($content) : '',
			toolCalls: self::parseToolCalls(is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : []),
			usage: [
				'input' => $input,
				'output' => $output,
				'total' => $total,
			],
			finishReason: is_string($choice['finish_reason'] ?? null) ? $choice['finish_reason'] : '',
			raw: $data,
			reasoningContent: is_string($reasoningContent) ? $reasoningContent : '',
		);
	}

	/**
	 * @param array<mixed> $toolCalls
	 * @return list<array{id: string, name: string, arguments: array<mixed>}>
	 */
	private static function parseToolCalls(array $toolCalls): array
	{
		$result = [];

		foreach ($toolCalls as $call) {
			if (!is_array($call)) {
				continue;
			}

			$function = is_array($call['function'] ?? null) ? $call['function'] : [];
			$name = is_string($function['name'] ?? null) ? $function['name'] : '';

			if ($name === '') {
				continue;
			}

			$result[] = [
				'arguments' => self::parseArguments($function['arguments'] ?? []),
				'id' => is_string($call['id'] ?? null) ? $call['id'] : '',
				'name' => $name,
			];
		}

		return $result;
	}

	/**
	 * @return array<mixed>
	 */
	private static function parseArguments(mixed $arguments): array
	{
		if (is_string($arguments)) {
			$decoded = json_decode($arguments, true);
			$arguments = is_array($decoded) ? $decoded : [];
		}

		return is_array($arguments) ? $arguments : [];
	}
}
