<?php

declare(strict_types=1);

namespace WD\AI\Access;

use CMain as BxApp;

/**
 * Access checks based on the native Bitrix module rights.
 */
final class Module
{
	private function __construct()
	{
	}

	/**
	 * Check the user can read module options.
	 */
	public static function canRead(string $moduleId, string $siteId = ''): bool
	{
		return self::getRight($moduleId, $siteId) >= 'R';
	}

	/**
	 * Check the user can change module options.
	 */
	public static function canUpdate(string $moduleId, string $siteId = ''): bool
	{
		return self::getRight($moduleId, $siteId) >= 'W';
	}

	/**
	 * Get the effective module right of the current user.
	 */
	private static function getRight(string $moduleId, string $siteId): string
	{
		return (string)BxApp::GetUserRight(
			$moduleId,
			false,
			'Y',
			'Y',
			$siteId === '' ? false : [$siteId]
		);
	}
}
