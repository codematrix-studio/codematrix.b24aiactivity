<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use ParseError;

/**
 * PHP syntax checks shared by lint and file write commands.
 */
final class PhpSyntax
{
	private function __construct()
	{
	}

	public static function isPhpPath(string $path): bool
	{
		return strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'php';
	}

	/**
	 * Check PHP syntax without executing the code.
	 *
	 * @return list<array{message: string, line: int}>
	 */
	public static function lint(string $code): array
	{
		try {
			$tokens = token_get_all($code, TOKEN_PARSE);
			unset($tokens);
		} catch (ParseError $error) {
			return [[
				'line' => $error->getLine(),
				'message' => $error->getMessage(),
			]];
		}

		return [];
	}
}
