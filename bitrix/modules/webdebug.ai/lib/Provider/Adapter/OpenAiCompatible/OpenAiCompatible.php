<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter\OpenAiCompatible;

use WD\AI\Localization\Loc;
use WD\AI\Plugin\Api\Provider\AbstractProvider;

/**
 * Custom OpenAI-compatible endpoint with configurable capabilities.
 */
final class OpenAiCompatible extends AbstractProvider
{
	public static function getId(): string
	{
		return 'openai_compatible';
	}

	public static function getTitle(): string
	{
		return 'OpenAI-compatible';
	}

	public static function getDescription(): string
	{
		return (string)Loc::getMessage('DESCRIPTION', class: static::class);
	}

	public static function getDefaults(): array
	{
		return [
			'adapter' => self::getId(),
			'base_url' => '',
			'capabilities' => [
				self::CAPABILITY_TOOLS,
				self::CAPABILITY_STREAMING,
			],
			'max_tokens' => 16384,
			'model' => '',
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
			self::CAPABILITY_REASONING,
		];
	}

	public static function isCapabilitiesConfigurable(): bool
	{
		return true;
	}

	public static function isMultiInstance(): bool
	{
		return true;
	}

	public static function getConfigSchema(): array
	{
		return ['type' => 'object'];
	}
}
