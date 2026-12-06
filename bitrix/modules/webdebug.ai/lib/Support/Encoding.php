<?php

declare(strict_types=1);

namespace WD\AI\Support;

use ValueError;

class Encoding
{
	/**
	 * Convert text from the source charset to UTF-8.
	 *
	 * @param string $text
	 * @param string $charset
	 * @return string
	 */
	public static function toUtf8(string $text, string $charset = ''): string
	{
		$charset = trim($charset);

		if ($charset === '' || strtoupper($charset) === 'UTF-8') {
			return mb_scrub($text, 'UTF-8');
		}

		try {
			$result = mb_convert_encoding($text, 'UTF-8', $charset);

			return is_string($result) ? $result : $text;
		} catch (ValueError) {
			return $text;
		}
	}
}
