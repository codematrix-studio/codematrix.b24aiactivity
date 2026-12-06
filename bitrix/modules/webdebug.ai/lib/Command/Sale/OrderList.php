<?php

declare(strict_types=1);

namespace WD\AI\Command\Sale;

use Bitrix\Main\Loader as BxLoader;
use Bitrix\Sale\Internals\OrderTable as BxOrderTable;
use Bitrix\Sale\Order as BxOrder;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'sale:order.list')]
final class OrderList extends AbstractCommand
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
				'status_id' => [
					'description' => $this->loc('PARAM_STATUS_ID'),
					'type' => 'string',
				],
				'user_id' => [
					'description' => $this->loc('PARAM_USER_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'site_id' => [
					'description' => $this->loc('PARAM_SITE_ID'),
					'type' => 'string',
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
						'additionalProperties' => true,
						'type' => 'object',
					],
					'type' => 'array',
				],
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
			$this->loc('HINT_FILTER'),
			$this->loc('HINT_STATUS'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['status_id' => 'P', 'limit' => 20];
	}

	protected function doExecute(array $params): array
	{
		if (!BxLoader::includeModule('sale')) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canRead('sale')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$filter = [];
		$statusId = trim((string)($params['status_id'] ?? ''));

		if ($statusId !== '') {
			$filter['=STATUS_ID'] = $statusId;
		}

		$userId = (int)($params['user_id'] ?? 0);

		if ($userId > 0) {
			$filter['=USER_ID'] = $userId;
		}

		$siteId = trim((string)($params['site_id'] ?? ''));

		if ($siteId !== '') {
			$filter['=SITE_ID'] = $siteId;
		}

		$limit = max(1, min((int)($params['limit'] ?? 50), 500));
		$items = BxOrder::getList([
			'filter' => $filter,
			'limit' => $limit,
			'order' => ['ID' => 'DESC'],
			'select' => ['*'],
		])->fetchAll();

		$entity = BxOrderTable::getEntity();
		$items = array_map(
			static fn(array $row): array => SaleData::normalize($row, $entity),
			$items
		);

		return ['items' => $items];
	}
}
