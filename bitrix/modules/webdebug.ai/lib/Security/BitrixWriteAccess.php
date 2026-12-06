<?php

declare(strict_types=1);

namespace WD\AI\Security;

use WD\AI\Bitrix\Access;

/**
 * Module write access based on the current Bitrix user rights.
 */
final class BitrixWriteAccess implements WriteAccessInterface
{
	/**
	 * Check the current user has write access to the module.
	 *
	 * @return bool
	 */
	public function canWrite(): bool
	{
		return Access::canWrite(WD_AI);
	}
}
