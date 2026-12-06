<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlockElement;
use CIBlockResult;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\IBlock;

#[ReadCommand(id: 'iblock:element.search')]
final class IblockElementSearch extends AbstractCommand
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
				'query' => [
					'description' => $this->loc('PARAM_QUERY'),
					'minLength' => 1,
					'type' => 'string',
				],
				'iblock_id' => [
					'description' => $this->loc('PARAM_IBLOCK_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'limit' => [
					'default' => 50,
					'description' => $this->loc('PARAM_LIMIT'),
					'maximum' => 500,
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['query'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'properties' => RowSchema::schema(IblockData::ELEMENT_FIELDS),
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
			$this->loc('HINT_SEARCH'),
			$this->loc('HINT_SCOPE'),
			$this->loc('HINT_FIND_ID'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['query' => $this->loc('TEXT_EXAMPLE_QUERY'), 'iblock_id' => 2, 'limit' => 20];
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$query = trim((string)($params['query'] ?? ''));
		$iblockId = (int)($params['iblock_id'] ?? 0);

		if ($query === '') {
			throw new CommandException($this->loc('ERROR_QUERY'));
		}

		if ($iblockId > 0 && !IblockAccess::canReadIblock($iblockId)) {
			throw new CommandException($this->loc('ERROR_IBLOCK_NOT_FOUND', ['#ID#' => $iblockId]));
		}

		$limit = max(1, min((int)($params['limit'] ?? 50), 500));
		$base = [
			'CHECK_PERMISSIONS' => 'Y',
		];

		if ($iblockId > 0) {
			$base['IBLOCK_ID'] = $iblockId;
		}

		$items = [];

		foreach ([['%NAME', $query], ['%CODE', $query], ['XML_ID', $query]] as [$field, $value]) {
			foreach ($this->fetch($base + [$field => $value], $limit) as $item) {
				$id = (int)($item['ID'] ?? 0);
				$items[$id] = $item;
			}
		}

		ksort($items);
		$items = array_slice(array_values($items), 0, $limit);

		return [
			'items' => $items,
			'returned' => count($items),
		];
	}

	/**
	 * @param array<string, mixed> $filter
	 * @return list<array<string, mixed>>
	 */
	private function fetch(array $filter, int $limit): array
	{
		$result = CIBlockElement::GetList(
			['SORT' => 'ASC', 'ID' => 'ASC'],
			$filter,
			false,
			['nTopCount' => $limit],
			array_keys(IblockData::ELEMENT_FIELDS)
		);

		if (!($result instanceof CIBlockResult)) {
			return [];
		}

		$items = [];

		while ($row = $result->Fetch()) {
			$items[] = RowSchema::normalize($row, IblockData::ELEMENT_FIELDS);
		}

		return $items;
	}
}
