<?php

declare(strict_types=1);

namespace WD\AI\Support;

class CaseConverter
{
	/**
	 * Uppercase first letter
	 * @return string
	 */
	public static function ucfirst(string $text): string
	{
		if ($text === '') {
			return '';
		}

		return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
	}
}
