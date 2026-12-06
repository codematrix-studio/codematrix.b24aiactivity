<?php

declare(strict_types=1);

namespace WD\AI\Audit;

/**
 * Replaces conversation content and image payloads in provider logs with
 * compact placeholders.
 */
final class PayloadSanitizer
{
	private const CONTENT_KEYS = [
		'arguments',
		'content',
		'input',
		'reasoning_content',
		'system',
		'text',
	];

	private const IMAGE_PATTERN = '#^data:image/([a-z0-9.+-]+);base64,#i';

	/**
	 * @param array<string, mixed> $payload
	 * @return array<string, mixed>
	 */
	public static function sanitize(array $payload): array
	{
		foreach ($payload as $key => $value) {
			if ($key === 'tools' && is_array($value)) {
				$payload[$key] = self::sanitizeTools($value);

				continue;
			}

			$payload[$key] = self::sanitizeValue($value, (string)$key);
		}

		return $payload;
	}

	/**
	 * @return mixed
	 */
	private static function sanitizeValue(mixed $value, ?string $key): mixed
	{
		if (is_array($value)) {
			foreach ($value as $itemKey => $item) {
				$value[$itemKey] = self::sanitizeValue($item, (string)$itemKey);
			}

			return $value;
		}

		if (!is_string($value)) {
			return $value;
		}

		if (preg_match(self::IMAGE_PATTERN, $value, $matches) === 1) {
			return self::imagePlaceholder($value, $matches[1]);
		}

		if ($key !== null && in_array($key, self::CONTENT_KEYS, true)) {
			return sprintf('[%s omitted: %d chars]', $key, mb_strlen($value));
		}

		return $value;
	}

	/**
	 * @param array<mixed> $tools
	 * @return list<array<string, mixed>>
	 */
	private static function sanitizeTools(array $tools): array
	{
		$result = [];

		foreach ($tools as $tool) {
			if (!is_array($tool)) {
				continue;
			}

			$item = [];
			$type = $tool['type'] ?? null;
			$name = $tool['name'] ?? ($tool['function']['name'] ?? null);

			if (is_string($type) && $type !== '') {
				$item['type'] = $type;
			}

			if (is_string($name) && $name !== '') {
				$item['name'] = $name;
			}

			if ($item !== []) {
				$result[] = $item;
			}
		}

		return $result;
	}

	private static function imagePlaceholder(string $value, string $mime): string
	{
		$bytes = (int)(strlen($value) * 3 / 4);
		$size = max(1, (int)round($bytes / 1024));

		return sprintf('[image omitted: image/%s, ~%d KB]', strtolower($mime), $size);
	}
}
