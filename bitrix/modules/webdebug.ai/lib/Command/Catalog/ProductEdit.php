<?php

declare(strict_types=1);

namespace WD\AI\Command\Catalog;

use CCatalogProduct;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Command\RowSchema;

#[MutatingCommand(id: 'catalog:product.edit')]
final class ProductEdit extends AbstractCommand
{
	/**
	 * Parameter => Bitrix field and type.
	 *
	 * @var array<string, array{field: string, type: string}>
	 */
	private const FIELD_MAP = [
		'can_buy_zero' => ['field' => 'CAN_BUY_ZERO', 'type' => 'bool'],
		'height' => ['field' => 'HEIGHT', 'type' => 'float'],
		'length' => ['field' => 'LENGTH', 'type' => 'float'],
		'measure' => ['field' => 'MEASURE', 'type' => 'int'],
		'negative_amount_trace' => ['field' => 'NEGATIVE_AMOUNT_TRACE', 'type' => 'bool'],
		'purchasing_currency' => ['field' => 'PURCHASING_CURRENCY', 'type' => 'string'],
		'purchasing_price' => ['field' => 'PURCHASING_PRICE', 'type' => 'float'],
		'quantity' => ['field' => 'QUANTITY', 'type' => 'float'],
		'quantity_trace' => ['field' => 'QUANTITY_TRACE', 'type' => 'bool'],
		'subscribe' => ['field' => 'SUBSCRIBE', 'type' => 'bool'],
		'vat_id' => ['field' => 'VAT_ID', 'type' => 'int'],
		'weight' => ['field' => 'WEIGHT', 'type' => 'float'],
		'width' => ['field' => 'WIDTH', 'type' => 'float'],
	];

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
				'fields' => [
					'additionalProperties' => false,
					'description' => $this->loc('PARAM_FIELDS'),
					'properties' => [
						'can_buy_zero' => ['type' => 'boolean'],
						'height' => ['type' => 'number'],
						'length' => ['type' => 'number'],
						'measure' => ['minimum' => 1, 'type' => 'integer'],
						'negative_amount_trace' => ['type' => 'boolean'],
						'purchasing_currency' => ['type' => 'string'],
						'purchasing_price' => ['type' => 'number'],
						'quantity' => ['type' => 'number'],
						'quantity_trace' => ['type' => 'boolean'],
						'subscribe' => ['type' => 'boolean'],
						'vat_id' => ['minimum' => 0, 'type' => 'integer'],
						'weight' => ['type' => 'number'],
						'width' => ['type' => 'number'],
					],
					'type' => 'object',
				],
			],
			'required' => ['product_id', 'fields'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'product' => [
					'properties' => RowSchema::schema(CatalogData::PRODUCT_FIELDS),
					'type' => 'object',
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		$productId = (int)($params['product_id'] ?? 0);
		$iblockId = CatalogData::getProductIblockId($productId);

		if ($iblockId === null || !IblockAccess::canWriteElement($iblockId, $productId)) {
			throw new CommandException($this->loc('ERROR_PRODUCT', ['#ID#' => $productId]));
		}

		if (!ModuleAccess::canUpdate('catalog')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS'));
		}

		$fields = $this->buildFields($params['fields'] ?? null);

		if ($fields === []) {
			throw new CommandException($this->loc('ERROR_NO_FIELDS'));
		}

		if (!CCatalogProduct::Update($productId, $fields)) {
			throw new CommandException($this->loc('ERROR_UPDATE'));
		}

		$product = CatalogData::getProduct($productId);

		if ($product === null) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return ['product' => $product];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function buildFields(mixed $fields): array
	{
		if (!is_array($fields)) {
			return [];
		}

		$result = [];

		foreach (self::FIELD_MAP as $name => $meta) {
			if (!array_key_exists($name, $fields)) {
				continue;
			}

			$value = $fields[$name];

			$result[$meta['field']] = match ($meta['type']) {
				'bool' => $value === true ? 'Y' : 'N',
				'float' => (float)$value,
				'int' => (int)$value,
				default => (string)$value,
			};
		}

		return $result;
	}
}
