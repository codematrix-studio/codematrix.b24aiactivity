<?php

declare(strict_types=1);

namespace WD\AI\Bitrix;

class Page
{
	/**
	 * Stop output buffering
	 * @return bool
	 */
	public static function obEnd(): bool
	{
		while (ob_end_clean()) {
			/* nothing */
		}

		return ob_get_level() === 0;
	}
}
