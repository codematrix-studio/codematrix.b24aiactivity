<?php

declare(strict_types=1);

namespace WD\AI\Api\Routing;

/**
 * Extracts route macros from a URL.
 *
 * Supported macros:
 * - `{name}` — any non-slash value;
 * - `{name:int}` — digits;
 * - `{name:float}` — digits and dots;
 * - `{name:<regexp>}` — custom regular expression.
 */
final class UrlMacro
{
	private const BRACE_OPEN = '__brace_open__';
	private const BRACE_CLOSE = '__brace_close__';

	private function __construct()
	{
	}

	/**
	 * Match a URL against a route pattern.
	 *
	 * @return array<string, mixed>|null Macros values or null when the URL does not match
	 */
	public static function match(string $pattern, string $url): ?array
	{
		/** @var array<int, array<string, string>> $macros */
		$macros = [];
		$prepared = static::replaceBraces($pattern);

		$replaced = preg_replace_callback(
			'#\{(.*?)\}#',
			static function (array $match) use (&$macros): string {
				return static::replaceCallback($match, $macros);
			},
			$prepared
		);

		if (!is_string($replaced)) {
			return null;
		}

		$found = preg_match_all("#^{$replaced}$#", $url, $matches);
		if (!$found) {
			return null;
		}

		array_shift($matches);

		$result = [];
		foreach (array_values($macros) as $index => $macro) {
			$value = (string)($matches[$index][0] ?? '');
			$result[(string)$macro['FIELD']] = static::correctType($value, (string)$macro['TYPE']);
		}

		return $result;
	}

	/**
	 * Replace one macro with a capturing group.
	 *
	 * @param string[] $match
	 * @param array<int, array<string, mixed>> $macros
	 * @return string
	 */
	private static function replaceCallback(array $match, array &$macros): string
	{
		$raw = static::restoreBraces((string)($match[1] ?? ''));
		[$field, $type] = array_pad(explode(':', $raw, 2), 2, '');

		$regexp = static::replaceStandardType($type);
		if ($regexp === '') {
			$regexp = '[\w\d\-\.]+';
		}

		$macros[] = [
			'FIELD' => $field,
			'TYPE' => $regexp !== $type ? $type : '',
		];

		return "({$regexp})";
	}

	/**
	 * Protect `{N,M}` quantifiers from being treated as macros.
	 * @return string
	 */
	private static function replaceBraces(string $pattern): string
	{
		return preg_replace(
			'#\{([\d,]+)\}#',
			self::BRACE_OPEN . '$1' . self::BRACE_CLOSE,
			$pattern
		) ?: '';
	}

	/**
	 * Restore protected braces.
	 * @return string
	 */
	private static function restoreBraces(string $value): string
	{
		return str_replace(
			[self::BRACE_OPEN, self::BRACE_CLOSE],
			['{', '}'],
			$value
		);
	}

	/**
	 * Convert a standard macro type to a regular expression.
	 * @return string
	 */
	private static function replaceStandardType(string $type): string
	{
		return match ($type) {
			'int' => '[\d]+',
			'float' => '[\d\.]+',
			'string' => '[^}/]+',
			default => $type,
		};
	}

	/**
	 * Convert a matched value to the declared type.
	 * @return mixed
	 */
	private static function correctType(string $value, string $type): mixed
	{
		return match ($type) {
			'int' => (int)$value,
			'float' => (float)$value,
			default => $value,
		};
	}
}
