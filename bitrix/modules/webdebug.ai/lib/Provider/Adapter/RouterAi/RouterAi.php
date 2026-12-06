<?php

declare(strict_types=1);

namespace WD\AI\Provider\Adapter\RouterAi;

use Throwable;

use WD\AI\Localization\Loc;
use WD\AI\Provider\Adapter\OpenAi\OpenAi;
use WD\AI\Provider\Exception\ProviderException;
use WD\AI\Support\Json;

/**
 * RouterAI aggregator, OpenAI-compatible.
 */
final class RouterAi extends OpenAi
{
	protected const ICON_WEBP = 'UklGRrYGAABXRUJQVlA4WAoAAAAQAAAAPwAAPwAAQUxQSBUCAAABkGNtm9pWyolONMEVmKrk8q3sHTAshaYL'
		. 'bCJOa68hXBprH7cKg/pwDILjmYv6ZkauUkWEA7eRFMl1zNA902/QPjIyn25cOc5FPakHJHY09BjnU2+4HwvE'
		. '+rnL+D9h7vlGANb6HveJN1hRiIQylBajOzb3jb0ZzdFqPkQUXIof3T8Phy/WI/PHHq2X4fD5/jRBJK2W7lwu'
		. 'Fdcqr8pdLj0wLhn2UCIyEhbj0mF3cZnzU5criHtExIXuuZLch8Tln9V4zoirDtUYUnFUlYrElRc1Xoriohas'
		. 'kf+CWFFhK5uPSK/WNM3Wbht53FkTtDGw0Td8/mkYhBgL31A5MLu/LrZMnXscxC6T/8q5bHMQ7zwmskjuuxxd'
		. 'Li/N/WtuqfwMa/9Ax5JDtFC0v5E/x/8O5GcPfaphGqt7HNgzNN8YNYZuamAXU6SNNBF2hdkcMYk/YsLic2bP'
		. 'FUOa6EobmV5gDQ+pIXvwIXUsDV+o99P/hb614QslMf1Abd3u64H3jVjf9nHfflv427fGT9y3A9FteG0Hrhvt'
		. '3ZZpNms9uG5srszquqUVVa2b+cDXbRq4qrisqn0rP7v7JjlSs2+fygwO8TsVc4OVCHpuKRO5ualsyc5Nd6VV'
		. '2bktcSo3tx3FiYq5MV+luegmmht3okVKMyGiqcvKwH9u7a9p6rOB5uYgEtsfelPOmTc8imnBRE/WLxznqpHW'
		. 'tQ+MaABWUDggegQAAJAWAJ0BKkAAQAA+kTaWSCWioiEwGAz4sBIJbADKp2P495llWbkccWur6gPsz3wHmA6G'
		. 'XoAf4DqW+hK9S3+9/9jCAP5B1Tfwl81fEP6Cji0k74N8SeeuAlQQx7xv/U/sEfrNvqrdrWXculNTwv2ZPTPp'
		. 'dvp/ILubueU14ioOGdqxs19WOVo0xNcpERHPX5oFMBmoRGHBg9MGyGWaSMNIwSt+UbfSScn/I24DFRxUIT47'
		. 'NaI/M5iU27f76/tmYAD+4aJr/18GaET4fxFBI0sLGVv/Z3DJpp08fPShRPnrxEszRglHzUCzqs7T73CQOa7W'
		. 'cf2imIoYG2Gck75DbnNd9LSIlLcpSwfeYrO1Fww/f4hh+Kj81zMI/v41BwMkLTHGFdc8ncZx0uxXr5S+PEJn'
		. '9fjmNOez6r3YgP2FINZFo7jGA3/biP85PL/L8u/pUGd2PzmPF34LCPzc63s6BFJV+gaOScRWGcKKRrqK4AOQ'
		. 'O31wi0943v5P2wH5q1IA09IGQ8mirkeSnc5XmB1b+3l9Fi3f3xyNbbApDGsS3X7PY+jc2C1okk0fvb9qMPV5'
		. 'f6+gXiifhCU6YDIGsOzsElyn4HLyplq1hdthTYaGD2ugZ/3dc/4ssar87gSwlX3fv3cliE6IxDV7sFOwzvqC'
		. 'zyEFipBtHOTGNTZsD+xSGiDD1Zh1F0xcdO84R3fVletcnFEtGXKNbMnqMYK81ntd3xA1vvUTtauVaSYXioP2'
		. 'QOMu0CgmTzhcEVCodRZY17Vjr2P9qv072gs+qqoYqvFBLxam4o9CKyUtPDLd9oOtysKM5zFfZXIr1epDGHIh'
		. 'oYn/pnWajNFMyi+aoc9n9xyz5mK210UbNsGd8b0UGL2kZ8BIA4h14a32ToLDXuZSNxz0VKYW2PL8km8WI3A8'
		. 'ptgUKRnfr14zhraCL8QlgSXBoUXL2XydonNB85BDlUT1ndIMASWj9d3+z143//Y8sTyxOv6HBVbog60lS0nI'
		. '0s0GdRWy60CzB44hSDllK/TnKv1UqJtq/AQ22iKRn8FkXq0PzmJ6d8jILPE66n73PrV8VscM4o1+83gROKqN'
		. 'gZepBypdoSpRCXo+OlpgKGcknCPIz3QPc+DtZrOX1gOgVPAbUqsIEUArt0zsAp4MOKqyYSPFEiE9CwhT0eXW'
		. 'Pvjzm56BA6QSiX/OMmXMndP+yDZA+N43YTZu26IovNG7vj67hFQS90IUaaCh44fpioACnZ7C0CVWzBlRse0S'
		. '1FNkAttlc4YCDc9pxcGrDQ7hAChsQ3KoUfeMwMfWA062YGS7SEBzblmSf2l3MfX1fIj3IhqrEJoVw5xQ5Zo9'
		. 'swijmDv/FIGErymrnj6UwsoFttBWXf+jHhu2IhuCr9pVP/tHTWocKucWE+RMHjhrdkioHpxGwvU52oC3VLO5'
		. 'Bupu99leYMcKyqoU3OySiqTa0ZLgoW4CcEfMtijc1U5QhgUywd9PksP+ATVv50awCW1bpJgDTG+SxyUUfF1Z'
		. '3JxUvkOQp8PM7tp5PPEF5jHQDGJvSN8AAA==';

