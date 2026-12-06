<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter\Ollama;

use Throwable;

use WD\AI\Localization\Loc;
use WD\AI\Plugin\Api\Provider\AbstractProvider;
use WD\AI\Provider\Exception\ProviderException;
use WD\AI\Provider\Response;
use WD\AI\Support\Json;

/**
 * Native Ollama API.
 */
final class Ollama extends AbstractProvider
{
	protected const ICON_WEBP = 'UklGRr4DAABXRUJQVlA4TLEDAAAvP8APEGUgaNs2MX/a234IETEBHaEyfmkKOkqKJFu2m4bwIXjazRC0'
		. '1e5DEAQx8IdgBl8MDEEQBEEM/CDk4t177mACEQ6x7Q2jIAwhKEM4hBrcDK4Gm8HOYGdwCEUIQhDeCZBV'
		. '23bQWktCJBwJkRAJOHhx0Di4OCgOqAPq4EhAwpEQCfsDCOUpiOj/BCSmS8PpsRSAsjyml0zsbXcqhpXb'
		. 'vo3NRzNZGXIHm49moXbKZd6axcpYI/3ZUMkF3prz4e7u3YzD3V/vTmjHNCfNNxcR8WLsxUXEB29O4DPJ'
		. 'TTOMo98JjilOcE+xaFcwg3LHwAzaGdYEN+0ObAH4mAPhkHoL95AP3S+YNEEba1Alg62Dc8CbfoMmfSGP'
		. 'ZdikBq2HoyR1YYJN6oDU1zZN7RMS0KUVpoKWFUWxgEsy8MJldUiSHHIB/4JB1WCXlLldJAVYBUdHqpGQ'
		. 'VE7K37rO5Xfa1nJSzrBfZNepG5AlOeQhzIbUtQk+29KAfxr8B7TFVyhj2nYyqFcui4YLl20M86RmxVhc'
		. '1Rs6kUjYqVeAXFt96+ZaW80AdQx7IuGuzUBx/TwMaGOuREKVVuClR/8AH1IJSdlg0sMFbAjpVVrB4qme'
		. 'wIcMszRB1eMzTEMuTynB/pxDGvKzKgFJ/2GCGLHUgJ3sde6S+lISpPI59LnGid1QzIgEs7QlLu0jVUj9'
		. 'kG/UA9LhCxTNYO+Q9tVg1gR8Dgn6r5TAJQWwOrx0+QfuQEjaIennFaokxezKvCT1iJDUKFpnl6QKdUyV'
		. 'HHCdBoSkDJOkngidOuBDyiqpQOonTpGkLdkuSRk/CYOqYctTW4D9ZMcOSqajXezAMubnqhm8dNoTfpjf'
		. 'hxXTeYM8ZholhxRnmkmuS0/8XfQEPuQlSzNUXRcoi7v7UiDrusI8JBOqMsFaUGPwpcEVphGVSLgqGbyi'
		. 'eE+llDK9u0Z3sBF3ImGvGETpx3HDnkgk9P+kEolEwtxsHzNONt2bYFv3hXKl5Slh9hq0dRXalSvRtOmO'
		. 'QzosM9gulGwlHJ3DRUR7ao74gK6R6Pu3uInAn/kS8VtHJYpSt95FsD3jRBxaWlYSjtZdhOnhEnHTciTq'
		. 'rsaDiPWpJeJBw0yM+gKHiIinekQcAN/EuAWvIn7R479EvAIrMdOXu4ir555EvMA3Mde8iXi27lnEH67E'
		. '7McjHU92SD8eifnJ1NW6q/yTiaVfh1r1r78cidXSpVdo05bYUBpqljZtiV3tvmpMueyJvaWX6bHUSVke'
		. 'lyET0wEA';

	public static function getId(): string
	{
		return 'ollama';
	}

	public static function getTitle(): string
	{
		return 'Ollama';
	}

	public static function getDescription(): string
	{
		return (string)Loc::getMessage('DESCRIPTION', class: static::class);
	}

	public static function getDefaults(): array
	{
		return [
			'adapter' => self::getId(),
			'base_url' => 'http://localhost:11434',
			'capabilities' => [
				self::CAPABILITY_TOOLS,
				self::CAPABILITY_STREAMING,
			],
			'max_tokens' => 4096,
			'model' => '',
			'requires_key' => false,
			'retries' => 5,
			'temperature' => 0.7,
			'timeout' => 60,
		];
	}

	public static function isCapabilitiesConfigurable(): bool
	{
		return true;
	}

	public static function requiresKey(): bool
	{
		return false;
	}

	public static function getCapabilities(): array
	{
		return [
			self::CAPABILITY_TOOLS,
			self::CAPABILITY_STREAMING,
		];
	}

	public static function getModels(): array
	{
		return [];
	}

	public static function getConfigSchema(): array
	{
		return [
			'properties' => [
				'base_url' => [
					'description' => (string)Loc::getMessage('BASE_URL', class: static::class),
					'format' => 'uri',
					'type' => 'string',
				],
				'max_tokens' => [
					'maximum' => 100000,
					'minimum' => 1,
					'type' => 'integer',
				],
				'model' => [
					'description' => (string)Loc::getMessage('MODEL', class: static::class),
					'type' => 'string',
				],
				'retries' => [
					'maximum' => 5,
					'minimum' => 0,
					'type' => 'integer',
				],
				'temperature' => [
					'maximum' => 2,
					'minimum' => 0,
					'type' => 'number',
				],
				'timeout' => [
					'maximum' => 600,
					'minimum' => 1,
					'type' => 'integer',
				],
				'title' => [
					'description' => (string)Loc::getMessage('TITLE_DESCRIPTION', class: static::class),
					'type' => 'string',
				],
			],
			'type' => 'object',
		];
	}

