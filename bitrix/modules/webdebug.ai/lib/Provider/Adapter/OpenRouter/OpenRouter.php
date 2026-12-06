<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter\OpenRouter;

use Throwable;

use WD\AI\Localization\Loc;
use WD\AI\Plugin\Api\Provider\AbstractProvider;
use WD\AI\Support\Json;

/**
 * OpenRouter aggregator, OpenAI-compatible.
 */
final class OpenRouter extends AbstractProvider
{
	protected const ICON_WEBP = 'UklGRpACAABXRUJQVlA4IIQCAADwDwCdASpAAEAAPpFAmUolo6IhpguwsBIJbADF+74Hn7dylPJ8ix8ByP/q'
		. 'vtu96vMe9JDxdPXJ0wDnzPZC/cH0Zmiltjln1Qy0kG/5cT05fA84LH3mP+8jh9eziQb/LBxAIZutA6QzY262'
		. 'dFRa1859bff357POt26oDDvpffKCnsOuNlO7N84AAP7+7AanWItheLMbLwa6W8zY3cnzMUznAyDhfTnyqu6p'
		. 'fR6S5asAKEkPooPFxkwZ/xj1hsI2sFlgDeG6m1HETHzsYBpC2q7u9Q9YaPa4l5UN8j+mOG8PF9DNqw07JEa3'
		. 'somLHY5yBpLNMz9B9LDuZvalSKs833La29tHV15JgVRqd1hZtfT3nu3BCNOpU9nx+I93xDAGGYZQLYFrmG3H'
		. '0IamdntoC42u+scKhTWqXZrYZKdZeArZsg/UYgDlhtkOd0U5/Na0pzzswn5Lb2Mi5te0bOCy2KZFDgwwyv3M'
		. '8COtusLNundAqpQYCexbpi00bmB5T3kyDpoDRq1xELuKRmdo7JdDw/jJOWW+aMV5QMW1eTART0PKR8RoMb//'
		. 'DEln/5AORAD8f4XzRgSXu39v/bmwTqsdw+1TMloge80s6H7Qzr0mv99cOt8vfxEae7r8F6d+94nEaTrlGaad'
		. '0GCZfVpjlA2v3lWXgFhxmQvb4Yo0MoKUe8ZEP8nEIsHEd2KgQY4TsHIz5ofSyQw+R2maV66+MNkGNbacFlry'
		. 'e2dQXMHylT9owc1+v0ztksehr/KyU3shJbBbKk4545lDufnq12plsSmTNhivmt9rVQfjLlyaG583CcjNEWYC'
		. 'nniHmqfeYiWhh+U7jFKv7YhLl28P5/H/PtoaTWP/Y+AAAA==';

	public static function getId(): string
	{
		return 'openrouter';
	}

	public static function getTitle(): string
	{
		return 'OpenRouter';
	}

	public static function getDescription(): string
	{
		return (string)Loc::getMessage('DESCRIPTION', class: static::class);
	}

	public static function getRegistrationUrl(): string
	{
		return 'https://openrouter.ai/';
	}

	public static function getDefaults(): array
	{
		return [
			'adapter' => self::getId(),
			'base_url' => 'https://openrouter.ai/api/v1',
			'max_tokens' => 16384,
			'model' => 'openai/gpt-4o-mini',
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
			self::CAPABILITY_STRUCTURED_OUTPUT,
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
					self::CAPABILITY_STRUCTURED_OUTPUT,
					self::CAPABILITY_VISION,
				],
				'context_window' => 128000,
				'default' => true,
				'id' => 'openai/gpt-4o-mini',
				'max_output_tokens' => 16384,
				'title' => 'OpenAI GPT-4o mini',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
					self::CAPABILITY_VISION,
				],
				'context_window' => 200000,
				'id' => 'anthropic/claude-sonnet-4.5',
				'max_output_tokens' => 64000,
				'title' => 'Claude Sonnet 4.5',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
					self::CAPABILITY_VISION,
				],
				'context_window' => 1048576,
				'id' => 'google/gemini-2.5-pro',
				'max_output_tokens' => 65536,
				'title' => 'Gemini 2.5 Pro',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
				],
				'context_window' => 65536,
				'id' => 'deepseek/deepseek-chat',
				'max_output_tokens' => 16384,
				'title' => 'DeepSeek Chat',
			],
		];
	}

	public static function getConfigSchema(): array
	{
		return self::schema();
	}

	/**
	 * Get the OpenRouter credits endpoint.
	 *
	 * @param array<string, mixed> $settings
	 * @return string|null
	 */
	public static function getBalanceEndpoint(array $settings): ?string
	{
		$baseUrl = is_string($settings['base_url'] ?? null)
			? trim($settings['base_url'])
			: '';

		return $baseUrl === '' ? null : rtrim($baseUrl, '/') . '/credits';
	}

	/**
	 * Parse the OpenRouter credits response.
	 *
	 * @param string $body
	 * @return array<string, mixed>|null
	 */
	public static function parseBalance(string $body): ?array
	{
		try {
			$response = Json::decode($body);
		} catch (Throwable) {
			return null;
		}

		$data = is_array($response) && is_array($response['data'] ?? null)
			? $response['data']
			: null;

		if ($data === null) {
			return null;
		}

		$total = $data['total_credits'] ?? null;
		$spent = $data['total_usage'] ?? null;

		if (!is_numeric($total) || !is_numeric($spent)) {
			return null;
		}

		return [
			'AMOUNT' => number_format((float)$total, 2, '.', ''),
			'AVAILABLE' => number_format((float)$total - (float)$spent, 2, '.', ''),
			'CURRENCY' => 'USD',
			'RESERVED' => null,
			'SPENT' => number_format((float)$spent, 2, '.', ''),
			'UPDATED_AT' => null,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function schema(): array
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
					'description' => (string)Loc::getMessage('TITLE', class: static::class),
					'type' => 'string',
				],
			],
			'type' => 'object',
		];
	}
}