	public static function getId(): string
	{
		return 'routerai';
	}

	public static function getTitle(): string
	{
		return 'RouterAI';
	}

	public static function getDescription(): string
	{
		return (string)Loc::getMessage('DESCRIPTION', class: static::class);
	}

	public static function getRegistrationUrl(): string
	{
		return 'https://routerai.ru/p/S2ENF7AB';
	}

	public static function getDefaults(): array
	{
		return [
			'adapter' => self::getId(),
			'base_url' => 'https://routerai.ru/api/v1',
			'max_tokens' => 16384,
			'model' => 'deepseek/deepseek-chat-v3.1',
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
	 * Get the RouterAI credits endpoint.
	 *
	 * @param array<string, mixed> $settings
	 * @return string|null
	 */
	public static function getBalanceEndpoint(array $settings): ?string
	{
		$baseUrl = is_string($settings['base_url'] ?? null)
			? $settings['base_url']
			: 'https://routerai.ru/api/v1';
		$parts = parse_url($baseUrl);

		if (!is_array($parts) || !is_string($parts['host'] ?? null)) {
			return null;
		}

		$scheme = is_string($parts['scheme'] ?? null) ? $parts['scheme'] : 'https';
		$host = $parts['host'];
		$port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';

		return $scheme . '://' . $host . $port . '/api/v1/credits';
	}

	/**
	 * Parse the RouterAI credits response. Credits are expressed in rubles.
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

		$credits = is_array($data) && is_array($data['data'] ?? null)
			? ($data['data']['credits'] ?? null)
			: null;

		if (!is_int($credits) && !is_float($credits)) {
			return null;
		}

		return [
			'AMOUNT' => (string)$credits,
			'AVAILABLE' => (string)$credits,
			'CURRENCY' => 'RUB',
			'RESERVED' => null,
			'SPENT' => null,
			'UPDATED_AT' => null,
		];
	}

	/**
	 * Parse the RouterAI model list.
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
			$architecture = is_array($item['architecture'] ?? null) ? $item['architecture'] : [];
			$outputs = is_array($architecture['output_modalities'] ?? null)
				? $architecture['output_modalities']
				: [];

			if ($id === '' || !in_array('text', $outputs, true)) {
				continue;
			}

			$models[] = [
				'capabilities' => self::capabilities($item, $architecture),
				'context_window' => is_numeric($item['context_length'] ?? null)
					? (int)$item['context_length']
					: null,
				'id' => $id,
				'max_output_tokens' => null,
				'name' => is_string($item['name'] ?? null) ? $item['name'] : $id,
			];
		}

		return $models;
	}

	/**
	 * @param array<string, mixed> $item
	 * @param array<string, mixed> $architecture
	 * @return list<string>
	 */
	private static function capabilities(array $item, array $architecture): array
	{
		$params = is_array($item['supported_parameters'] ?? null)
			? $item['supported_parameters']
			: [];
		$inputs = is_array($architecture['input_modalities'] ?? null)
			? $architecture['input_modalities']
			: [];
		$result = [self::CAPABILITY_STREAMING];

		if (in_array('tools', $params, true)) {
			$result[] = self::CAPABILITY_TOOLS;
		}

		if (in_array('image', $inputs, true)) {
			$result[] = self::CAPABILITY_VISION;
		}

		if (
			in_array('reasoning', $params, true)
			|| in_array('reasoning_effort', $params, true)
			|| in_array('include_reasoning', $params, true)
		) {
			$result[] = self::CAPABILITY_REASONING;
		}

		if (
			in_array('structured_outputs', $params, true)
			|| in_array('response_format', $params, true)
		) {
			$result[] = self::CAPABILITY_STRUCTURED_OUTPUT;
		}

		return array_values(array_unique($result));
	}
}
