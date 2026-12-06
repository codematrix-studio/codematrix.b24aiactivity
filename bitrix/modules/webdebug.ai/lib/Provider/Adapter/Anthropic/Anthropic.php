<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter\Anthropic;

use Throwable;

use WD\AI\Support\Json;
use WD\AI\Localization\Loc;
use WD\AI\Plugin\Api\Provider\AbstractProvider;
use WD\AI\Provider\Exception\ProviderException;
use WD\AI\Provider\Response;

/**
 * Anthropic Messages API.
 */
final class Anthropic extends AbstractProvider
{
	protected const ICON_WEBP = 'UklGRiwDAABXRUJQVlA4WAoAAAAQAAAAPwAAPwAAQUxQSNcCAAABkETbliFZ0d+2bds2R7Zt27bNmW3btm3b'
		. 'KMZHnsgXNexRREBw28iRJF8+YaFNvfsGFf60ZksWObekYwSQYOxipDQLAcmua+5xBhBlHVOuJ7Onsc+A7syY'
		. '2h7ga2xNlI3axMFYINF5pmyMYkuh90a+VWDOMPK+kC1jtHnzw0DeN0wZa0nSKy48pBx5NbmS1I4GDlsk1zHI'
		. 'De3s9dqNA5QTX2DKeiu5wDtXvpVn0nDyroANo7X75pB8Bnm0jX0ZBJ/7wf30lNeSy0ktbC8fXe2f8Rp0ZFQ9'
		. 'L+UGYiIbnl47Y69gwv6YIMklezn/W17Zdqour+XXcswaSd7md0MQdj+dSnLZIAuulh4pJMklMs/8BLqXTiBf'
		. 'SiKjvhd8r/SPwh94I7YXhHnrmW3B1Toa5x/RtjJjr0G+zJS1kSXke0t6OzpaBsCXMkwbZSePYNTzbA5S32HI'
		. 'LNPTykZOfJEsjegsmWmQ0wqe1hcTu1PXA37XUE7KfTXIgmPFW5e24GA6nwjEOsiUPTHcn5h6NWXBwThCcd3I'
		. 'l9KCg+FNXjeGi4IyPGLMDFLQIA93sy+QI7mzZHUuS/Zt5E4ayhvIBRe5jod8f/mKe/mVBNoysBFlTx0jkVZr'
		. '2+2mnOyqQY5kIs9rMRJ5LHmdx8RQbb8ZkhfGoQYSnQ8Bd1ILXpjPJyK1PCEg0NrwxsAg16K9Uodgemd0yteY'
		. 'shJy7leGS/7gvm/kc0l+G+8uD2HIj5a58rotd72PjJpGinxgyhAHCc+R47GV+6LuILcpR91MziX8T83fpK+S'
		. 'rHVAIDf184ip+d9ezs8XOUSkvcesHZSTX2fK8n9yrpeGiohKtDnkUwmB/DKXUgMZ4amtZFQwXMgUiTxQJT5t'
		. 'OkuFxD5MbqWkvIWcTtz4JxmlpOtBAi0N740p/2y8Rwcd028Lisn6hGnbKKe4xpQ99Zo417R6FDERKzdFW40Y'
		. 'IKw0U+qp8L4pAFZQOCAuAAAAkAMAnQEqQABAAD6RSKBMJaQjIiIIALASCWkAABA3U1AFeIW5AAD++M71eAAA'
		. 'AA==';

	private const API_VERSION = '2023-06-01';

	public static function getId(): string
	{
		return 'anthropic';
	}

	public static function getTitle(): string
	{
		return 'Anthropic';
	}

	public static function getDescription(): string
	{
		return (string)Loc::getMessage('DESCRIPTION', class: static::class);
	}

	public static function getRegistrationUrl(): string
	{
		return 'https://console.anthropic.com/';
	}

	public static function getDefaults(): array
	{
		return [
			'adapter' => self::getId(),
			'base_url' => 'https://api.anthropic.com/v1',
			'max_tokens' => 8192,
			'model' => 'claude-sonnet-4-5',
			'retries' => 5,
			'temperature' => 0.7,
			'timeout' => 30,
		];
	}

	public static function getCapabilities(): array
	{
		return [
			self::CAPABILITY_TOOLS,
			self::CAPABILITY_STREAMING,
			self::CAPABILITY_VISION,
		];
	}

