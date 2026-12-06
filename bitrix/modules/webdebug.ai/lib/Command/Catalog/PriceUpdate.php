<?php

declare(strict_types=1);

namespace WD\AI\Command\Catalog;

use Bitrix\Main\Loader as BxLoader;

use CDBResult;
use CPrice;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\Catalog as CatalogHelper;

#[MutatingCommand(id: 'catalog:price.update')]
final class PriceUpdate extends AbstractCommand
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
				'price_type_id' => [
					'description' => $this->loc('PARAM_PRICE_TYPE_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'price' => [
					'description' => $this->loc('PARAM_PRICE'),
					'minimum' => 0,
					'type' => 'number',
				],
				'currency' => [
					'description' => $this->loc('PARAM_CURRENCY'),
					'type' => 'string',
				],
				'prices' => [
					'description' => $this->loc('PARAM_PRICES'),
					'items' => [
						'additionalProperties' => false,
						'properties' => [
							'currency' => [
								'description' => $this->loc('PARAM_CURRENCY'),
								'type' => 'string',
							],
							'price' => [
								'description' => $this->loc('PARAM_PRICE'),
								'minimum' => 0,
								'type' => 'number',
							],
							'price_type_id' => [
								'description' => $this->loc('PARAM_PRICE_TYPE_ID'),
								'minimum' => 1,
								'type' => 'integer',
							],
						],
						'required' => ['price_type_id', 'price'],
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
				'price' => [
					'properties' => RowSchema::schema(CatalogData::PRICE_FIELDS),
					'type' => ['object', 'null'],
				],
				'prices' => [
					'additionalProperties' => [
						'properties' => RowSchema::schema(CatalogData::PRICE_FIELDS),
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
			$this->loc('HINT_TYPES'),
			$this->loc('HINT_REQUIRED'),
			$this->loc('HINT_CREATE'),
			$this->loc('HINT_CURRENCY'),
			$this->loc('HINT_BATCH'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['product_id' => 4, 'price_type_id' => 1, 'price' => 1990, 'currency' => 'RUB'];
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
			$priceTypeId = (int)$item['price_type_id'];
			$price = (float)$item['price'];
			$currency = trim((string)($item['currency'] ?? ''));
			$existing = $this->findPrice($productId, $priceTypeId);

			if ($existing !== null) {
				if ($currency === '') {
					$currency = (string)($existing['CURRENCY'] ?? '');
				}

				$updated = CPrice::Update((int)$existing['ID'], [
					'CURRENCY' => $currency,
					'PRICE' => $price,
				]);

				if (!$updated) {
					throw new CommandException($this->loc('ERROR_UPDATE'));
				}
			} else {
				if ($currency === '') {
					$currency = (string)(CatalogHelper::getBaseCurrency() ?? '');
				}

				if ($currency === '') {
					throw new CommandException($this->loc('ERROR_CURRENCY'));
				}

				$added = CPrice::Add([
					'CATALOG_GROUP_ID' => $priceTypeId,
					'CURRENCY' => $currency,
					'PRICE' => $price,
					'PRODUCT_ID' => $productId,
				]);

				if (!$added) {
					throw new CommandException($this->loc('ERROR_ADD'));
				}
			}

			$result[$priceTypeId] = CatalogData::getPrice($productId, $priceTypeId, 1);
		}

		return is_array($params['prices'] ?? null) && $params['prices'] !== []
			? ['prices' => $result]
			: ['price' => $result[(int)($params['price_type_id'] ?? 0)] ?? null];
	}

	/**
	 * @param array<string, mixed> $params
	 * @return list<array<string, mixed>>
	 */
	private function items(array $params): array
	{
		$prices = $params['prices'] ?? null;

		if (is_array($prices) && $prices !== []) {
			$items = [];

			foreach ($prices as $item) {
				if (!is_array($item) || (int)($item['price_type_id'] ?? 0) <= 0) {
					throw new CommandException($this->loc('ERROR_PRICE_TYPE_ID'));
				}

				$items[] = $item;
			}

			return $items;
		}

		if ((int)($params['price_type_id'] ?? 0) <= 0) {
			throw new CommandException($this->loc('ERROR_PRICE_TYPE_ID'));
		}

		return [[
			'currency' => $params['currency'] ?? '',
			'price' => $params['price'] ?? 0,
			'price_type_id' => $params['price_type_id'],
		]];
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function findPrice(int $productId, int $priceTypeId): ?array
	{
		$result = CPrice::GetList(
			['QUANTITY_FROM' => 'ASC', 'ID' => 'ASC'],
			[
				'PRODUCT_ID' => $productId,
				'CATALOG_GROUP_ID' => $priceTypeId,
			],
			false,
			['nTopCount' => 1],
			['ID', 'CURRENCY']
		);

		if (!($result instanceof CDBResult)) {
			return null;
		}

		$row = $result->Fetch();

		return is_array($row) ? $row : null;
	}
}
