<?php

declare(strict_types=1);

namespace WD\AI\Command\Catalog;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;

#[ReadCommand(id: 'catalog:price.get')]
final class PriceGet extends AbstractCommand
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
				'quantity' => [
					'default' => 1,
					'description' => $this->loc('PARAM_QUANTITY'),
					'minimum' => 0,
					'type' => 'number',
				],
			],
			'required' => ['product_id', 'price_type_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'price' => [
					'description' => $this->loc('RESULT_PRICE'),
					'properties' => RowSchema::schema(CatalogData::PRICE_FIELDS),
					'type' => ['object', 'null'],
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		$productId = (int)($params['product_id'] ?? 0);
		$priceTypeId = (int)($params['price_type_id'] ?? 0);
		$quantity = (float)($params['quantity'] ?? 1);
		$iblockId = CatalogData::getProductIblockId($productId);

		if ($iblockId === null || !IblockAccess::canReadElement($iblockId, $productId)) {
			throw new CommandException($this->loc('ERROR_PRODUCT', ['#ID#' => $productId]));
		}

		return [
			'price' => CatalogData::getPrice($productId, $priceTypeId, $quantity),
		];
	}
}
