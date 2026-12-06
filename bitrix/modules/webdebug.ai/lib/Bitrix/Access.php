<?php

declare(strict_types=1);

namespace WD\AI\Bitrix;

use CMain as BxApp;
use Bitrix\Main\Localization\Loc as BxLoc;

class Access
{
	# Bitrix access levels ordered ascending: DENY < READ < WRITE

	/** Access denied */
	public const DENY = 'D';

	/** Read-only access */
	public const READ = 'R';

	/** Full write access */
	public const WRITE = 'W';

	/**
	 * Get current user access level for the module
	 *
	 * Returns one of DENY, READ or WRITE. Unknown or missing values are normalized to DENY.
	 *
	 * @param string $moduleId
	 * @param ?BxApp $application
	 * @return string
	 */
	public static function getRight(
		string $moduleId = WD_AI,
		?BxApp $application = null
	): string {
		$application = self::resolveApplication($application);

		if ($application === null) {
			return self::DENY;
		}

		$right = (string)$application->getGroupRight($moduleId);

		return in_array($right, [self::DENY, self::READ, self::WRITE], true) ? $right : self::DENY;
	}

	/**
	 * Check access is denied
	 *
	 * @param string $moduleId
	 * @param ?BxApp $application
	 * @return bool
	 */
	public static function isDenied(
		string $moduleId = WD_AI,
		?BxApp $application = null
	): bool {
		return self::getRight($moduleId, $application) <= self::DENY;
	}

	/**
	 * Check current user has read access
	 *
	 * @param string $moduleId
	 * @param ?BxApp $application
	 * @return bool
	 */
	public static function canRead(
		string $moduleId = WD_AI,
		?BxApp $application = null
	): bool {
		return self::getRight($moduleId, $application) >= self::READ;
	}

	/**
	 * Check current user has write access
	 *
	 * @param string $moduleId
	 * @param ?BxApp $application
	 * @return bool
	 */
	public static function canWrite(
		string $moduleId = WD_AI,
		?BxApp $application = null
	): bool {
		return self::getRight($moduleId, $application) >= self::WRITE;
	}

	/**
	 * Check current user access level is equal or higher than the required one
	 *
	 * @param string $level one of DENY, READ or WRITE
	 * @param string $moduleId
	 * @param ?BxApp $application
	 * @return bool
	 */
	public static function check(
		string $level,
		string $moduleId = WD_AI,
		?BxApp $application = null
	): bool {
		return self::getRight($moduleId, $application) >= $level;
	}

	/**
	 * Show the Bitrix access denied form.
	 *
	 * @param ?BxApp $application
	 * @return void
	 */
	public static function authForm(?BxApp $application = null): void
	{
		$application = self::resolveApplication($application);

		if ($application === null) {
			return;
		}

		$application->AuthForm(BxLoc::getMessage('ACCESS_DENIED') ?? 'Access denied');
	}

	/**
	 * Resolve Application object from argument or global
	 *
	 * @param ?BxApp $application
	 * @return ?BxApp
	 */
	private static function resolveApplication(?BxApp $application): ?BxApp
	{
		if ($application instanceof BxApp) {
			return $application;
		}

		/** @var ?BxApp $APPLICATION */
		global $APPLICATION;

		return $APPLICATION instanceof BxApp ? $APPLICATION : null;
	}
}
