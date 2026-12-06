<?php

declare(strict_types=1);

namespace WD\AI\Bitrix;

/**
 * Normalization helpers for site template conditions.
 */
final class SiteTemplate
{
	public const TYPE_DEFAULT = 'default';

	public const TYPE_PATH = 'path';

	public const TYPE_URL = 'url';

	/**
	 * Normalize a folder path used by CSite::InDir().
	 *
	 * @param string $path
	 * @return string Empty string when the path is invalid.
	 */
	public static function normalizePath(string $path): string
	{
		$path = trim(str_replace('\\', '/', $path));

		if (
			$path === ''
			|| str_contains($path, "\0")
			|| str_contains($path, '?')
			|| str_contains($path, '#')
			|| preg_match('#^[a-z]:/#i', $path) === 1
			|| preg_match('#(^|/)\.\.(/|$)#', $path) === 1
		) {
			return '';
		}

		if (!str_starts_with($path, '/')) {
			$path = '/' . $path;
		}

		$path = (string)preg_replace('#/+#', '/', $path);

		if (!str_ends_with($path, '/')) {
			$path .= '/';
		}

		return $path;
	}

	/**
	 * Build a folder condition.
	 *
	 * @param string $path
	 * @return string|null
	 */
	public static function pathCondition(string $path): ?string
	{
		$path = self::normalizePath($path);

		if ($path === '') {
			return null;
		}

		return "CSite::InDir('" . addslashes($path) . "')";
	}

	/**
	 * Build a URL parameter condition.
	 *
	 * @param string $param
	 * @param string $value
	 * @return string|null
	 */
	public static function urlCondition(string $param, string $value): ?string
	{
		$param = trim($param);
		$value = trim($value);

		if (
			$param === ''
			|| $value === ''
			|| str_contains($param, "\0")
			|| str_contains($value, "\0")
		) {
			return null;
		}

		return '($_GET[\'' . addslashes($param) . '\'] ?? "") == \''
			. addslashes($value) . '\'';
	}

	/**
	 * Get a stable key for a supported condition.
	 *
	 * @param string $condition
	 * @return string|null
	 */
	public static function conditionKey(string $condition): ?string
	{
		$condition = trim($condition);

		if ($condition === '') {
			return self::TYPE_DEFAULT;
		}

		if (
			preg_match(
				'/^CSite::InDir\(\s*\'((?:\\\\.|[^\'])*)\'\s*\)$/',
				$condition,
				$matches
			) === 1
		) {
			$path = self::normalizePath(stripslashes($matches[1]));

			return $path === '' ? null : self::TYPE_PATH . ':' . $path;
		}

		$patterns = [
			'/^\(\$_GET\[\'((?:\\\\.|[^\'])*)\'\] \?\? ""\) == \'((?:\\\\.|[^\'])*)\'$/',
			'/^\$_GET\[\'((?:\\\\.|[^\'])*)\'\] == \'((?:\\\\.|[^\'])*)\'$/',
		];

		foreach ($patterns as $pattern) {
			if (preg_match($pattern, $condition, $matches) !== 1) {
				continue;
			}

			$param = stripslashes($matches[1]);
			$value = stripslashes($matches[2]);

			return self::TYPE_URL . ':' . json_encode([$param, $value]);
		}

		return null;
	}

	/**
	 * Get the sort value for a new condition rule.
	 *
	 * @param string $condition
	 * @return int
	 */
	public static function sortForCondition(string $condition): int
	{
		$key = self::conditionKey($condition);

		return match (true) {
			$key !== null && str_starts_with($key, self::TYPE_PATH . ':') => 100,
			$key !== null && str_starts_with($key, self::TYPE_URL . ':') => 200,
			default => 500,
		};
	}
}
