<?php

declare(strict_types=1);

namespace WD\AI\Http;

/**
 * Wraps external text so the model does not confuse it with its own prompt.
 */
final class ForeignContent
{
	private const START = '--- FOREIGN CONTENT START ---';

	private const END = '--- FOREIGN CONTENT END ---';

	/**
	 * Wrap untrusted text in a fenced, indented block.
	 *
	 * @return string
	 */
	public static function wrap(string $text): string
	{
		$text = preg_replace('/`{3,}|~{3,}/u', '', $text) ?? $text;
		$text = preg_replace(
			'/-{3}\s*FOREIGN\s+CONTENT\s+(?:START|END)\s*-{3}/iu',
			'',
			$text
		) ?? $text;
		$lines = [];

		foreach (explode("\n", $text) as $line) {
			$lines[] = "\t" . $line;
		}

		return self::START . "\n```text\n" . implode("\n", $lines) . "\n```\n" . self::END;
	}
}
