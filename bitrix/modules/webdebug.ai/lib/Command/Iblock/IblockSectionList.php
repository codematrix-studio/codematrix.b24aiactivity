<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CDBResult;
use CIBlockSection;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\IBlock;

#[ReadCommand(id: 'iblock:section.list')]
final class IblockSectionList extends AbstractCommand
{
	public function getTitle(): string
	{
		return $this->loc('TITLE');
	}

	public function getDescription(): string
	{
		return $this->loc('DESCRIPTION');
	}

	public function getParameters(): array
	{
		return [
			'additionalProperties' => false,
			'properties' => [
				'iblock_id' => [
					'description' => $this->loc('PARAM_IBLOCK_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'parent_id' => [
					'description' => $this->loc('PARAM_PARENT_ID'),
					'minimum' => 0,
					'type' => 'integer',
				],
				'active' => [
					'description' => $this->loc('PARAM_ACTIVE'),
					'type' => 'boolean',
				],
				'limit' => [
					'default' => 50,
					'description' => $this->loc('PARAM_LIMIT'),
					'maximum' => 500,
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['iblock_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'properties' => RowSchema::schema(IblockData::SECTION_FIELDS),
						'type' => 'object',
					],
					'type' => 'array',
				],
				'returned' => ['type' => 'integer'],
			],
			'type' => 'object',
		];
	}

	/**
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [
			$this->loc('HINT_ROOT'),
			$this->loc('HINT_CHILD'),
			$this->loc('HINT_LIMIT'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['iblock_id' => 2, 'parent_id' => 0, 'active' => true, 'limit' => 20];
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$iblockId = (int)($params['iblock_id'] ?? 0);

		if ($iblockId <= 0 || !IblockAccess::canReadIblock($iblockId)) {
			throw new CommandException($this->loc('ERROR_IBLOCK_NOT_FOUND', ['#ID#' => $iblockId]));
		}

		$limit = max(1, min((int)($params['limit'] ?? 50), 500));
		$filter = [
			'CHECK_PERMISSIONS' => 'Y',
			'IBLOCK_ID' => $iblockId,
		];

		if (array_key_exists('parent_id', $params)) {
			$parentId = (int)$params['parent_id'];
			$filter['SECTION_ID'] = $parentId > 0 ? $parentId : false;
		}

		if (is_bool($params['active'] ?? null)) {
			$filter['ACTIVE'] = $params['active'] ? 'Y' : 'N';
		}

		$result = CIBlockSection::GetList(
			['SORT' => 'ASC', 'NAME' => 'ASC'],
			$filter,
			false,
			array_keys(IblockData::SECTION_FIELDS),
			false
		);

		$result->NavStart($limit);
		$items = [];

		while ($row = $result->Fetch()) {
			$items[] = RowSchema::normalize($row, IblockData::SECTION_FIELDS);
		}

		return [
			'items' => $items,
			'returned' => count($items),
		];
	}
}
