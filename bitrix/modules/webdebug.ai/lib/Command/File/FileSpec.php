<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

/**
 * Parses file specifications from `file:get` input.
 *
 * One line per file: `path`, `path:line`, `path:from:`, `path::to`,
 * `path:from:to`, optionally followed by `:C<context>`.
 */
final class FileSpec
{
	public const MAX_CONTEXT = 20;

	private function __construct()
	{
	}

	/**
	 * Parse multiline input into file specifications.
	 *
	 * @return list<array{line: string, path: string, from: int, to: int, context: int|null, error: string}>
	 */
	public static function parse(string $text, int $limit): array
	{
		$result = [];

		foreach (preg_split('/\R/', $text) ?: [] as $line) {
			$line = trim($line);

			if ($line === '') {
				continue;
			}

			$result[] = ['line' => $line] + self::parseLine($line);

			if (count($result) >= $limit) {
				break;
			}
		}

		return $result;
	}

	/**
	 * Parse one file specification.
	 *
	 * @return array{path: string, from: int, to: int, context: int|null, error: string}
	 */
	public static function parseLine(string $line): array
	{
		$parts = explode(':', trim($line));
		$path = (string)array_shift($parts);
		$context = null;

		if ($parts !== []) {
			$last = (string)end($parts);

			if (preg_match('/^C(\d+)$/i', $last, $matches) === 1) {
				$context = min(self::MAX_CONTEXT, max(0, (int)$matches[1]));
				array_pop($parts);

				if ($parts === []) {
					$context = null;
				}
			}
		}

		$numbers = [];

		while ($parts !== [] && count($numbers) < 2) {
			$last = (string)end($parts);

			if ($last !== '' && !ctype_digit($last)) {
				break;
			}

			$numbers[] = (string)array_pop($parts);
		}

		$path = implode(':', [$path, ...$parts]);

		$from = 0;
		$to = 0;

		if (count($numbers) === 1) {
			$from = (int)$numbers[0];
			$to = $from;
		} elseif (count($numbers) === 2) {
			$to = (int)$numbers[0];
			$from = $numbers[1] === '' ? 0 : (int)$numbers[1];
		}

		$error = '';

		if ($from < 0 || $to < 0) {
			$error = 'range';
		} elseif ($to > 0 && $from > $to) {
			$error = 'range';
		}

		return [
			'context' => $error === '' ? $context : null,
			'error' => $error,
			'from' => $from,
			'path' => $path,
			'to' => $to,
		];
	}
}
