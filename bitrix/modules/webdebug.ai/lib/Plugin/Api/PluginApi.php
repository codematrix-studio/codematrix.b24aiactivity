<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api;

/**
 * Public plugin API version.
 */
final class PluginApi
{
	public const VERSION = '1.0.0';

	/**
	 * Check a plugin API version is compatible with this module.
	 *
	 * @return bool
	 */
	public static function isCompatible(string $version): bool
	{
		$current = explode('.', self::VERSION);
		$requested = explode('.', trim($version));

		return $current[0] === $requested[0];
	}
}
