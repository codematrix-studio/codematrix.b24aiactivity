<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter\Mistral;

use WD\AI\Localization\Loc;
use WD\AI\Plugin\Api\Provider\AbstractProvider;

/**
 * Mistral AI, OpenAI-compatible.
 */
final class Mistral extends AbstractProvider
{
	protected const ICON_WEBP = 'UklGRmYDAABXRUJQVlA4WAoAAAAQAAAAPwAAPwAAQUxQSCsBAAABgKtt2xkpa9tG9hxcGWdg20xybcXWNso9'
		. 'C9u2UXm30/8V//fP/DNVrqkiYgIEQ/JQWaLlPBtusYpEKylmnGTAjz259QE+b8tJYhzx62XMqR2Hrty6dUdo'
		. 'eG4sKy8vL6/IsGVEV5ajs0BomOWn7aUfZjQG2s6pZRc+mDCqP0RzuI0KFumQGSCaw6yekJ+ne/xbf/R2Tr0i'
		. '6M/TPfr8S/DXe/wLCA2zOoLzsGBRFMXg6GfAlEARndYdfuguoMH3gJJcAe8BfE5XR56YyMpj9KodDSwPxgMG'
		. 'rB7GrI0WyX29dPciEBpexnt66faacrytF+3ZA0LD41Av3V9vhbQA7xtvAR8H3puOSBO3Sz/MaIzbmlrQzO2K'
		. 'Nc5tHYuSJb5yoR0mJCoSXyXDAjHwBgBWUDggFAIAAJAOAJ0BKkAAQAA+kUifSyWkoyGmGqigsBIJbADEXEA6'
		. 'aLEHWfx3/GDrNuATAKEV4kXSi8wH64/rd2AP1A9gD9sesz9BTpQ/3cMMA0AVLnmeW6niubSXgis0MJ67OeZH'
		. 'yC12sPhkpYRskAA1v1S+Q+MIc1tOm0dic+iQUtEwAP74vz//eV//7x+f/93fLfPxgl2hj074+xRKRnII/rSj'
		. 'E7PKdvy4iobMcf/ddBQ4fPkOidp6k76q+PrDQd5DewIGVGVWGngrhvTF/wojDJT3CxvgY0U0SAfn+RNS+RWD'
		. 'NZ6Wv7/+UNh7gPjrcNMGalNs47IfyiasSk6hPIJ8ZlP4koY+02w9ICjO4fmhAe9VB4CqPxnW/5DUH9OXj+ZD'
		. '3cNYOkOSTg3w+EnEohRyDbjdSz6LH60JkJd5kvSzhuVhID6pE24fpmEUUZLggqYJfvKLKZU+A33I1vjfRFVE'
		. 'pWjiGFer90wLovNXPVzOCo/zhw4hgBvvrQrBANp2wUd9OpArvkPS3vXzuf+TIPu4LaEvBmeWTNy1DLFWG2pH'
		. 'jf/vXmidTzq4WtHVBYfaGlpeheEugahJUfa1NgLdFN912X+anPUxeI1cR0En+bRwPPFxLFqeMi9n/gEjv/8x'
		. 'Wlsg0qWyw/p0Z5xG0IzEIN3aKqeV7vgYv/8e4ccUosGJ8Q+HL7B/P/88Ik9rLmzLUxHtVqwrsf/a6AA=';

	public static function getId(): string
	{
		return 'mistral';
	}

	public static function getTitle(): string
	{
		return 'Mistral AI';
	}

	public static function getDescription(): string
	{
		return (string)Loc::getMessage('DESCRIPTION', class: static::class);
	}

	public static function getRegistrationUrl(): string
	{
		return 'https://console.mistral.ai/';
	}

	public static function getDefaults(): array
	{
		return [
			'adapter' => self::getId(),
			'base_url' => 'https://api.mistral.ai/v1',
			'max_tokens' => 16384,
			'model' => 'mistral-small-latest',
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
				'id' => 'mistral-small-latest',
				'max_output_tokens' => 16384,
				'title' => 'Mistral Small',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
					self::CAPABILITY_VISION,
				],
				'context_window' => 128000,
				'id' => 'mistral-medium-latest',
				'max_output_tokens' => 16384,
				'title' => 'Mistral Medium',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
					self::CAPABILITY_VISION,
				],
				'context_window' => 128000,
				'id' => 'mistral-large-latest',
				'max_output_tokens' => 16384,
				'title' => 'Mistral Large',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
				],
				'context_window' => 256000,
				'id' => 'codestral-latest',
				'max_output_tokens' => 16384,
				'title' => 'Codestral',
			],
		];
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
					'description' => (string)Loc::getMessage('TITLE', class: static::class),
					'type' => 'string',
				],
			],
			'type' => 'object',
		];
	}
}
