<?php

declare(strict_types=1);

namespace WD\AI\Command\Catalog;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;

#[ReadCommand(id: 'catalog:store.get')]
final class StoreGet extends AbstractCommand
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
			],
			'required' => ['product_id', 'store_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'store' => [
					'description' => $this->loc('RESULT_STORE'),
					'properties' => RowSchema::schema(CatalogData::STORE_FIELDS),
					'type' => ['object', 'null'],
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		$productId = (int)($params['product_id'] ?? 0);
		$storeId = (int)($params['store_id'] ?? 0);
		$iblockId = CatalogData::getProductIblockId($productId);

		if ($iblockId === null || !IblockAccess::canReadElement($iblockId, $productId)) {
			throw new CommandException($this->loc('ERROR_PRODUCT', ['#ID#' => $productId]));
		}

		return ['store' => CatalogData::getStore($productId, $storeId)];
	}
}
