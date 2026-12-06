<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlock;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Bitrix\IBlock;

#[ReadCommand(id: 'iblock:iblock.list')]
final class IblockList extends AbstractCommand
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
				'type' => [
					'description' => $this->loc('PARAM_TYPE'),
					'type' => 'string',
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
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'properties' => [
							'active' => ['type' => 'boolean'],
							'code' => ['type' => 'string'],
							'id' => ['type' => 'integer'],
							'name' => ['type' => 'string'],
							'type' => ['type' => 'string'],
						],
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
			$this->loc('HINT_START'),
			$this->loc('HINT_TYPES'),
			$this->loc('HINT_ACTIVE'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['type' => 'catalog', 'active' => true, 'limit' => 20];
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$limit = (int)($params['limit'] ?? 50);
		$limit = max(1, min($limit, 500));

		$filter = ['CHECK_PERMISSIONS' => 'Y'];

		if (is_string($params['type'] ?? null) && $params['type'] !== '') {
			$filter['TYPE'] = $params['type'];
		}

		if (($params['active'] ?? null) === true) {
			$filter['ACTIVE'] = 'Y';
		}

		$result = CIBlock::GetList(['SORT' => 'ASC', 'NAME' => 'ASC'], $filter, false);
		$result->NavStart($limit);

		$items = [];

		while ($row = $result->Fetch()) {
			$items[] = [
				'active' => (string)($row['ACTIVE'] ?? 'N') === 'Y',
				'code' => (string)($row['CODE'] ?? ''),
				'id' => (int)($row['ID'] ?? 0),
				'name' => (string)($row['NAME'] ?? ''),
				'type' => (string)($row['IBLOCK_TYPE_ID'] ?? ''),
			];
		}

		return [
			'items' => $items,
			'returned' => count($items),
		];
	}
}