	public static function getEndpoint(array $settings): string
	{
		$baseUrl = is_string($settings['base_url'] ?? null) ? $settings['base_url'] : '';

		return rtrim($baseUrl, '/') . '/api/chat';
	}

	public static function getModelsEndpoint(array $settings): string
	{
		$baseUrl = is_string($settings['base_url'] ?? null) ? $settings['base_url'] : '';

		return rtrim($baseUrl, '/') . '/api/tags';
	}

	public static function parseModels(string $body): array
	{
		try {
			$data = Json::decode($body);
		} catch (Throwable $error) {
			throw new ProviderException('Ollama returned an invalid models response.', 0, $error);
		}

		$items = is_array($data) ? ($data['models'] ?? null) : null;

		if (!is_array($items)) {
			throw new ProviderException('Ollama returned an unexpected models response.');
		}

		$models = [];

		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}

			$id = is_string($item['name'] ?? null)
				? $item['name']
				: (is_string($item['model'] ?? null) ? $item['model'] : '');

			if ($id === '') {
				continue;
			}

			$models[] = [
				'context_window' => null,
				'id' => $id,
				'max_output_tokens' => null,
				'name' => $id,
			];
		}

		return $models;
	}

	public static function buildRequest(array $settings, array $messages, array $tools = []): array
	{
		$converted = [];

		foreach ($messages as $message) {
			$role = is_string($message['role'] ?? null) ? $message['role'] : 'user';
			$content = $message['content'] ?? '';
			$item = [
				'content' => self::content($content),
				'role' => $role === 'tool' ? 'tool' : $role,
			];

			$images = self::images($content);

			if ($images !== []) {
				$item['images'] = $images;
			}

			if (is_array($message['tool_calls'] ?? null)) {
				$item['tool_calls'] = self::toolCalls($message['tool_calls']);
			}

			$converted[] = $item;
		}

		$payload = [
			'messages' => $converted,
			'model' => (string)($settings['model'] ?? ''),
			'options' => [
				'num_predict' => (int)($settings['max_tokens'] ?? 4096),
				'temperature' => (float)($settings['temperature'] ?? 0.7),
			],
			'stream' => false,
		];

		if ($tools !== []) {
			$payload['tools'] = $tools;
		}

		return $payload;
	}

	public static function parseResponse(array $data): Response
	{
		$message = is_array($data['message'] ?? null) ? $data['message'] : [];
		$content = $message['content'] ?? '';
		$toolCalls = self::parseToolCalls(
			is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : []
		);
		$input = (int)($data['prompt_eval_count'] ?? 0);
		$output = (int)($data['eval_count'] ?? 0);
		$reason = is_string($data['done_reason'] ?? null) ? $data['done_reason'] : '';

		return new Response(
			text: is_string($content) ? trim($content) : '',
			toolCalls: $toolCalls,
			usage: [
				'input' => $input,
				'output' => $output,
				'total' => $input + $output,
			],
			finishReason: $reason === 'length' ? 'length' : $reason,
			raw: $data,
		);
	}

	/**
	 * @param mixed $content
	 */
	private static function content(mixed $content): string
	{
		if (is_string($content)) {
			return $content;
		}

		if (!is_array($content)) {
			return '';
		}

		$text = [];

		foreach ($content as $part) {
			if (is_array($part) && ($part['type'] ?? '') === 'text' && is_string($part['text'] ?? null)) {
				$text[] = $part['text'];
			}
		}

		return implode("\n", $text);
	}

	/**
	 * @param mixed $content
	 * @return list<string>
	 */
	private static function images(mixed $content): array
	{
		if (!is_array($content)) {
			return [];
		}

		$images = [];

		foreach ($content as $part) {
			if (!is_array($part) || ($part['type'] ?? '') !== 'image_url') {
				continue;
			}

			$url = is_array($part['image_url'] ?? null) ? ($part['image_url']['url'] ?? '') : '';

			if (!is_string($url) || $url === '') {
				continue;
			}

			$images[] = str_starts_with($url, 'data:')
				? (string)preg_replace('~^data:[^;]+;base64,~', '', $url)
				: $url;
		}

		return $images;
	}

	/**
	 * @param array<mixed> $toolCalls
	 * @return list<array<string, mixed>>
	 */
	private static function toolCalls(array $toolCalls): array
	{
		$result = [];

		foreach ($toolCalls as $call) {
			if (!is_array($call)) {
				continue;
			}

			$function = is_array($call['function'] ?? null) ? $call['function'] : [];
			$arguments = $function['arguments'] ?? [];

			if (is_string($arguments)) {
				try {
					$decoded = Json::decode($arguments);
					$arguments = is_array($decoded) ? $decoded : [];
				} catch (Throwable) {
					$arguments = [];
				}
			}

			$result[] = [
				'function' => [
					'arguments' => is_array($arguments) ? $arguments : [],
					'name' => (string)($function['name'] ?? ''),
				],
			];
		}

		return $result;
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
			$arguments = $function['arguments'] ?? [];

			if (is_string($arguments)) {
				try {
					$decoded = Json::decode($arguments);
					$arguments = is_array($decoded) ? $decoded : [];
				} catch (Throwable) {
					$arguments = [];
				}
			}

			if ($name === '') {
				continue;
			}

			$result[] = [
				'arguments' => is_array($arguments) ? $arguments : [],
				'id' => is_string($call['id'] ?? null) ? $call['id'] : '',
				'name' => $name,
			];
		}

		return $result;
	}
}
