<?php

declare(strict_types=1);

namespace WD\AI\Command\Catalog;

use Bitrix\Main\Loader as BxLoader;

use CCatalogProduct;
use CCatalogSku;
use CCatalogStoreProduct;
use CDBResult;
use CPrice;

use WD\AI\Command\Iblock\IblockData;
use WD\AI\Command\RowSchema;

/**
 * Shared sale field definitions and read helpers.
 */
final class CatalogData
{
	/**
	 * Offer fields returned for a product.
	 *
	 * @var array<string, string>
	 */
	public const OFFER_FIELDS = [
		'ID' => 'int',
		'ACTIVE' => 'bool',
		'CODE' => 'string',
		'NAME' => 'string',
		'IBLOCK_ID' => 'int',
		'DATE_CREATE' => 'datetime',
		'TIMESTAMP_X' => 'datetime',
		'IN_SECTIONS' => 'bool',
	];

	/**
	 * Price fields and their normalization types.
	 *
	 * @var array<string, string>
	 */
	public const PRICE_FIELDS = [
		'ID' => 'int',
		'EXTRA_ID' => 'int',
		'CATALOG_GROUP_ID' => 'int',
		'CATALOG_GROUP_NAME' => 'string',
		'PRICE' => 'float',
		'CURRENCY' => 'string',
		'TIMESTAMP_X' => 'datetime',
		'QUANTITY_FROM' => 'int',
		'QUANTITY_TO' => 'int',
		'TMP_ID' => 'string',
		'PRICE_SCALE' => 'float',
		'BASE' => 'bool',
		'SORT' => 'int',
	];

	/**
	 * Product fields and their normalization types.
	 *
	 * @var array<string, string>
	 */
	public const PRODUCT_FIELDS = [
		'ID' => 'int',
		'QUANTITY' => 'float',
		'QUANTITY_TRACE' => 'bool',
		'QUANTITY_TRACE_ORIG' => 'bool',
		'WEIGHT' => 'float',
		'TIMESTAMP_X' => 'datetime',
		'PRICE_TYPE' => 'string',
		'RECUR_SCHEME_LENGTH' => 'int',
		'RECUR_SCHEME_TYPE' => 'string',
		'TRIAL_PRICE_ID' => 'int',
		'WITHOUT_ORDER' => 'bool',
		'SELECT_BEST_PRICE' => 'bool',
		'VAT_ID' => 'int',
		'VAT_INCLUDED' => 'bool',
		'CAN_BUY_ZERO' => 'bool',
		'CAN_BUY_ZERO_ORIG' => 'bool',
		'NEGATIVE_AMOUNT_TRACE' => 'bool',
		'NEGATIVE_AMOUNT_TRACE_ORIG' => 'bool',
		'TMP_ID' => 'string',
		'PURCHASING_PRICE' => 'float',
		'PURCHASING_CURRENCY' => 'string',
		'BARCODE_MULTI' => 'bool',
		'QUANTITY_RESERVED' => 'float',
		'SUBSCRIBE' => 'bool',
		'SUBSCRIBE_ORIG' => 'bool',
		'WIDTH' => 'float',
		'LENGTH' => 'float',
		'HEIGHT' => 'float',
		'MEASURE' => 'int',
		'TYPE' => 'int',
		'AVAILABLE' => 'bool',
		'BUNDLE' => 'bool',
	];

	/**
	 * Store stock fields and their normalization types.
	 *
	 * @var array<string, string>
	 */
	public const STORE_FIELDS = [
		'ID' => 'int',
		'STORE_ID' => 'int',
		'AMOUNT' => 'float',
		'QUANTITY_RESERVED' => 'float',
		'STORE_NAME' => 'string',
		'STORE_ADDR' => 'string',
		'STORE_DESCR' => 'string',
		'STORE_GPS_N' => 'string',
		'STORE_GPS_S' => 'string',
		'STORE_IMAGE' => 'int',
		'STORE_LOCATION' => 'int',
		'STORE_PHONE' => 'string',
	];

	private function __construct()
	{
	}

	/**
	 * Get the element iblock ID with a read permission check.
	 *
	 * @return int|null
	 */
	public static function getProductIblockId(int $productId): ?int
	{
		return $productId > 0 ? IblockData::getElementIblockId($productId) : null;
	}

	/**
	 * Get the element as a catalog product.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function getProduct(int $productId): ?array
	{
		if (!BxLoader::includeModule('catalog')) {
			return null;
		}

		$product = CCatalogProduct::GetByID($productId);

		return is_array($product)
			? RowSchema::normalize($product, self::PRODUCT_FIELDS)
			: null;
	}

	/**
	 * Get trade offers of a product.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function getOffers(int $iblockId, int $productId): array
	{
		if (!BxLoader::includeModule('catalog')) {
			return [];
		}

		$offers = CCatalogSku::getOffersList(
			$productId,
			$iblockId,
			['CHECK_PERMISSIONS' => 'Y'],
			array_keys(self::OFFER_FIELDS)
		);

		if (!is_array($offers) || !is_array($offers[$productId] ?? null)) {
			return [];
		}

		$result = [];

		foreach ($offers[$productId] as $row) {
			if (!is_array($row)) {
				continue;
			}

			$offer = RowSchema::normalize($row, self::OFFER_FIELDS);

			$result[] = [
				'ID' => $offer['ID'] ?? 0,
				'ACTIVE' => $offer['ACTIVE'] ?? false,
				'CODE' => $offer['CODE'] ?? '',
				'NAME' => $offer['NAME'] ?? '',
				'IBLOCK_ID' => $offer['IBLOCK_ID'] ?? 0,
				'DATE_CREATE' => $offer['DATE_CREATE'] ?? null,
				'TIMESTAMP_X' => $offer['TIMESTAMP_X'] ?? null,
				'IN_SECTIONS' => $offer['IN_SECTIONS'] ?? false,
			];
		}

		return $result;
	}

	/**
	 * Get the price of the selected type for the given quantity.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function getPrice(
		int $productId,
		int $priceTypeId,
		float $quantity = 1,
	): ?array {
		if (!BxLoader::includeModule('catalog')) {
			return null;
		}

		$result = CPrice::GetList(
			['QUANTITY_FROM' => 'ASC', 'ID' => 'ASC'],
			[
				'PRODUCT_ID' => $productId,
				'CATALOG_GROUP_ID' => $priceTypeId,
			],
			false,
			false,
			array_keys(self::PRICE_FIELDS)
		);

		if (!($result instanceof CDBResult)) {
			return null;
		}

		while ($row = $result->Fetch()) {
			$from = $row['QUANTITY_FROM'] ?? null;
			$to = $row['QUANTITY_TO'] ?? null;

			if ($from !== null && (float)$from > $quantity) {
				continue;
			}

			if ($to !== null && (float)$to < $quantity) {
				continue;
			}

			return RowSchema::normalize($row, self::PRICE_FIELDS);
		}

		return null;
	}

	/**
	 * Get the product stock on the selected store.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function getStore(int $productId, int $storeId): ?array
	{
		if (!BxLoader::includeModule('catalog')) {
			return null;
		}

		$result = CCatalogStoreProduct::GetList(
			[],
			[
				'PRODUCT_ID' => $productId,
				'STORE_ID' => $storeId,
			],
			false,
			false,
			array_keys(self::STORE_FIELDS)
		);

		if (!($result instanceof CDBResult)) {
			return null;
		}

		$row = $result->Fetch();

		return is_array($row) ? RowSchema::normalize($row, self::STORE_FIELDS) : null;
	}
}
