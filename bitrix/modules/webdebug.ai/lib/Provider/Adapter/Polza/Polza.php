<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter\Polza;

use Throwable;

use WD\AI\Localization\Loc;
use WD\AI\Plugin\Api\Provider\AbstractProvider;
use WD\AI\Provider\Exception\ProviderException;
use WD\AI\Support\Json;

/**
 * Polza.ai aggregator, OpenAI-compatible.
 */
final class Polza extends AbstractProvider
{
	protected const ICON_WEBP = 'UklGRtQJAABXRUJQVlA4WAoAAAAQAAAAdwAAdwAAQUxQSIUFAAABoEVr2/E4e2rbtm3bbjO1+du2Udu2'
		. 'bdu2bZ03+fIlT/HlfR98M8cR4UCSpLaZ3XUOkozFAT8AWVVZ+RLJermyCvhXPR1kyenpW4oFkalgUb8y'
		. 'Ftka41eO8DnsVy7yuZTgU6BKXk3yVcmvRcMziHi0pha1jyHi6QYq9Ap7/5QBHQIhz4aEeynQzRtEt7sG'
		. 'ASd2o/vqBdHtIYgxBivEaDlMMVo8FothiMXCsVqSOAfRatEQLERMCBYMyTJ4Q7JYiBbBE6KFQrYE76Ll'
		. '3i6njrnF54qDSHcffjgK8TmCyDI3ujqMTPPeweQel+NR5Frv9tJtPPYsRWSbfpvNrOSrOGxMORvZivSj'
		. '9fMS75gKSeYxfoNkMBVR42bDMAowDiDJDCoLkgKMQwGFG9o5gxKMAIBEo2lMTgwAI1BCZ+ylI4rwr2cT'
		. '/6Aw1LNB/6KI8tuoLsPv4NH31MDvMtSwkVeGH8GrDyNmol+Clx9lyAM2HRXha8MZxtj43cEQw9ciHAUr'
		. 'NYMSfGo6xzikHu5TCUI1wa6AI8D7YFDbVzE7EAAD7wvgxAGoeACY1OjZO542BBMDyVgqcR1bRh3p3p85'
		. '8720YKS3SJTcBZjqKhEtd+DSUSBqbsWltWIA4niux6Ue+4v07GbjkiPCjKJXA1vreVH0o7x88j+STbGx'
		. 'h05adCNEe3a1QADyraUUS5HDRy/Y9uvQ2KIA0JPWIdxfMW3ahKFDf//++4/fe69rl7im9bKCVUkLVKlS'
		. 'MBlYla1e07guXd977+Pvv/996NAJ06atOI4UBXtAFeqvuT0F8FT2/xOe7XVODSsPPKXYTv3FK61EqtYl'
		. '41BqORq1oxKHZOuQquWMCeUlSeiHbpK18USmpySTZAmSeR7lVOmJiGTZgwSdzkck0SykwxvSTKCRnTga'
		. 'vZ+HxkjU0mhSQ9mLRJ1KTeE/1NNPBCYxWgOBn1FT39j/ty6joVSx8gmqEn3PxkbWMNRGvwjqKtLTco0s'
		. 'VTPT2UVtuV3kWugYIx0c1FewkYkTPC4ai9wg+kFP0xm6oBCzKaSOJf0z9Ifej6UwMlUmlg/RJ8yIpRKX'
		. '2rHM9B2VudTxHe+J3SkbyweIPntJMod5bjO8JN0zXxA0DvlOMVePbB/kr/PVUOYsk/V85avzcwXmjImv'
		. 'zs/R98GiLRz2gUX9o+ir/rd8hHFkaoFNnyL6qt6YTme+r+qN0UAg5VEqZ9OI11fy9WTu+zSeFJCvJxXq'
		. '59zHKJwrqFA/a4wXUs2KWrd9fhqN8YLO+Kispbw7XFdnfFTFIbIjJfBUdfTFqOf1l8bWAJ5S7iASqkge'
		. '/660j39zED66bJ065QijhBz28e9KWvsPdgeAomMP3bLoLq2MiqzPDwIqsCFCO6h3bft1aEwR2fmNx/kE'
		. '8lh7WoWstXw28KaR4vH8VTyer4vH85PxeD42Hs8/+2K+Pf2Hs2Z9kE5+vt036wvPGsmvLyQc6ym1Q7Lr'
		. 'R90dw7HrJ7x+VMvOcdn1sj5hY4chvF52zD6DK7s++JHq+mDehGI9NH/8Wf+1d6anRBgBAInGIElTEr9l'
		. 'hAinwEqDsATjAJKQx/ILkgKMkyDcAOzq5QowFZLMQ7KWJYOpArh9aKf1MJ9ZyVdxNmpjqtkC6Qs09ebf'
		. 'XLoNWdqzTOS2ku8hU/clwrGqJKJlgZ7DYUfLzi0+tx29AHQLMzrti3wuBRzWF2nZ7QESQMBhRMtuD5Dh'
		. 'rcnRstsDhHhnYrTs9gApPCZFy24PEMNrQrTs9gA5YmyNlt0eIEisLdGy2wMkMVgj1lo1FAcaQFzIW170'
		. 'AQ01PPOWozVBB6h17F0x1QCUlL9aHgAtAPJWyweaEsemBJ/DfA77lbF8xviVokEur4r4Fejh8Ah1B/+q'
		. '0vIXjAnl5RVBFAAAVlA4ICgEAABwGgCdASp4AHgAPok2lkelIyIhMBv9eKARCWwDJAfgB+gHiAfQB/AE'
		. 'jdGX+o/JnxHOXeX/KbouOoPCHLvHX7Df139h/Kr4If0n2NeYB+h36r/2rs+eYD9U/2l95n9VesA/xf+A'
		. '9aP/h+yd6AH7Oeq5/iP3a+Bv9w/3U9m3///9vsAP3////IAfwD8AP1d/P3v8Uli8e/0/UHHo6JtiZK1+'
		. '637SdBAb6+ZJbGcNye1bbPYiqKFVkZ+tu0ythj4RdXIBrKXh5dlLWW8XhQea6t0qFo+oqR7FNoSMDj4A'
		. 'AP78rR0fLGs//6jW//6hHbIOejmCIHSS6AD1p+AsZr8Eul//qNb//qE7WvbtZdeEsb//PRIcIaOoL/s+'
		. 'U6GHdJcGijLOZ+7MfAHdz/UndRhK+Y0N+5zZ1yQe8ivlQnl6mOzRj+pupB/J6IJ2GxIZaiGMZrWozIX5'
		. 'xNG08LK2yj4QYzK2IknUm28jU4x5Z+EYW93/Cohdc9WY7nE6aCS2Z78QImQ3IJfDRwBRw1J+0R8Ef6wR'
		. '+tYMNZKH4HHlFk5hv6IfYMTVT3v+89qLsObPEaqIE6+o7gq7HEfhiI5URhD95wqGi8ujzxxQQK5tP+/i'
		. 'nkfJSO4S8W5OgAgjG5+6CGprGsplYsVpqPzZx1YUpGFV08WBA//dqnATOOjtWz66Mfp1NYCXSmwFHLQ6'
		. 'G8OaQ2HTCTQeXH72cUIm7MtshOAyQTlN0dwSD04QcNraP/4TN8Oflndup/iN19pmf5uYlQH6SzpFDwq0'
		. 'K1WCO7jlOjHIWEUx/4X6GVcAGoFyCPWeUqQWfeOlfxnvH+G6Efi0PcRyBAck3Pbo3fCR1XuYcB0ye6x9'
		. 'Q15DBgCM21ExACdOdhMvN8qh8eOaSjqKM0wlodBA7OM2wxq/jEqFUp4JCSm+tmHYpLYb03cFP7j8rLjs'
		. 'stmdZ58I4DSb0z9M7NYgLjXNO0bPX7SIJASX2X8LzfmSlz6J4Hflqo0bA9i+bXeUdN/g3n8hGaTDRfNS'
		. 'ELdeqwYUWmn/k4R4iAlNGjmReF/iIkwtNB5itKmMDUb/e+Y/gkJQU/EXG/67dxkhon1cPjCN0Cy1C0pf'
		. 'bp4NTV40kUmdEvfEpJUaJR8YuSpPhX2bfaBGVU1CBVUKRBmYcB+ze7FRXWz2nKBTu2FRNvcCFuP9Vo7d'
		. 'aDFM+uNn1lRstmpbKyt2FwIs/zRShdII4Y8lTU0XPt7v3ulkmO01fXST/7DKx4UXa7zKe9g+Hjfz+UHx'
		. 'YvC3aX3hkIZSYTwaOEHu/ThR5Y24iRmYgReEAPQSXA7XCXZ/LnWRLnGhro2XTPVBWbyO8//97zFC/qGq'
		. 'l/jzjtfvUPvTrK1bvJ8gnWhNsOTDWvdLAozce7DToAdK/xmBMSDHq0cC0QR7sX96dZSst7Vs8CA2f9XB'
		. 'AAAAAA==';

