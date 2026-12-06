<?php

declare(strict_types=1);

namespace WD\AI\Permission;

use Bitrix\Main\Loader as BxLoader;

/**
 * Bitrix module availability check.
 */
final class ModuleAvailability implements ModuleAvailabilityInterface
{
	/**
	 * Check the module can be used.
	 * @return bool
	 */
	public function isAvailable(string $moduleId): bool
	{
		if ($moduleId === '') {
			return true;
		}

		if (!class_exists(BxLoader::class)) {
			return true;
		}

		return BxLoader::includeModule($moduleId);
	}
}
