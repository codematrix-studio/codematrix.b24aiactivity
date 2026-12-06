<?php

declare(strict_types=1);

namespace WD\AI\Bitrix;

use CModule as BxModule;
use Bitrix\Main\Loader as BxLoader;
use Bitrix\Main\ModuleManager as BxModuleManager;

use WD\AI\Support\File;

class Module
{
	/**
	 * Get current module version
	 * @return ?string
	 */
	public static function getModuleVersion(string $moduleId): ?string
	{
		if (!self::isValid($moduleId)) {
			return null;
		}

		$version = self::readInstallVersion($moduleId);

		if ($version !== null) {
			return $version;
		}

		// The main module has no install/version.php: its version is defined
		// by SM_VERSION in bitrix/modules/main/classes/general/version.php.
		if ($moduleId === 'main' && defined('SM_VERSION')) {
			return (string)SM_VERSION;
		}

		return null;
	}

	/**
	 * Get module directory path relative to the site root.
	 *
	 * @return string|null
	 */
	public static function getModulePath(string $moduleId): ?string
	{
		if (!self::isValid($moduleId)) {
			return null;
		}

		$root = File::documentRoot();

		foreach (['/local/modules/', '/bitrix/modules/'] as $prefix) {
			if (is_dir($root . $prefix . $moduleId)) {
				return $prefix . $moduleId;
			}
		}

		return null;
	}

	/**
	 * Read VERSION from the module install/version.php.
	 *
	 * @return string|null
	 */
	private static function readInstallVersion(string $moduleId): ?string
	{
		$modulePath = self::getModulePath($moduleId);

		if ($modulePath === null) {
			return null;
		}

		$file = realpath(File::documentRoot() . $modulePath . '/install/version.php');

		if ($file === false) {
			return null;
		}

		/** @var mixed $arModuleVersion */
		$arModuleVersion = null;
		include $file;

		if (!is_array($arModuleVersion) || !isset($arModuleVersion['VERSION'])) {
			return null;
		}

		return (string)$arModuleVersion['VERSION'];
	}

	/**
	 * Get current module version
	 * @return ?string
	 */
	public static function getModuleName(string $moduleId): ?string
	{
		$module = BxModule::CreateModuleObject($moduleId);

		if (!($module instanceof BxModule)) {
			return null;
		}

		return (string)$module->MODULE_NAME;
	}

	/**
	 * Check module code is correct
	 * @return bool
	 */
	public static function isValid(string $moduleId): bool
	{
		return preg_match('#^[a-z0-9_]+(\.[a-z0-9_]+)*$#i', $moduleId) === 1
			&& BxModuleManager::isValidModule($moduleId);
	}

	/**
	 * Check module is installed
	 * @return bool
	 */
	public static function isInstalled(string $moduleId): bool
	{
		return BxModuleManager::isModuleInstalled($moduleId);
	}

	/**
	 * Include current module
	 * @return bool
	 */
	public static function load(string $moduleId)
	{
		return BxLoader::includeModule($moduleId);
	}
}
