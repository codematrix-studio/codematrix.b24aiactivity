<?php

declare(strict_types=1);

namespace WD\AI\Command\Highloadblock;

use Bitrix\Highloadblock\HighloadBlockLangTable as BxLang;
use Bitrix\Highloadblock\HighloadBlockTable as BxBlock;
use Bitrix\Main\Loader as BxLoader;
use Bitrix\Main\ORM\Data\DataManager as BxDataManager;
use Throwable;

use WD\AI\Command\CommandException;
use WD\AI\Localization\Loc;

/**
 * Shared highload block read helpers.
 */
final class HighloadData
{
	private function __construct()
	{
	}

	/**
	 * Get a highload block with its title.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function getBlock(int $blockId): ?array
	{
		if (!self::includeModule()) {
			return null;
		}

		$row = BxBlock::getRowById($blockId, [
			'select' => ['ID', 'NAME', 'TABLE_NAME', 'FIELDS_COUNT'],
		]);

		if (!is_array($row)) {
			return null;
		}

		return self::normalizeBlock($row);
	}

	/**
	 * Get all highload blocks with their titles.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function getBlocks(): array
	{
		if (!self::includeModule()) {
			return [];
		}

		$titles = self::getTitles();
		$items = [];
		$result = BxBlock::getList([
			'order' => ['ID' => 'ASC'],
			'select' => ['ID', 'NAME', 'TABLE_NAME', 'FIELDS_COUNT'],
		]);

		while ($row = $result->fetch()) {
			$blockId = (int)($row['ID'] ?? 0);
			$items[] = [
				'FIELDS_COUNT' => (int)($row['FIELDS_COUNT'] ?? 0),
				'ID' => $blockId,
				'NAME' => (string)($row['NAME'] ?? ''),
				'TABLE_NAME' => (string)($row['TABLE_NAME'] ?? ''),
				'TITLE' => $titles[$blockId] ?? '',
			];
		}

		return $items;
	}

	/**
	 * Get the data class of a highload block.
	 *
	 * @throws CommandException
	 * @return class-string
	 */
	public static function getDataClass(int $blockId): string
	{
		if (!self::includeModule()) {
			throw new CommandException(self::loc('ERROR_MODULE'));
		}

		try {
			$dataClass = BxBlock::compileEntity($blockId)->getDataClass();

			if (!is_string($dataClass) || !is_subclass_of($dataClass, BxDataManager::class)) {
				throw new CommandException(self::loc('ERROR_DATA_CLASS'));
			}

			return $dataClass;
		} catch (Throwable $error) {
			throw new CommandException(
				trim($error->getMessage()) !== ''
					? $error->getMessage()
					: self::loc('ERROR_NOT_FOUND', ['#ID#' => $blockId])
			);
		}
	}

	/**
	 * @return bool
	 */
	public static function includeModule(): bool
	{
		return BxLoader::includeModule('highloadblock');
	}

	/**
	 * Get a lang message of the helper class.
	 *
	 * @param array<string, scalar|null>|null $replace
	 * @return string
	 */
	private static function loc(string $key, ?array $replace = null): string
	{
		return (string)Loc::getMessage($key, $replace, class: static::class);
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private static function normalizeBlock(array $row): array
	{
		$blockId = (int)($row['ID'] ?? 0);

		return [
			'FIELDS_COUNT' => (int)($row['FIELDS_COUNT'] ?? 0),
			'ID' => $blockId,
			'NAME' => (string)($row['NAME'] ?? ''),
			'TABLE_NAME' => (string)($row['TABLE_NAME'] ?? ''),
			'TITLE' => self::getTitles()[$blockId] ?? '',
		];
	}

	/**
	 * @return array<int, string>
	 */
	private static function getTitles(): array
	{
		$titles = [];
		$result = BxLang::getList([
			'filter' => ['=LID' => LANGUAGE_ID],
			'select' => ['ID', 'NAME'],
		]);

		while ($row = $result->fetch()) {
			$titles[(int)($row['ID'] ?? 0)] = (string)($row['NAME'] ?? '');
		}

		return $titles;
	}
}
