<?php

declare(strict_types=1);

namespace WD\AI\Security;

/**
 * Checks whether the current user may execute mutating commands.
 */
interface WriteAccessInterface
{
	/**
	 * Check the command caller has module write access.
	 *
	 * @return bool
	 */
	public function canWrite(): bool;
}