	public static function getModels(): array
	{
		return [
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_VISION,
				],
				'context_window' => 200000,
				'default' => true,
				'id' => 'claude-sonnet-4-5',
				'max_output_tokens' => 64000,
				'title' => 'Claude Sonnet 4.5',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_VISION,
				],
				'context_window' => 200000,
				'id' => 'claude-opus-4-1',
				'max_output_tokens' => 32000,
				'title' => 'Claude Opus 4.1',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_VISION,
				],
				'context_window' => 200000,
				'id' => 'claude-haiku-4-5',
				'max_output_tokens' => 32000,
				'title' => 'Claude Haiku 4.5',
			],
		];
	}

	public static function getHeaders(string $key, array $settings = []): array
	{
		$headers = [
			'Accept' => 'application/json',
			'anthropic-version' => self::API_VERSION,
		];

		if ($key !== '') {
			$headers['x-api-key'] = $key;
		}

		return self::mergeCustomHeaders($headers, $settings);
	}

	public static function getEndpoint(array $settings): string
	{
		$baseUrl = is_string($settings['base_url'] ?? null) ? $settings['base_url'] : '';

		return rtrim($baseUrl, '/') . '/messages';
	}

	public static function buildRequest(array $settings, array $messages, array $tools = []): array
	{
		$system = [];
		$converted = [];
		$toolResults = [];

		foreach ($messages as $message) {
			$role = is_string($message['role'] ?? null) ? $message['role'] : 'user';
			$content = $message['content'] ?? '';

			if ($role === 'system') {
				$text = self::text($content);

				if ($text !== '') {
					$system[] = $text;
				}

				continue;
			}

			if ($role === 'tool') {
				$toolResults[] = [
					'content' => self::text($content),
					'tool_use_id' => (string)($message['tool_call_id'] ?? ''),
					'type' => 'tool_result',
				];

				continue;
			}

			self::flushToolResults($converted, $toolResults);

			if ($role === 'assistant') {
				$blocks = self::assistantBlocks($message, $content);
			} else {
				$blocks = self::contentBlocks($content);
			}

			if ($blocks !== []) {
				$converted[] = [
					'content' => $blocks,
					'role' => $role === 'assistant' ? 'assistant' : 'user',
				];
			}
		}

		self::flushToolResults($converted, $toolResults);

		$payload = [
			'max_tokens' => (int)($settings['max_tokens'] ?? 8192),
			'messages' => $converted,
			'model' => (string)($settings['model'] ?? ''),
			'temperature' => min(1.0, max(0.0, (float)($settings['temperature'] ?? 0.7))),
		];

		if ($system !== []) {
			$payload['system'] = implode("\n\n", $system);
		}

		if ($tools !== []) {
			$payload['tools'] = self::tools($tools);
		}

		return $payload;
	}

	/**
	 * @throws ProviderException
	 */
	public static function parseResponse(array $data): Response
	{
		$blocks = is_array($data['content'] ?? null) ? $data['content'] : [];
		$text = [];
		$toolCalls = [];

		foreach ($blocks as $block) {
			if (!is_array($block)) {
				continue;
			}

			$type = $block['type'] ?? '';

			if ($type === 'text' && is_string($block['text'] ?? null)) {
				$text[] = $block['text'];
				continue;
			}

			if ($type === 'tool_use') {
				$toolCalls[] = [
					'arguments' => self::arguments($block['input'] ?? []),
					'id' => is_string($block['id'] ?? null) ? $block['id'] : '',
					'name' => is_string($block['name'] ?? null) ? $block['name'] : '',
				];
			}
		}

		$usage = is_array($data['usage'] ?? null) ? $data['usage'] : [];
		$input = (int)($usage['input_tokens'] ?? 0);
		$output = (int)($usage['output_tokens'] ?? 0);
		$stop = is_string($data['stop_reason'] ?? null) ? $data['stop_reason'] : '';

		return new Response(
			text: trim(implode('', $text)),
			toolCalls: $toolCalls,
			usage: [
				'input' => $input,
				'output' => $output,
				'total' => $input + $output,
			],
			finishReason: $stop === 'max_tokens' ? 'length' : $stop,
			raw: $data,
		);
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
					'maximum' => 64000,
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
					'maximum' => 1,
					'minimum' => 0,
					'type' => 'number',
				],
				'timeout' => [
					'maximum' => 600,
					'minimum' => 1,
					'type' => 'integer',
				],
				'title' => [
					'description' => (string)Loc::getMessage('TITLE', class: static::class),
					'type' => 'string',
				],
			],
			'type' => 'object',
		];
	}

	/**
	 * @param list<array<string, mixed>> $converted
	 * @param list<array<string, mixed>> $toolResults
	 */
	private static function flushToolResults(array &$converted, array &$toolResults): void
	{
		if ($toolResults === []) {
			return;
		}

		$converted[] = [
			'content' => $toolResults,
			'role' => 'user',
		];
		$toolResults = [];
	}

	/**
	 * @param array<string, mixed> $message
	 * @param mixed $content
	 * @return list<array<string, mixed>>
	 */
	private static function assistantBlocks(array $message, mixed $content): array
	{
		$blocks = self::contentBlocks($content);
		$toolCalls = is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [];

		foreach ($toolCalls as $call) {
			if (!is_array($call)) {
				continue;
			}

			$function = is_array($call['function'] ?? null) ? $call['function'] : [];
			$name = is_string($function['name'] ?? null) ? $function['name'] : '';

			if ($name === '') {
				continue;
			}

			$blocks[] = [
				'id' => is_string($call['id'] ?? null) ? $call['id'] : '',
				'input' => self::arguments($function['arguments'] ?? []),
				'name' => $name,
				'type' => 'tool_use',
			];
		}

		return $blocks;
	}

	/**
	 * @param mixed $content
	 * @return list<array<string, mixed>>
	 */
	private static function contentBlocks(mixed $content): array
	{
		if (is_string($content)) {
			return $content === '' ? [] : [['text' => $content, 'type' => 'text']];
		}

		if (!is_array($content)) {
			return [];
		}

		$blocks = [];

		foreach ($content as $block) {
			if (is_string($block)) {
				$blocks[] = ['text' => $block, 'type' => 'text'];
				continue;
			}

			if (!is_array($block)) {
				continue;
			}

			if (($block['type'] ?? '') === 'text' && is_string($block['text'] ?? null)) {
				$blocks[] = ['text' => $block['text'], 'type' => 'text'];
				continue;
			}

			if (($block['type'] ?? '') !== 'image_url') {
				continue;
			}

			$imageUrl = is_array($block['image_url'] ?? null)
				? ($block['image_url']['url'] ?? null)
				: null;
			$image = is_string($imageUrl) ? self::image($imageUrl) : null;

			if ($image !== null) {
				$blocks[] = $image;
			}
		}

		return $blocks;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private static function image(string $dataUrl): ?array
	{
		if (preg_match('#^data:([^;]+);base64,(.+)$#', $dataUrl, $matches) !== 1) {
			return null;
		}

		return [
			'source' => [
				'data' => $matches[2],
				'media_type' => $matches[1],
				'type' => 'base64',
			],
			'type' => 'image',
		];
	}

	/**
	 * @param mixed $content
	 */
	private static function text(mixed $content): string
	{
		if (is_string($content)) {
			return $content;
		}

		if (!is_array($content)) {
			return '';
		}

		$parts = [];

		foreach ($content as $block) {
			if (is_string($block)) {
				$parts[] = $block;
			} elseif (is_array($block) && is_string($block['text'] ?? null)) {
				$parts[] = $block['text'];
			}
		}

		return implode("\n", $parts);
	}

	/**
	 * @param list<array<string, mixed>> $tools
	 * @return list<array<string, mixed>>
	 */
	private static function tools(array $tools): array
	{
		$result = [];

		foreach ($tools as $tool) {
			$function = is_array($tool['function'] ?? null) ? $tool['function'] : [];
			$name = is_string($function['name'] ?? null) ? $function['name'] : '';

			if ($name === '') {
				continue;
			}

			$result[] = [
				'description' => is_string($function['description'] ?? null)
					? $function['description']
					: '',
				'input_schema' => is_array($function['parameters'] ?? null)
					? $function['parameters']
					: ['type' => 'object'],
				'name' => $name,
			];
		}

		return $result;
	}

	/**
	 * @return array<mixed>
	 */
	private static function arguments(mixed $arguments): array
	{
		if (is_array($arguments)) {
			return $arguments;
		}

		if (!is_string($arguments) || trim($arguments) === '') {
			return [];
		}

		try {
			$data = Json::decode($arguments);

			return is_array($data) ? $data : [];
		} catch (Throwable) {
			return [];
		}
	}
}
