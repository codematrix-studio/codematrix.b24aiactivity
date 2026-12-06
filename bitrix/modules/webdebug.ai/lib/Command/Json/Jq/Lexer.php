<?php

declare(strict_types=1);

namespace WD\AI\Command\Json\Jq;

use WD\AI\Command\CommandException;

/**
 * Tokenizes a supported subset of the jq filter language.
 */
final class Lexer
{
	/**
	 * @return list<array{type: string, value: mixed, offset: int}>
	 */
	public function tokenize(string $source): array
	{
		$tokens = [];
		$length = strlen($source);
		$offset = 0;

		while ($offset < $length) {
			$char = $source[$offset];

			if (ctype_space($char)) {
				$offset++;
				continue;
			}

			if ($char === '#') {
				$newline = strpos($source, "\n", $offset);
				$offset = $newline === false ? $length : $newline + 1;
				continue;
			}

			$pair = substr($source, $offset, 2);

			if (in_array($pair, ['==', '!=', '<=', '>=', '//'], true)) {
				$tokens[] = ['type' => $pair, 'value' => $pair, 'offset' => $offset];
				$offset += 2;
				continue;
			}

			if (str_contains('.|,()[]{}:?+-*/%<>', $char)) {
				$tokens[] = ['type' => $char, 'value' => $char, 'offset' => $offset];
				$offset++;
				continue;
			}

			if ($char === '"') {
				[$value, $next] = $this->readString($source, $offset);
				$tokens[] = ['type' => 'string', 'value' => $value, 'offset' => $offset];
				$offset = $next;
				continue;
			}

			if (ctype_digit($char)) {
				if (preg_match('/\d+(?:\.\d+)?(?:[eE][+-]?\d+)?/A', $source, $matches, 0, $offset) !== 1) {
					throw new CommandException('Invalid number at offset ' . $offset);
				}

				$raw = $matches[0];
				$tokens[] = [
					'type' => 'number',
					'value' => str_contains($raw, '.') || stripos($raw, 'e') !== false
						? (float)$raw
						: (int)$raw,
					'offset' => $offset,
				];
				$offset += strlen($raw);
				continue;
			}

			if (preg_match('/[A-Za-z_][A-Za-z0-9_]*/A', $source, $matches, 0, $offset) === 1) {
				$tokens[] = ['type' => 'identifier', 'value' => $matches[0], 'offset' => $offset];
				$offset += strlen($matches[0]);
				continue;
			}

			throw new CommandException('Unexpected character `' . $char . '` at offset ' . $offset);
		}

		$tokens[] = ['type' => 'eof', 'value' => null, 'offset' => $offset];

		return $tokens;
	}

	/**
	 * @return array{0: string, 1: int}
	 */
	private function readString(string $source, int $offset): array
	{
		$length = strlen($source);
		$index = $offset + 1;
		$result = '';

		while ($index < $length) {
			$char = $source[$index];

			if ($char === '"') {
				return [$result, $index + 1];
			}

			if ($char === '\\') {
				$index++;
				$escape = $source[$index] ?? '';

				$result .= match ($escape) {
					'n' => "\n",
					'r' => "\r",
					't' => "\t",
					'"' => '"',
					'\\' => '\\',
					'/' => '/',
					default => throw new CommandException('Invalid string escape'),
				};
				$index++;
				continue;
			}

			$result .= $char;
			$index++;
		}

		throw new CommandException('Unterminated string literal');
	}
}
