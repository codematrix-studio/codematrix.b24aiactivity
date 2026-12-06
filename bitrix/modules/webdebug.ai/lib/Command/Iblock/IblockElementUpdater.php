<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlockElement;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\CommandException;
use WD\AI\Bitrix\IBlock;
use WD\AI\Localization\Loc;

/**
 * Shared element update flow for field-specific commands.
 */
final class IblockElementUpdater
{
	private function __construct()
	{
	}

	/**
	 * Update an element and return its normalized fields.
	 *
	 * @param array<string, mixed> $fields
	 * @throws CommandException
	 * @return array<string, mixed>
	 */
	public static function update(int $elementId, array $fields): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException(self::loc('ERROR_MODULE'));
		}

		$iblockId = IblockData::getElementIblockId($elementId);

		if ($iblockId === null || !IblockAccess::canWriteElement($iblockId, $elementId)) {
			throw new CommandException(self::loc('ERROR_ELEMENT_NOT_FOUND', ['#ID#' => $elementId]));
		}

		$element = new CIBlockElement();

		if (!$element->Update($elementId, $fields)) {
			throw new CommandException(
				trim((string)$element->LAST_ERROR) !== ''
					? (string)$element->LAST_ERROR
					: self::loc('ERROR_UPDATE')
			);
		}

		$updated = IblockData::getElement($elementId);

		if ($updated === null) {
			throw new CommandException(self::loc('ERROR_LOST'));
		}

		return $updated;
	}

	/**
	 * @param array<string, scalar|null>|null $replace
	 */
	private static function loc(string $key, ?array $replace = null): string
	{
		return (string)Loc::getMessage($key, $replace, class: self::class);
	}
}
