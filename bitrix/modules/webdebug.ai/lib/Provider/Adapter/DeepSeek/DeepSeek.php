<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter\DeepSeek;

use Throwable;

use WD\AI\Localization\Loc;
use WD\AI\Plugin\Api\Provider\AbstractProvider;
use WD\AI\Support\Json;

/**
 * DeepSeek API, OpenAI-compatible.
 */
final class DeepSeek extends AbstractProvider
{
	protected const ICON_WEBP = 'UklGRqADAABXRUJQVlA4IJQDAACQEgCdASpAAEAAPpE8l0iloyIhLBVdmLASCWwAwcOhhFSXre/h9+Os'
		. 'B4oHSi8wH7D+td6OvN0/wHWbegB5cPsk/uh6RV4M0e8hLfBlMA1MzTyE6g/R0aZHy+Wz3Pjiyuqb4YAm'
		. 'F6rgJLRQzJ0B1dEljIvMD7/S/CpVPlXtGJh5bsvNUdFoHWc2q2sU/ZajRahp0rX8Ta+PlX7p9GsAAP7/'
		. 'MkQEZlxr7SqTgU6u8yWSJxRLfiEo7fkI1dmZI8KazzXjdklDY7HWqo29owuTpoUsgH2B3uUIqiyociet'
		. '+nl8+Fn3fw+g7lef5iCpx6RDZ2Wu0jbHQIkRynf5l9/n/nWpgf4XeJ7mdkNqAYjoQQgAwnnVFzpVi+a3'
		. 'hKlE5qw9Z2CcKveMHwvweQ/+4wFsE/vEiRBTv8ib0rUaTIfoyUeP5N1pni4CP/fY5Wp8yEmljLy/B74J'
		. 'QPt7B9QvK3AYjpUjYI4aPZAerX6yW0ZD1MMeeiXj8mH/M8zoxitQAd0+WzX5ElxMJ/0gyEyV1cWUT92L'
		. '6keyDRpqN8spjQLdC9VM0hvxob28aLK37ORIrZecxZy+9ldlJWiO2kxQGFjE+OGRGLz8TMAHXUmn4H+Y'
		. 'DUU8up4ONKjQ1yYxT7AikgBCZXkDCnPLCoEVTYX5FRsu03zECaNTwZyVwQDrmy4WzvKpnWFyy59DLjg+'
		. '3m2x6OO6cW6wL5+/8rYunKutrSxxRxsLyEWqReeBuqrtVruYnSkxNon8lKwPBRwWwiSadQzqvnPsZILd'
		. 'C73p74AtreMlJv56Mjv5imHwnknvqttlP7szr11/fBzRBhg4lTu8NpU2yFTTv4pzKg0iqD//L77S5Vo3'
		. 'Za67rWvWt6clDHOLflPkz4LHCxTDY5ghP1x0GXnBOr5JQ3gwF3lTHa4Fs5T7foc5JXLfJ4zPRk/5WoG1'
		. 'Y0UeEwJxG6Nm9irnJZXm2jkHKnC9FEkNSnbYK8WX28AeUEYf3xnDIlJFlm/527u865WpukCNLS+Jfpb5'
		. 'M7YXDzK0FAxlWCJ7CPHXldfV83UzpJAnIImjnZ0aBXHSo0/q7LAGSsSx/rUAkKgdo8k+loJTxA2wE5pC'
		. '8pRsp05BnyeaN4lcttqunjIPatYNGo7DSykV7PoWqfxjr7BewiMbUXPamPv5C22+HjQMxHlSPWAESTYg'
		. 'TTgzHyOfAcbOxMqXNdoI4zg+5tQBGzWEQoQd8Se+Q74HAAAA';
	public static function getId(): string
	{
		return 'deepseek';
	}

	public static function getTitle(): string
	{
		return 'DeepSeek';
	}

	public static function getDescription(): string
	{
		return (string)Loc::getMessage('DESCRIPTION', class: static::class);
	}

	public static function getRegistrationUrl(): string
	{
		return 'https://platform.deepseek.com/sign_up';
	}

	public static function getDefaults(): array
	{
		return [
			'adapter' => self::getId(),
			'base_url' => 'https://api.deepseek.com',
			'max_tokens' => 16384,
			'model' => 'deepseek-flash',
			'retries' => 5,
			'temperature' => 0.7,
			'timeout' => 60,
		];
	}

	public static function getCapabilities(): array
	{
		return [
			self::CAPABILITY_TOOLS,
			self::CAPABILITY_STREAMING,
			self::CAPABILITY_STRUCTURED_OUTPUT,
			self::CAPABILITY_REASONING,
		];
	}

	/**
	 * Get the DeepSeek balance endpoint.
	 *
	 * @param array<string, mixed> $settings
	 * @return string|null
	 */
	public static function getBalanceEndpoint(array $settings): ?string
	{
		$baseUrl = is_string($settings['base_url'] ?? null)
			? trim($settings['base_url'])
			: '';

		return $baseUrl === '' ? null : rtrim($baseUrl, '/') . '/user/balance';
	}

	/**
	 * Parse the DeepSeek balance response.
	 *
	 * @param string $body
	 * @return array<string, mixed>|null
	 */
	public static function parseBalance(string $body): ?array
	{
		try {
			$data = Json::decode($body);
		} catch (Throwable) {
			return null;
		}

		$items = is_array($data) && is_array($data['balance_infos'] ?? null)
			? $data['balance_infos']
			: [];

		if ($items === []) {
			return null;
		}

		$selected = null;

		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}

			$selected = $item;

			if (strtoupper((string)($item['currency'] ?? '')) === 'USD') {
				break;
			}
		}

		if (!is_array($selected)) {
			return null;
		}

		$amount = trim((string)($selected['total_balance'] ?? ''));
		$currency = strtoupper(trim((string)($selected['currency'] ?? '')));

		if ($amount === '' || $currency === '') {
			return null;
		}

		return [
			'AMOUNT' => $amount,
			'AVAILABLE' => $amount,
			'CURRENCY' => $currency,
			'RESERVED' => null,
			'SPENT' => null,
			'UPDATED_AT' => null,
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
					self::CAPABILITY_REASONING,
					self::CAPABILITY_VISION,
				],
				'context_window' => 1000000,
				'default' => true,
				'id' => 'deepseek-flash',
				'max_output_tokens' => 384000,
				'title' => 'DeepSeek Flash',
			],
			[
				'capabilities' => [
					self::CAPABILITY_TOOLS,
					self::CAPABILITY_STREAMING,
					self::CAPABILITY_STRUCTURED_OUTPUT,
					self::CAPABILITY_REASONING,
				],
				'context_window' => 1000000,
				'id' => 'deepseek-v4-pro',
				'max_output_tokens' => 384000,
				'title' => 'DeepSeek V4 Pro',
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
					'maximum' => 384000,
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
