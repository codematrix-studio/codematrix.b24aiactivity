<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter\Gemini;

use WD\AI\Localization\Loc;
use WD\AI\Plugin\Api\Provider\AbstractProvider;

/**
 * Google Gemini through the OpenAI-compatible endpoint.
 */
final class Gemini extends AbstractProvider
{
	protected const ICON_WEBP = 'UklGRqwFAABXRUJQVlA4WAoAAAAQAAAAPwAAPwAAQUxQSAcEAAANoHVb2yFJHtB5IttdHtu2bdu2bfPKtm3b'
		. 'ttU2Cm2UXRXfcxFRioiICWCA1z2r8/Fq8rz9/MHFf+epaN3pWmN0Z47WHF6pNRbMztHOMxq91HK/56ds23m4'
		. 'sOMP7bnZvmVRRNiydUxeBh/W3IJcvst7zslWJU0FGe8/fVI+Bp3Y3iyDV9zp9XzsUN4agbCOnDQ2DyNP62iO'
		. 'wFK80gHPdefgiIaWAiCj+Ijmb7K35oFtbbJAhpKzXp2ftWEXtzYWkGUEYZttH48zdkpzY0RSpJ7S8GG2dtui'
		. 'sUOAAAEuveiz/7O0/gmNtRGpAoTitc54ojo7q1zYsDgChEAWsuIdD753YVZWuKx+USRSBQKBwoE73bU4Gytf'
		. 'VrswAgQCgXCE4aht7lyQhfUurF0gBAiQJZARcNSud80cuF2Pr50fIZJCCCwQYA488tG/BmjYiVvUzi+QFCCS'
		. 'EZaF5bDD+Z+/2T0Qa1zUXLuggGUEAhAysowsx2te0fbArH4becSBzXVtQrIwAkS6LANyKDp1t9c+7eiXQTue'
		. '3tTWECGDQBhhpYEFINtbnhs/+2/o05CtTy0PHe0RMhaIXloySRkL4uKDDq1+bWzcq4qdjirB3QXAiHQZZEu2'
		. 'LMAgAw7LHrLbnA9HNaeVrr/3dh1gIgsLQBghY8CATI+yIIRldt8x/uvvWe1sdsDmg+lZiKQFBgyyAAuckGWA'
		. 'EIrW22L55qn/3TyruTtEabJACKwUDJieheml46h4+ZWKOofIpMoCRFJGNsKmfy2TdNeNpRttslxCliVAJA1g'
		. 'kgYsC6MUI4uoq7Z6tqd+88vCtQ/crpR0CRAWYMAYsLDo2cIRtaNGNxQAOmZ+/3Xn/oesICNAALIMBkzSAgsw'
		. 'IEeu/HLUYHrZ9u8b0/Y8biWMAIFlkJ1mYZCFBRBNf+d/+urxL0487OiygOilZcBGpteFRW98T7+OerLpgh0U'
		. 'BFYKxgJjkhbIUfzd8xH93PXlCzucVRbLAiMLbCDNwjBowRMTGcC5D9ZdvU4sg7AMYDBghEU06gEGNn7ngwt2'
		. 'CfTWcsIygD5/hQH/58EjD3NCTmDAYNkKr/9EBitv2+14CywwSWOw1P3CJDK54JYdjgsggwxYGOPwUhUZXXTL'
		. 'HocEGWEZwBh4azKZnX/bsTsEZGQZg0Hf/EqGZz50yeqBdAM4GvcWmf7z02uKnAYBtOhJMv562xlpBnD8Ilnv'
		. 'vn/3rWPAsvGgn6dmjprXLigOJI0WvUEOPw6H2mCA96M8dDx11LKBpCp/IZd/Vx9uDPgD8hle2meZAFbV2Jww'
		. 'es7eAVvfkNf4vT2KAlo8Kjf8o41jov8H56fpj+0jd/9Hjn9btYyF9XmqbF2FmYPy1DppTVeS618quuOBAgBW'
		. 'UDggfgEAABAMAJ0BKkAAQAA+hTqRR6UjoaEz/MlYoBCJbADBjcy+TyT6w/bPwjk4cCvbzXa5vH37eYIB+AFN'
		. 'UpPOWz5p7zBgvyIAP+omTFVxzp5/3wmTQXrrgCgqHiTis3loEJTBpFKUArDBseqCAAD+/gbRzhhtVAzHcgZK'
		. 'f8Gt5wM4Ugkl+leEy/4a46z5318OipPtHwH00KQmnPml9/qUs9DUfU50gffckGq5G/i2PxB95YrlVLatAck0'
		. 'gUjnpTxm19fMnqkyr/P0EfGi5uwpcQUZw0+1tYJPZYP6SOW9a+3cRs3F3smLVGET0ZrXg68FOj0tS0jfsOIl'
		. '9jfJnBMSw6hEXLSFo7/rx+iKBP1Mp6atAJb35N+2RmEWJDNmbeqChBsZ6e+/lDifGqPgu+qfCUkUlU/hpWhQ'
		. 'yCivBF08TJTGpsKoVNi53zMZ8iBk4Ir/83AkVPvsc4VSacdX48aaPgfDeFi94feCZlrgwbXg/wQ+I2WLeiyw'
		. 'MP/vFH24vHAAAAA=';

	public static function getId(): string
	{
		return 'gemini';
	}

	public static function getTitle(): string
	{
		return 'Google Gemini';
	}

	public static function getDescription(): string
	{
		return (string)Loc::getMessage('DESCRIPTION', class: static::class);
	}

	public static function getRegistrationUrl(): string
	{
		return 'https://aistudio.google.com/apikey';
	}

	public static function getDefaults(): array
	{
		return [
			'adapter' => self::getId(),
			'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
			'max_tokens' => 16384,
			'model' => 'gemini-2.5-flash',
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
				'context_window' => 1048576,
				'default' => true,
				'id' => 'gemini-2.5-flash',
				'max_output_tokens' => 65536,
				'title' => 'Gemini 2.5 Flash',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
					self::CAPABILITY_VISION,
				],
				'context_window' => 1048576,
				'id' => 'gemini-2.5-pro',
				'max_output_tokens' => 65536,
				'title' => 'Gemini 2.5 Pro',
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
