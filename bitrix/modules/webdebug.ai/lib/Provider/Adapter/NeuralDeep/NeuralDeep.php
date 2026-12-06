<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter\NeuralDeep;

use Throwable;

use WD\AI\Localization\Loc;
use WD\AI\Provider\Adapter\OpenAi\OpenAi;
use WD\AI\Provider\Exception\ProviderException;
use WD\AI\Support\Json;

/**
 * NeuralDeep OpenAI-compatible API.
 */
final class NeuralDeep extends OpenAi
{
	protected const ICON_WEBP = 'UklGRp4CAABXRUJQVlA4WAoAAAAQAAAAPwAAPwAAQUxQSJoAAAABcBvbVuPQAKRQgGxt68qwBZlGvFED2pCf'
		. 'Ev6/L5SZiYgJUB+GLu12CifS1qXuDFNRAKTKiF37ALo8hW5HgD2uImYMwIOWqAN0KeAIy1teFsATXofW8F5o'
		. 'K4/QPC/A/58gNM/b0RZeh9bwUrSI5wjLW56qsHIlaAakXkuo24HzvirZS48yP5W0Lj2CL7Q60SbtSmfQ2sZW'
		. 'fRgCVlA4IN4BAABwDACdASpAAEAAPpFCm0mlo6MhKAoAsBIJZADK3BXfvNIA/p/9y4AD9Zusy/Y79qvaAMBe'
		. 'zWSvRS2jf0cPuUygFSNGIlT9t59Yy/j4bxIHqTuWDQdQjS4vkrRDyEkvebzvwTH3pHC1tBOIUEAA/vtvb9Ff'
		. 'bzAoQyhzOgLOCxekdupVJ1zoR00eq1i4uWsU6d/U6Iq7Vkktr+TqrBWX/3XG4S1jE5tNS6MOl5rR0fu4xoGr'
		. 'U2p3JArG8vn2kwGeyQWoWrUFoTsXtqVIsdPc9q9J4vcczwzugVCVyayP0wmXDBPzQWRuCj6n0i/KIEHXsXoT'
		. '+uP9ehqBl0gnjF0+CrteRxvxcbjVFEuvAfc87CVDbvVKLUS2Xa21HvX2nTH2ZX9bHBfAP/Iyw8qF4yoJzMB7'
		. 'grs+/Wgkmir+V0IzMMJ2aBiF5Tj396HeVKeOqdT38D9jSppTQILOKQHZqpWRSt/wjt/tXYwaz/IyV8HMisi9'
		. 'R//EoELpgPIFD+pahw32xWJg8o5l6WmFuMhzoimSYWXb5HrAAsysqUefDFG9UxtPAep/5dnwgQh9KJp2H60G'
		. '7+lE/4e2MErgsVLgrftmOnQLT4TbhiW/CmxIVAKMXPaaStGNoY+iuaFXuuNZOAAA';

	public static function getId(): string
	{
		return 'neuraldeep';
	}

	public static function getTitle(): string
	{
		return 'NeuralDeep';
	}

	public static function getDescription(): string
	{
		return (string)Loc::getMessage('DESCRIPTION', class: static::class);
	}

	public static function getRegistrationUrl(): string
	{
		return 'https://hub.neuraldeep.ru/?ref=YCSRYNB';
	}

