<?php

declare(strict_types=1);

namespace WD\AI\Command\Catalog;

use Bitrix\Main\Loader as BxLoader;

use CCatalogStoreProduct;
use CDBResult;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Command\RowSchema;

#[MutatingCommand(id: 'catalog:store.quantity.update')]
final class StoreQuantityUpdate extends AbstractCommand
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
				'product_id' => [
					'description' => $this->loc('PARAM_PRODUCT_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'store_id' => [
					'description' => $this->loc('PARAM_STORE_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'amount' => [
					'description' => $this->loc('PARAM_AMOUNT'),
					'minimum' => 0,
					'type' => 'number',
				],
				'stores' => [
					'description' => $this->loc('PARAM_STORES'),
					'items' => [
						'additionalProperties' => false,
						'properties' => [
							'amount' => [
								'description' => $this->loc('PARAM_AMOUNT'),
								'minimum' => 0,
								'type' => 'number',
							],
							'store_id' => [
								'description' => $this->loc('PARAM_STORE_ID'),
								'minimum' => 1,
								'type' => 'integer',
							],
						],
						'required' => ['store_id', 'amount'],
						'type' => 'object',
					],
					'type' => 'array',
				],
			],
			'required' => ['product_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'store' => [
					'properties' => RowSchema::schema(CatalogData::STORE_FIELDS),
					'type' => ['object', 'null'],
				],
				'stores' => [
					'additionalProperties' => [
						'properties' => RowSchema::schema(CatalogData::STORE_FIELDS),
						'type' => ['object', 'null'],
					],
					'type' => 'object',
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
			$this->loc('HINT_STORES'),
			$this->loc('HINT_ONE_STORE'),
			$this->loc('HINT_CREATE'),
			$this->loc('HINT_BATCH'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['product_id' => 4, 'store_id' => 1, 'amount' => 10];
	}

	protected function doExecute(array $params): array
	{
		if (!BxLoader::includeModule('catalog')) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$productId = (int)($params['product_id'] ?? 0);
		$iblockId = CatalogData::getProductIblockId($productId);

		if ($iblockId === null || !IblockAccess::canWriteElement($iblockId, $productId)) {
			throw new CommandException($this->loc('ERROR_PRODUCT', ['#ID#' => $productId]));
		}

		if (!ModuleAccess::canUpdate('catalog')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS'));
		}

		$result = [];

		foreach ($this->items($params) as $item) {
			$storeId = (int)$item['store_id'];
			$amount = (float)$item['amount'];
			$row = $this->findStore($productId, $storeId);

			if (is_array($row)) {
				$updated = CCatalogStoreProduct::Update((int)$row['ID'], [
					'AMOUNT' => $amount,
				]);
			} else {
				$updated = CCatalogStoreProduct::Add([
					'AMOUNT' => $amount,
					'PRODUCT_ID' => $productId,
					'STORE_ID' => $storeId,
				]);
			}

			if (!$updated) {
				throw new CommandException($this->loc('ERROR_UPDATE'));
			}

			$result[$storeId] = CatalogData::getStore($productId, $storeId);
		}

		return is_array($params['stores'] ?? null) && $params['stores'] !== []
			? ['stores' => $result]
			: ['store' => $result[(int)($params['store_id'] ?? 0)] ?? null];
	}

	/**
	 * @param array<string, mixed> $params
	 * @return list<array<string, mixed>>
	 */
	private function items(array $params): array
	{
		$stores = $params['stores'] ?? null;

		if (is_array($stores) && $stores !== []) {
			$items = [];

			foreach ($stores as $item) {
				if (!is_array($item) || (int)($item['store_id'] ?? 0) <= 0) {
					throw new CommandException($this->loc('ERROR_STORE_ID'));
				}

				$items[] = $item;
			}

			return $items;
		}

		if ((int)($params['store_id'] ?? 0) <= 0) {
			throw new CommandException($this->loc('ERROR_STORE_ID'));
		}

		return [[
			'amount' => $params['amount'] ?? 0,
			'store_id' => $params['store_id'],
		]];
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function findStore(int $productId, int $storeId): ?array
	{
		$result = CCatalogStoreProduct::GetList(
			[],
			[
				'PRODUCT_ID' => $productId,
				'STORE_ID' => $storeId,
			],
			false,
			['nTopCount' => 1],
			['ID']
		);

		if (!($result instanceof CDBResult)) {
			return null;
		}

		$row = $result->Fetch();

		return is_array($row) ? $row : null;
	}
}
