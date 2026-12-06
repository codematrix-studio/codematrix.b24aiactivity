<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter\GigaChat;

use Throwable;

use WD\AI\Localization\Loc;
use WD\AI\Provider\Adapter\OpenAi\OpenAi;
use WD\AI\Provider\Exception\ProviderException;
use WD\AI\Support\Json;

/**
 * GigaChat models through the Cloud.ru foundation models API.
 */
final class GigaChat extends OpenAi
{
	protected const ICON_WEBP = 'UklGRlwDAABXRUJQVlA4WAoAAAAQAAAAPwAAPwAAQUxQSGQBAAABkELbtrFt+7NtMxnRX7PT99u2bdu2lWzb'
		. 'tm3bO7w69/7+/xIREwCVDh2XOwE2M4Z447uM6H+bLwDgGF+Mj9OvaPU3kscMVpPkzmpaOTY/QaMnDNYYkJe7'
		. '+OmSNvMeTZpHvl6arUPpOpprCck9NWzVRHQ5TfMFyBv9E+TSZ32hpSIkV+SJOFVtoaAUebC+ryVRg+9TVI58'
		. 'NSnJnPIFlFZBcmUtIx5tTlNeEXmtVxDQniqVkROBLt/XJKDd9zXmv5i9SmZpMe/eHfn7fbWwtrORt7PWQvkv'
		. '0ITTJ+TPdNLiMFXO02KNkjH/g3T4vsYBvb6vuUDkuKffz8c5CQDg0Xr393GiawhM5y7Rb00pLIzufEWn+wOS'
		. 'IFltuy6HGztBOmvcS3VfZhZBqXebc2pu9Q6H+sq1cjvq2kPP2BGPJN5OT4XGLi1PGxw342r3AOiesYC8b7CH'
		. 'XJmH7zJq8iZ7wHrx4iSoBFZQOCDSAQAA8A4AnQEqQABAAD6RNpdIJaKiITAYCwCwEglqAMY4E4N3yP4zYZZy'
		. 'v8QegBuAP4B/LfWK9AHnAehL6qvoAfoB6Uv7GfBn5V76Opow9mFf+xZYDUiygO9xkmrGn6Ymn4huWwrmxQvI'
		. '/7lKjy/cOIsJK+JeOweWayzLiqFncAif/sAA/vxRe2YUA1inMRtkYqraXTEzCd+11EsHH/+Ygozjxm/5z2Cz'
		. 'wU8fAIc3nPHqeYAtdU01WuJv2ENlXBczYHzvVF0C03duA/2f/2lMcj/xKLAVjQ7NEZWa/4uxNhx8pQ8gX9XF'
		. 'uZLKz6R5rF9kvA6Bf3vzYX6hO/atAv+bPe2F9nTs8imdN1pg62fFiI+/upHTBI7o9x2a6F3x9EmekbA0GJtL'
		. 'Vag6zBwRxZ1E4cU3ZDp+lDwVL56bUBzMXwCV7zuABDxM3ttI+YhKP+mBCw8l70bIrCoCOF8EPk/7+fYIuEJx'
		. 'TO84dDQS0KTJH1hfooDnfvkoTAI3dGvI7Xdg1uOULSRi/+AgeZWQla5lXs/Elrc2irYy4cVXF2s/FHRSK/n0'
		. '4XeNc4SMo8boIg4JZUzWfpEVd3bmtnBuBFaSa3/9lMtmGVQCU1bPfFo1wkz2v0sAAA==';

	public static function getId(): string
	{
		return 'gigachat';
	}

	public static function getTitle(): string
	{
		return 'GigaChat (Cloud.ru)';
	}

	public static function getDescription(): string
	{
		return (string)Loc::getMessage('DESCRIPTION', class: static::class);
	}

	public static function getRegistrationUrl(): string
	{
		return 'https://cloud.ru/docs/foundation-models/ug/topics/quickstart';
	}

	public static function getDefaults(): array
	{
		return [
			'adapter' => self::getId(),
			'base_url' => 'https://foundation-models.api.cloud.ru/v1',
			'max_tokens' => 16384,
			'model' => 'GigaChat/GigaChat-3-Pro',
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
		];
	}

	public static function getModels(): array
	{
		return [];
	}

	/**
	 * Parse the Cloud.ru model list.
	 *
	 * Only models with the chat completions endpoint are returned.
	 *
	 * @param string $body
	 * @throws ProviderException
	 * @return list<array<string, mixed>>
	 */
	public static function parseModels(string $body): array
	{
		try {
			$data = Json::decode($body);
		} catch (Throwable $error) {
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
			$metadata = is_array($item['metadata'] ?? null) ? $item['metadata'] : [];

			if ($id === '' || !self::supportsChat($metadata)) {
				continue;
			}

			$models[] = [
				'capabilities' => self::capabilities($item, $metadata),
				'context_window' => self::number($item['context_length'] ?? $item['max_model_len'] ?? null),
				'id' => $id,
				'max_output_tokens' => null,
				'name' => is_string($metadata['name'] ?? null) ? $metadata['name'] : $id,
			];
		}

		return $models;
	}

	/**
	 * @param array<string, mixed> $metadata
	 */
	private static function supportsChat(array $metadata): bool
	{
		$endpoints = is_array($metadata['endpoints'] ?? null) ? $metadata['endpoints'] : [];

		foreach ($endpoints as $endpoint) {
			if (
				is_array($endpoint)
				&& ($endpoint['method'] ?? null) === 'POST'
				&& ($endpoint['path'] ?? null) === '/v1/chat/completions'
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $item
	 * @param array<string, mixed> $metadata
	 * @return list<string>
	 */
	private static function capabilities(array $item, array $metadata): array
	{
		$inputs = is_array($metadata['input_modalities'] ?? null)
			? $metadata['input_modalities']
			: [];
		$declared = is_array($item['capabilities'] ?? null) ? $item['capabilities'] : [];
		$result = [self::CAPABILITY_STREAMING];

		if (($item['function_calling'] ?? false) === true) {
			$result[] = self::CAPABILITY_TOOLS;
		}

		if (in_array('image', $inputs, true)) {
			$result[] = self::CAPABILITY_VISION;
		}

		if (($item['reasoning'] ?? false) === true) {
			$result[] = self::CAPABILITY_REASONING;
		}

		if (($item['structure_output'] ?? false) === true || in_array('structured_outputs', $declared, true)) {
			$result[] = self::CAPABILITY_STRUCTURED_OUTPUT;
		}

		return array_values(array_unique($result));
	}

	private static function number(mixed $value): ?int
	{
		return is_numeric($value) ? (int)$value : null;
	}
}