	public static function getDefaults(): array
	{
		return [
			'adapter' => self::getId(),
			'base_url' => 'https://api.neuraldeep.ru/v1',
			'max_tokens' => 16384,
			'model' => 'qwen3.6-35b-a3b',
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
	 * Get the NeuralDeep limits endpoint.
	 *
	 * @param array<string, mixed> $settings
	 * @return string|null
	 */
	public static function getBalanceEndpoint(array $settings): ?string
	{
		$baseUrl = is_string($settings['base_url'] ?? null)
			? $settings['base_url']
			: 'https://api.neuraldeep.ru/v1';
		$parts = parse_url($baseUrl);

		if (!is_array($parts) || !is_string($parts['host'] ?? null)) {
			return null;
		}

		$scheme = is_string($parts['scheme'] ?? null) ? $parts['scheme'] : 'https';
		$host = $parts['host'];
		$port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';

		return $scheme . '://' . $host . $port . '/v1/limits';
	}

	/**
	 * Parse the NeuralDeep wallet balance.
	 *
	 * Only keys in wallet mode have a monetary balance. Subscription keys
	 * return null so the caller falls back to a regular models check.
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

		if (!is_array($data)) {
			return null;
		}

		$decision = is_array($data['decision'] ?? null) ? $data['decision'] : [];

		if (($decision['can_request'] ?? true) === false) {
			return ['ERROR' => self::decisionError($decision, $data)];
		}

		$wallet = is_array($data['wallet'] ?? null) ? $data['wallet'] : null;
		$balance = self::balanceNumber($wallet['balance_rub'] ?? null);

		if ($balance === null) {
			return null;
		}

		return [
			'AMOUNT' => $balance,
			'AVAILABLE' => $balance,
			'CURRENCY' => 'RUB',
			'RESERVED' => null,
			'SPENT' => self::balanceNumber($wallet['spent_rub_30d'] ?? null),
			'UPDATED_AT' => is_string($data['observed_at'] ?? null) ? $data['observed_at'] : null,
		];
	}

	/**
	 * Parse the NeuralDeep model list.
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
			if (!is_array($item) || ($item['type'] ?? null) !== 'chat') {
				continue;
			}

			$id = is_string($item['id'] ?? null) ? $item['id'] : '';

			if ($id === '') {
				continue;
			}

			$limit = is_array($item['limit'] ?? null) ? $item['limit'] : [];
			$capabilities = is_array($item['capabilities'] ?? null) ? $item['capabilities'] : [];
			$models[] = [
				'capabilities' => self::capabilities($capabilities),
				'context_window' => self::intNumber($limit['context'] ?? null),
				'id' => $id,
				'max_output_tokens' => self::intNumber($limit['output'] ?? null),
				'name' => $id,
			];
		}

		return $models;
	}

	/**
	 * @param array<string, mixed> $capabilities
	 * @return list<string>
	 */
	private static function capabilities(array $capabilities): array
	{
		$result = [self::CAPABILITY_STREAMING];

		if (($capabilities['tools'] ?? false) === true) {
			$result[] = self::CAPABILITY_TOOLS;
		}

		if (($capabilities['vision'] ?? false) === true) {
			$result[] = self::CAPABILITY_VISION;
		}

		if (($capabilities['reasoning'] ?? false) === true) {
			$result[] = self::CAPABILITY_REASONING;
		}

		return array_values(array_unique($result));
	}

	/**
	 * @param array<string, mixed> $decision
	 * @param array<string, mixed> $data
	 */
	private static function decisionError(array $decision, array $data): string
	{
		$notices = array_merge(
			is_array($decision['blockers'] ?? null) ? $decision['blockers'] : [],
			is_array($decision['notices'] ?? null) ? $decision['notices'] : []
		);

		foreach ($notices as $notice) {
			if (is_string($notice) && trim($notice) !== '') {
				return trim($notice);
			}

			if (is_array($notice) && is_string($notice['message'] ?? null)) {
				return trim($notice['message']);
			}
		}

		$status = is_array($data['key'] ?? null) && is_string($data['key']['status'] ?? null)
			? $data['key']['status']
			: '';

		return $status === '' ? 'NeuralDeep request is blocked.' : "NeuralDeep key status: {$status}.";
	}

	private static function balanceNumber(mixed $value): ?string
	{
		if (is_string($value) && trim($value) !== '') {
			return trim($value);
		}

		return is_int($value) || is_float($value) ? (string)$value : null;
	}

	private static function intNumber(mixed $value): ?int
	{
		return is_numeric($value) ? (int)$value : null;
	}
}
