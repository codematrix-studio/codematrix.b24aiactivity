<?php

declare(strict_types=1);

namespace WD\AI\Access;

use Bitrix\Highloadblock\HighloadBlockRightsTable as BxRights;
use Bitrix\Main\Loader as BxLoader;

use WD\AI\Bitrix\User;

/**
 * Access checks for highload block elements.
 */
final class HighloadBlock
{
	private function __construct()
	{
	}

	/**
	 * Check the user can read elements of the block.
	 */
	public static function canRead(int $blockId): bool
	{
		return self::can($blockId, 'hl_element_read');
	}

	/**
	 * Check the user can change elements of the block.
	 */
	public static function canWrite(int $blockId): bool
	{
		return self::can($blockId, 'hl_element_write');
	}

	/**
	 * Check the user can delete elements of the block.
	 */
	public static function canDelete(int $blockId): bool
	{
		return self::can($blockId, 'hl_element_delete');
	}

	/**
	 * Check a highload block operation for the current user.
	 */
	private static function can(int $blockId, string $operation): bool
	{
		if ($blockId <= 0 || !BxLoader::includeModule('highloadblock')) {
			return false;
		}

		if (User::isAdmin()) {
			return true;
		}

		$operations = BxRights::getOperationsName($blockId);

		return in_array($operation, $operations, true);
	}
}