	public static function getId(): string
	{
		return 'polza';
	}

	public static function getTitle(): string
	{
		return 'Polza.ai';
	}

	public static function getDescription(): string
	{
		return (string)Loc::getMessage('DESCRIPTION', class: static::class);
	}

	public static function getRegistrationUrl(): string
	{
		return 'https://polza.ai/?referral=cnOgG12RIR';
	}

	public static function getDefaults(): array
	{
		return [
			'adapter' => self::getId(),
			'base_url' => 'https://polza.ai/api/v1',
			'max_tokens' => 16384,
			'model' => 'openai/gpt-4o',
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
				'id' => 'openai/gpt-4o',
				'max_output_tokens' => 16384,
				'title' => 'OpenAI GPT-4o',
			],
		];
	}

	/**
	 * Get the Polza balance endpoint.
	 *
	 * @param array<string, mixed> $settings
	 * @return string|null
	 */
	public static function getBalanceEndpoint(array $settings): ?string
	{
		$baseUrl = is_string($settings['base_url'] ?? null)
			? $settings['base_url']
			: 'https://polza.ai/api/v1';
		$parts = parse_url($baseUrl);

		if (!is_array($parts) || !is_string($parts['host'] ?? null)) {
			return null;
		}

		$scheme = is_string($parts['scheme'] ?? null) ? $parts['scheme'] : 'https';
		$host = $parts['host'];
		$port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';

		return $scheme . '://' . $host . $port . '/api/v2/balance';
	}

	/**
	 * Parse the Polza balance response.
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

		$amount = self::balanceNumber($data['amount'] ?? null);

		if ($amount === null) {
			return null;
		}

		return [
			'AMOUNT' => $amount,
			'AVAILABLE' => self::balanceNumber($data['available'] ?? null),
			'CURRENCY' => 'RUB',
			'RESERVED' => self::balanceNumber($data['reservedAmount'] ?? null),
			'SPENT' => self::balanceNumber($data['spentAmount'] ?? null),
			'UPDATED_AT' => is_string($data['updatedAt'] ?? null) ? $data['updatedAt'] : null,
		];
	}

	private static function balanceNumber(mixed $value): ?string
	{
		if (is_string($value) && trim($value) !== '') {
			return trim($value);
		}

		return is_int($value) || is_float($value) ? (string)$value : null;
	}

	public static function getModelsEndpoint(array $settings): string
	{
		$baseUrl = is_string($settings['base_url'] ?? null) ? $settings['base_url'] : '';

		return rtrim($baseUrl, '/') . '/models?type=chat&include_providers=true&include_capabilities=true';
	}

	/**
	 * Parse the Polza model list.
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

			if ($id === '') {
				continue;
			}

			$models[] = [
				'capabilities' => self::capabilities($item),
				'context_window' => self::number($item['context_length'] ?? null),
				'id' => $id,
				'max_output_tokens' => self::number($item['max_completion_tokens'] ?? null),
				'name' => is_string($item['name'] ?? null) ? $item['name'] : '',
			];
		}

		return $models;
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

	/**
	 * Resolve model capabilities from the public model payload.
	 *
	 * @param array<string, mixed> $item
	 * @return list<string>
	 */
	private static function capabilities(array $item): array
	{
		$architecture = is_array($item['architecture'] ?? null) ? $item['architecture'] : [];
		$input = is_array($architecture['input_modalities'] ?? null)
			? $architecture['input_modalities']
			: [];
		$topProvider = is_array($item['top_provider'] ?? null) ? $item['top_provider'] : [];
		$providerCapabilities = is_array($topProvider['capabilities'] ?? null)
			? $topProvider['capabilities']
			: [];
		$capabilities = [self::CAPABILITY_STREAMING];

		if (self::supported($providerCapabilities['tools'] ?? null)) {
			$capabilities[] = self::CAPABILITY_TOOLS;
		}

		if (self::supported($providerCapabilities['json_schema_strict'] ?? null)) {
			$capabilities[] = self::CAPABILITY_STRUCTURED_OUTPUT;
		}

		if (in_array('image', $input, true)) {
			$capabilities[] = self::CAPABILITY_VISION;
		}

		if (
			is_array($item['reasoning'] ?? null)
			|| is_array($topProvider['reasoning'] ?? null)
			|| self::supported($providerCapabilities['reasoning_effort'] ?? null)
		) {
			$capabilities[] = self::CAPABILITY_REASONING;
		}

		return array_values(array_unique($capabilities));
	}

	/**
	 * Check a Polza capability object reports support.
	 */
	private static function supported(mixed $capability): bool
	{
		return is_array($capability) && ($capability['status'] ?? null) === 'supported';
	}

	private static function number(mixed $value): ?int
	{
		return is_numeric($value) ? (int)$value : null;
	}
}
