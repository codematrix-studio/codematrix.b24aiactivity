<?php

declare(strict_types=1);

namespace WD\AI;

use WD\AI\Api\Kernel;

/**
 * Module runtime event handler.
 */
class EventHandler
{
	/**
	 * Handle main:OnPageStart.
	 * @return void
	 */
	public static function onPageStart(): void
	{
		Kernel::handleRequest();
	}
}
