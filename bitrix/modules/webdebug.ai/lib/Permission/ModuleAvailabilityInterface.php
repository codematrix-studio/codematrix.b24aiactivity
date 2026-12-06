<?php

declare(strict_types=1);

namespace WD\AI\Permission;

/**
 * Checks whether a Bitrix module is available.
 */
interface ModuleAvailabilityInterface
{
	/**
	 * Check the module can be used.
	 * @return bool
	 */
	public function isAvailable(string $moduleId): bool;
}
