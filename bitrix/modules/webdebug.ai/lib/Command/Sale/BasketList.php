<?php

declare(strict_types=1);

namespace WD\AI\Command\Sale;

use Bitrix\Main\Loader as BxLoader;
use Bitrix\Sale\Basket as BxBasket;
use Bitrix\Sale\Internals\BasketTable as BxBasketTable;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'sale:basket.list')]
final class BasketList extends AbstractCommand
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
				'order_id' => [
					'description' => $this->loc('PARAM_ORDER_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'user_id' => [
					'description' => $this->loc('PARAM_USER_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'limit' => [
					'default' => 100,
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
			$this->loc('HINT_ORDER'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['order_id' => 13];
	}

	protected function doExecute(array $params): array
	{
		if (!BxLoader::includeModule('sale')) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canRead('sale')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$orderId = (int)($params['order_id'] ?? 0);
		$userId = (int)($params['user_id'] ?? 0);

		if ($orderId <= 0 && $userId <= 0) {
			throw new CommandException($this->loc('ERROR_TARGET'));
		}

		$filter = [];

		if ($orderId > 0) {
			$filter['=ORDER_ID'] = $orderId;
		}

		if ($userId > 0) {
			$filter['=USER_ID'] = $userId;
		}

		$limit = max(1, min((int)($params['limit'] ?? 100), 500));
		$items = BxBasket::getList([
			'filter' => $filter,
			'limit' => $limit,
			'order' => ['ID' => 'ASC'],
			'select' => ['*'],
		])->fetchAll();

		$entity = BxBasketTable::getEntity();
		$items = array_map(
			static fn(array $row): array => SaleData::normalize($row, $entity),
			$items
		);

		return ['items' => $items];
	}
}
