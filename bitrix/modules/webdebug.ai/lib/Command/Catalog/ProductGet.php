<?php

declare(strict_types=1);

namespace WD\AI\Command\Catalog;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;

#[ReadCommand(id: 'catalog:product.get')]
final class ProductGet extends AbstractCommand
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
			],
			'required' => ['product_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'product' => [
					'properties' => RowSchema::schema(CatalogData::PRODUCT_FIELDS),
					'type' => ['object', 'null'],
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
			$this->loc('HINT_ID'),
			$this->loc('HINT_CATALOG'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['product_id' => 4];
	}

	protected function doExecute(array $params): array
	{
		$productId = (int)($params['product_id'] ?? 0);
		$iblockId = CatalogData::getProductIblockId($productId);

		if ($iblockId === null || !IblockAccess::canReadElement($iblockId, $productId)) {
			throw new CommandException($this->loc('ERROR_PRODUCT', ['#ID#' => $productId]));
		}

		$product = CatalogData::getProduct($productId);

		if ($product === null) {
			throw new CommandException($this->loc('ERROR_NOT_IN_CATALOG', ['#ID#' => $productId]));
		}

		return ['product' => $product];
	}
}
