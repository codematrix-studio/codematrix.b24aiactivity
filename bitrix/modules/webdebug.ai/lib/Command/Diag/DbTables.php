<?php

declare(strict_types=1);

namespace WD\AI\Command\Diag;

use WD\AI\Bitrix\Database as DatabaseHelper;
use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'diag:db.tables')]
final class DbTables extends AbstractCommand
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
				'limit' => [
					'default' => 50,
					'description' => $this->loc('PARAM_LIMIT'),
					'maximum' => 500,
					'minimum' => 1,
					'type' => 'integer',
				],
				'order' => [
					'description' => $this->loc('PARAM_ORDER'),
					'enum' => ['asc', 'desc'],
					'type' => 'string',
				],
				'search' => [
					'description' => $this->loc('PARAM_SEARCH'),
					'type' => 'string',
				],
				'sort' => [
					'default' => 'size',
					'description' => $this->loc('PARAM_SORT'),
					'enum' => ['name', 'size'],
					'type' => 'string',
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
						'additionalProperties' => true,
						'type' => 'object',
					],
					'type' => 'array',
				],
				'total' => ['type' => 'integer'],
				'truncated' => ['type' => 'boolean'],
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
			$this->loc('HINT_SORT'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'limit' => 20,
			'order' => 'desc',
			'search' => 'b_iblock',
			'sort' => 'size',
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$limit = max(1, min((int)($params['limit'] ?? 50), 500));
		$search = strtolower(trim((string)($params['search'] ?? '')));
		$sort = (string)($params['sort'] ?? 'size') === 'name' ? 'name' : 'size';
		$order = (string)($params['order'] ?? ($sort === 'name' ? 'asc' : 'desc')) === 'asc'
			? 'asc'
			: 'desc';

		try {
			$tables = DatabaseHelper::getTablesSize();
		} catch (\Throwable) {
			$tables = [];
		}

		$items = [];

		foreach ($tables as $name => $metrics) {
			$name = (string)$name;

			if ($search !== '' && !str_contains(strtolower($name), $search)) {
				continue;
			}

			$items[] = [
				'TABLE' => $name,
				...$metrics,
			];
		}

		usort(
			$items,
			static function (array $left, array $right) use ($order, $sort): int {
				if ($sort === 'name') {
					$result = strcmp((string)$left['TABLE'], (string)$right['TABLE']);
				} else {
					$result = (int)$left['SIZE'] <=> (int)$right['SIZE'];
				}

				if ($result === 0) {
					$result = strcmp((string)$left['TABLE'], (string)$right['TABLE']);
				}

				return $order === 'asc' ? $result : -$result;
			}
		);

		$total = count($items);

		return [
			'items' => array_slice($items, 0, $limit),
			'total' => $total,
			'truncated' => $total > $limit,
		];
	}
}
