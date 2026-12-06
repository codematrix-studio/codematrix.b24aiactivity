<?php

declare(strict_types=1);

namespace WD\AI\Provider;

/**
 * Validation helpers for provider API keys.
 */
final class Secrets
{
	/**
	 * Check the key is suitable for an HTTP header.
	 *
	 * @return bool
	 */
	public static function isValidKey(string $key): bool
	{
		return $key !== '' && preg_match('#[\x00-\x20\x7F]#', $key) !== 1;
	}
}
