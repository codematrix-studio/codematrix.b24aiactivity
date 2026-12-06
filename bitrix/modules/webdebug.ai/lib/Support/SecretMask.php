<?php

declare(strict_types=1);

namespace WD\AI\Support;

/**
 * Replaces secret values in configuration data and PHP source snippets.
 */
final class SecretMask
{
	private const NAME_PATTERN = '/('
		. 'password|passwd|pass|pwd|secret|token|private[_-]?key'
		. '|crypto[_-]?key|api[_-]?key|license[_-]?key'
		. ')/i';

	private function __construct()
	{
	}

	/**
	 * Check a key or variable name looks secret.
	 * @return bool
	 */
	public static function isSecretName(string $name): bool
	{
		return preg_match(self::NAME_PATTERN, $name) === 1;
	}

	/**
	 * Recursively replace secret values in an array.
	 *
	 * @param array<mixed> $data
	 * @return array<mixed>
	 */
	public static function maskArray(array $data): array
	{
		$result = [];

		foreach ($data as $key => $value) {
			if (is_string($key) && self::isSecretName($key)) {
				$result[$key] = '***';
				continue;
			}

			if (is_array($value)) {
				$result[$key] = self::maskArray($value);
				continue;
			}

			$result[$key] = is_scalar($value) || $value === null
				? $value
				: '[' . get_debug_type($value) . ']';
		}

		return $result;
	}

	/**
	 * Replace values assigned to secret PHP variables and constants.
	 * @return string
	 */
	public static function maskPhp(string $source): string
	{
		$source = preg_replace_callback(
			'/(\$[A-Za-z_][A-Za-z0-9_]*\s*=\s*)([\'"])(?:\\\\.|(?!\2).)*\2/is',
			static function (array $match): string {
				return self::isSecretName($match[1])
					? $match[1] . $match[2] . '***' . $match[2]
					: $match[0];
			},
			$source
		) ?? $source;

		$source = preg_replace_callback(
			'/(\bdefine\s*\(\s*([\'"])([A-Za-z_][A-Za-z0-9_]*)\2\s*,\s*)([^)]*)(\))/i',
			static function (array $match): string {
				return self::isSecretName($match[3])
					? $match[1] . $match[2] . '***' . $match[2] . $match[5]
					: $match[0];
			},
			$source
		) ?? $source;

		$source = preg_replace_callback(
			'/(\bconst\s+([A-Za-z_][A-Za-z0-9_]*)\s*=\s*)([^;]+)(;)/i',
			static function (array $match): string {
				return self::isSecretName($match[2])
					? $match[1] . "'***'" . $match[4]
					: $match[0];
			},
			$source
		) ?? $source;

		return $source;
	}
}
