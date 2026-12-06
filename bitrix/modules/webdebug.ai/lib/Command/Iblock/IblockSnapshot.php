<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlock;

use WD\AI\Command\CommandException;
use WD\AI\Localization\Loc;

/**
 * Reads an iblock in the shape returned by the iblock commands.
 */
final class IblockSnapshot
{
	private function __construct()
	{
	}

	/**
	 * Read the iblock fields.
	 *
	 * @throws CommandException
	 * @return array<string, mixed>
	 */
	public static function read(int $iblockId): array
	{
		$result = CIBlock::GetList(
			[],
			[
				'CHECK_PERMISSIONS' => 'Y',
				'ID' => $iblockId,
			],
			false
		);
		$row = $result->Fetch();

		if (!is_array($row)) {
			throw new CommandException((string)Loc::getMessage('ERROR_NOT_FOUND', class: static::class));
		}

		return [
			'active' => (string)($row['ACTIVE'] ?? 'N') === 'Y',
			'code' => (string)($row['CODE'] ?? ''),
			'description' => (string)($row['DESCRIPTION'] ?? ''),
			'detail_page_url' => (string)($row['DETAIL_PAGE_URL'] ?? ''),
			'id' => (int)($row['ID'] ?? 0),
			'list_page_url' => (string)($row['LIST_PAGE_URL'] ?? ''),
			'name' => (string)($row['NAME'] ?? ''),
			'section_page_url' => (string)($row['SECTION_PAGE_URL'] ?? ''),
			'sites' => self::getSites($iblockId),
			'sort' => (int)($row['SORT'] ?? 0),
			'type' => (string)($row['IBLOCK_TYPE_ID'] ?? ''),
		];
	}

	/**
	 * Get the sites the iblock is bound to.
	 *
	 * @return list<string>
	 */
	private static function getSites(int $iblockId): array
	{
		$result = CIBlock::GetSite($iblockId);
		$sites = [];

		while ($row = $result->Fetch()) {
			$siteId = (string)($row['SITE_ID'] ?? $row['LID'] ?? '');

			if ($siteId !== '') {
				$sites[] = $siteId;
			}
		}

		return array_values(array_unique($sites));
	}
}
