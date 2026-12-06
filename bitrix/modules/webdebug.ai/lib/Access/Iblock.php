<?php

declare(strict_types=1);

namespace WD\AI\Access;

use CIBlockElementRights;
use CIBlockRights;
use CIBlockSectionRights;

/**
 * IBlock access checks based on the native Bitrix rights.
 *
 * Bitrix has no separate iblock read operation: the read task consists of the
 * element and section read operations. Visibility is therefore resolved by the
 * same operation set that CIBlock::GetList uses. Extended rights of elements
 * and sections are resolved by the Bitrix rights objects, so per-object
 * permissions are honoured automatically.
 */
final class Iblock
{
	/**
	 * Operations that make an iblock visible, same as in CIBlock::GetList.
	 */
	private const READ_OPERATIONS = [
		'element_read',
		'section_read',
		'section_element_bind',
		'section_section_bind',
	];

	private function __construct()
	{
	}

	/**
	 * Check the user can read the iblock itself.
	 * @return bool
	 */
	public static function canReadIblock(int $iblockId): bool
	{
		if ($iblockId <= 0) {
			return false;
		}

		foreach (self::READ_OPERATIONS as $operation) {
			if (CIBlockRights::UserHasRightTo($iblockId, $iblockId, $operation)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check the user can edit the iblock settings.
	 * @return bool
	 */
	public static function canEditIblock(int $iblockId): bool
	{
		return $iblockId > 0
			&& CIBlockRights::UserHasRightTo($iblockId, $iblockId, 'iblock_edit');
	}

	/**
	 * Check the user can create an iblock.
	 * @return bool
	 */
	public static function canAddIblock(): bool
	{
		return CIBlockRights::UserHasRightTo(0, 0, 'iblock_edit');
	}

	/**
	 * Check the user can read the element, including extended rights.
	 * @return bool
	 */
	public static function canReadElement(int $iblockId, int $elementId): bool
	{
		return CIBlockElementRights::UserHasRightTo($iblockId, $elementId, 'element_read');
	}

	/**
	 * Check the user can edit the element, including extended rights.
	 * @return bool
	 */
	public static function canWriteElement(int $iblockId, int $elementId): bool
	{
		return CIBlockElementRights::UserHasRightTo($iblockId, $elementId, 'element_edit');
	}

	/**
	 * Check the user can add an element to the iblock or to its section.
	 * @return bool
	 */
	public static function canAddElement(int $iblockId, int $sectionId = 0): bool
	{
		if ($iblockId <= 0) {
			return false;
		}

		return CIBlockSectionRights::UserHasRightTo($iblockId, $sectionId, 'section_element_bind');
	}

	/**
	 * Check the user can add a section to the iblock or to its parent section.
	 * @return bool
	 */
	public static function canAddSection(int $iblockId, int $parentId = 0): bool
	{
		if ($iblockId <= 0) {
			return false;
		}

		return CIBlockSectionRights::UserHasRightTo($iblockId, $parentId, 'section_section_bind');
	}

	/**
	 * Check the user can delete the element, including extended rights.
	 * @return bool
	 */
	public static function canDeleteElement(int $iblockId, int $elementId): bool
	{
		return $iblockId > 0
			&& CIBlockElementRights::UserHasRightTo($iblockId, $elementId, 'element_delete');
	}

	/**
	 * Check the user can read the section, including extended rights.
	 * @return bool
	 */
	public static function canReadSection(int $iblockId, int $sectionId): bool
	{
		return CIBlockSectionRights::UserHasRightTo($iblockId, $sectionId, 'section_read');
	}

	/**
	 * Check the user can edit the section, including extended rights.
	 * @return bool
	 */
	public static function canWriteSection(int $iblockId, int $sectionId): bool
	{
		return CIBlockSectionRights::UserHasRightTo($iblockId, $sectionId, 'section_edit');
	}

	/**
	 * Check the user can delete the section, including extended rights.
	 * @return bool
	 */
	public static function canDeleteSection(int $iblockId, int $sectionId): bool
	{
		return $iblockId > 0
			&& CIBlockSectionRights::UserHasRightTo($iblockId, $sectionId, 'section_delete');
	}
}
