<?php

declare(strict_types=1);

namespace WD\AI\Bitrix;

use CCatalog as BxCatalog;
use CCurrencyLang as BxCurrencyLang;
use CCatalogProduct as BxCatalogProduct;
use Bitrix\Catalog\Product\Price\Calculation as BxPriceCalculation;
use Bitrix\Catalog\GroupTable as BxPriceType;
use Bitrix\Catalog\GroupLangTable as BxPriceName;
use Bitrix\Catalog\MeasureTable as BxMeasure;
use Bitrix\Catalog\MeasureRatioTable as BxMeasureRatio;
use Bitrix\Catalog\PriceTable as BxPrice;
use Bitrix\Catalog\ProductTable as BxProduct;
use Bitrix\Catalog\StoreBarcodeTable as BxStoreBarcode;
use Bitrix\Catalog\StoreTable as BxStore;
use Bitrix\Catalog\VatTable as BxVat;
use Bitrix\Currency\CurrencyManager as BxCurrencyManager;
use Bitrix\Currency\CurrencyTable as BxCurrency;
use Bitrix\Main\Loader as BxLoader;
use Bitrix\Main\ORM\Fields\Relations\Reference as BxReference;
use Bitrix\Main\ORM\Query\Join as BxJoin;
use Bitrix\Main\ORM\Query\Filter\ConditionTree as BxConditionTree;
use Bitrix\Highloadblock\HighloadBlockTable as BxHigloadBlock;
use CCatalogMeasureClassifier as BxMeasureLang;

use WD\AI\Support\ArrayUtil;

class Catalog
{
	/**
	 * Get array of bitrix catalogs
	 * ToDo: use D7
	 * @param int[] $id
	 * @return array<int,array<string,mixed>>
	 */
	public static function getCatalogs(array $id = []): array
	{
		if (!BxLoader::includeModule('catalog')) {
			return [];
		}

		static $cache = [];
		$cacheKey = $id ? implode('|', $id) : '-';
		if (array_key_exists($cacheKey, $cache)) {
			return $cache[$cacheKey];
		}

		$sort = ['IBLOCK_ID' => 'ASC'];

		$filter = $id ? ['ID' => $id] : [];

		$catalogs = BxCatalog::getList($sort, $filter);
		if (!is_object($catalogs)) {
			return [];
		}

		$result = [];

		while ($catalog = $catalogs->fetch()) {
			$iblockId = (int)$catalog['IBLOCK_ID'];

			// Unset extra fields
			$unsetFields = [
				'ID',
				'LID',
				'NAME',
				'IBLOCK_ID',
				'IBLOCK_TYPE_ID',
				'IBLOCK_ACTIVE',
				'YANDEX_EXPORT',
				'SUBSCRIPTION'
			];
			foreach ($unsetFields as $key) {
				if (array_key_exists($key, $catalog)) {
					unset($catalog[$key]);
				}
			}

			$fieldsToInt = [
				'VAT_ID',
				'PRODUCT_IBLOCK_ID',
				'SKU_PROPERTY_ID',
				'OFFERS_PROPERTY_ID',
				'OFFERS_IBLOCK_ID'
			];
			foreach ($fieldsToInt as $key) {
				if (array_key_exists($key, $catalog)) {
					$catalog[$key] = (int)$catalog[$key];
				}
			}

			$result[$iblockId] = $catalog;
		}

		$cache[$cacheKey] = $result;

		return $result;
	}

	/**
	 * Get iblock catalog array
	 * @return array<string,mixed>|null
	 */
	public static function getCatalog(int $iblockId): ?array
	{
		return static::getCatalogs([$iblockId])[$iblockId] ?? null;
	}

	/**
	 * Get offers iblock id if for specified iblock
	 * @return array{
	 *   int|null,
	 *   int|null
	 * }
	 */
	public static function getCatalogOffersIBlockId(int $iblockId): array
	{
		$catalogs = static::getCatalogs([$iblockId]);
		if (!array_key_exists($iblockId, $catalogs)) {
			return [null, null];
		}

		$catalog = $catalogs[$iblockId];
		if (!$catalog['OFFERS_IBLOCK_ID']) {
			return [null, null];
		}

		return [$catalog['OFFERS_IBLOCK_ID'], $catalog['OFFERS_PROPERTY_ID']];
	}

	/**
	 * Get list of currencies
	 * @return array<string,array<string,mixed>>
	 */
	public static function getCurrencies(): array
	{
		if (!BxLoader::includeModule('currency')) {
			return [];
		}

		/** @var array<string,string> $titles */
		$titles = BxCurrencyManager::getCurrencyList();

		// Query
		$sort = [
			'BASE' => 'DESC',
			'CURRENCY' => 'ASC'
		];
		$select = [
			'CURRENCY',
			'AMOUNT_CNT',
			'AMOUNT',
			'SORT',
			'NUMCODE',
			'BASE',
			'CURRENT_BASE_RATE',
		];
		$result = BxCurrency::query()
			->setSelect($select)
			->setOrder($sort)
			->fetchAll();

		// Add NAME and TITLE, normalize, transform to associative
		return array_combine(
			array_column($result, 'CURRENCY'),
			array_map(fn($item) => ArrayUtil::normalize(
				[
					...$item,
					'NAME' => preg_match(
						'#\((.*)\)#',
						$titles[$item['CURRENCY']],
						$matches
					) ? $matches[1] : null,
					'TITLE' => $titles[$item['CURRENCY']],
				],
				fieldsToInt: ['AMOUNT_CNT', 'NUMCODE'],
				fieldsToFloat: ['AMOUNT', 'CURRENT_BASE_RATE'],
				fieldsToBool: ['BASE'],
			), $result),
		);
	}

	/**
	 * Get code of base currency
	 * @return string
	 */
	public static function getBaseCurrency(): ?string
	{
		$currencies = static::getCurrencies();
		$currenciesBase = array_filter($currencies, fn($c) => !!$c['BASE']);
		return $currenciesBase ? key($currenciesBase) : null;
	}

	/**
	 * Get list of price types
	 * @param array<string,string> $sort
	 * @return array<int,array<string,mixed>>
	 */
	public static function getPriceTypes(array $sort = []): array
	{
		// ToDo: cache

		if (!BxLoader::includeModule('catalog')) {
			return [];
		}

		// Query
		$sort = $sort ?: ['SORT' => 'ASC', 'ID' => 'ASC'];
		$result = BxPriceType::query()
			->registerRuntimeField('NAME_LANG_AUTO', [
				'data_type' => BxPriceName::class,
				'reference' => ['=this.ID' => 'ref.CATALOG_GROUP_ID'],
				'join_type' => 'INNER'
			])
			->registerRuntimeField('NAME_LANG_RU', [
				'data_type' => BxPriceName::class,
				'reference' => ['=this.ID' => 'ref.CATALOG_GROUP_ID'],
				'join_type' => 'INNER'
			])
			->registerRuntimeField('NAME_LANG_EN', [
				'data_type' => BxPriceName::class,
				'reference' => ['=this.ID' => 'ref.CATALOG_GROUP_ID'],
				'join_type' => 'INNER'
			])
			->setSelect([
				'*',
				'CODE' => 'NAME',
				'NAME_LANG' => 'NAME_LANG_AUTO.NAME',
				'NAME_RU' => 'NAME_LANG_RU.NAME',
				'NAME_EN' => 'NAME_LANG_EN.NAME',
			])
			->setFilter([
				'NAME_LANG_AUTO.LANG' => LANGUAGE_ID,
				'NAME_LANG_RU.LANG' => 'ru',
				'NAME_LANG_EN.LANG' => 'en',
			])
			->setOrder($sort)
			->fetchAll();

		// Normalize and transform to associative
		return array_combine(
			array_column($result, 'ID'),
			array_map(fn($item) => ArrayUtil::normalize(
				$item,
				fieldsToBool: ['BASE'],
			), $result),
		);
	}

	/**
	 * Get stores list
	 * @param array<string,string> $sort
	 * @return array<int,array<string,mixed>>
	 */
	public static function getStores(array $sort = []): array
	{
		if (!BxLoader::includeModule('catalog')) {
			return [];
		}

		if (!class_exists('\CCatalogStore') || !class_exists(BxStore::class)) {
			return [];
		}

		// Query
		$sort = $sort ?: ['SORT' => 'ASC', 'ID' => 'ASC'];
		$result = BxStore::query()
			->setSelect(['*'])
			->setOrder($sort)
			->fetchAll();

		// Normalize and transform to associative
		return array_combine(
			array_column($result, 'ID'),
			array_map(fn($item) => ArrayUtil::normalize(
				$item,
				fieldsToInt: ['IMAGE_ID'],
				fieldsToBool: ['ISSUING_CENTER', 'SHIPPING_CENTER', 'IS_DEFAULT'],
			), $result),
		);
	}

	/**
	 * Get measure units list
	 * @param array<string,string> $sort
	 * @return array<int,array<string,mixed>>
	 */
	public static function getMeasures(array $sort = []): array
	{
		if (!BxLoader::includeModule('catalog')) {
			return [];
		}

		// Query
		$sort = $sort ?: ['ID' => 'ASC'];
		$select = [
			'ID',
			'CODE',
			'MEASURE_TITLE',
			'SYMBOL',
			'SYMBOL_INTL',
			'SYMBOL_LETTER_INTL',
			'IS_DEFAULT',
		];
		$result = BxMeasure::query()
			->setSelect($select)
			->setOrder($sort)
			->fetchAll();

		// Lang
		array_walk($result, function (&$item) {
			$keys = ['MEASURE_TITLE', 'SYMBOL_RUS', 'SYMBOL'];
			foreach ($keys as $key) {
				if (!array_key_exists($key, $item)) {
					continue;
				}
				if ($item[$key]) {
					continue;
				}

				$value = BxMeasureLang::getMeasureTitle($item['CODE'], $key);
				$item[$key] = ($value == '') ? $item["SYMBOL_INTL"] : $value;
			}
		});

		// Normalize and transform to associative
		return array_combine(
			array_column($result, 'ID'),
			array_map(fn($item) => ArrayUtil::normalize(
				$item,
				fieldsToInt: ['CODE'],
				fieldsToBool: ['IS_DEFAULT'],
			), $result),
		);
	}

	/**
	 * Get measure ratio for product
	 * @param array<string,string> $sort
	 * @return array<string,mixed>|null
	 */
	public static function getProductMeasureRatio(
		int $productId,
		array $sort = []
	): ?array {
		if (!BxLoader::includeModule('catalog')) {
			return [];
		}

		// Query
		$sort = $sort ?: ['ID' => 'ASC'];
		$filter = [
			'=PRODUCT_ID' => $productId,
			'=IS_DEFAULT' => 'Y',
		];
		$result = BxMeasureRatio::query()
			->setSelect(['*'])
			->setFilter($filter)
			->setOrder($sort)
			->fetch();

		if (!$result) {
			return null;
		}

		// Normalize and transform to associative
		return ArrayUtil::normalize(
			$result,
			fieldsToInt: ['PRODUCT_ID'],
			fieldsToFloat: ['RATIO'],
			fieldsToBool: ['IS_DEFAULT'],
		);
	}

	/**
	 * Get VAT list
	 * @param array<string,string> $sort
	 * @return array<int,array<string,mixed>>
	 */
	public static function getVatRates(array $sort = []): array
	{
		if (!BxLoader::includeModule('catalog')) {
			return [];
		}

		// Query
		$sort = $sort ?: ['ID' => 'ASC'];
		$select = [
			'ID',
			'ACTIVE',
			'SORT',
			'NAME',
			'RATE',
			'EXCLUDE_VAT',
			'XML_ID',
		];
		$result = BxVat::query()
			->setSelect($select)
			->setOrder($sort)
			->fetchAll();

		// Normalize and transform to associative
		return array_combine(
			array_column($result, 'ID'),
			array_map(fn($item) => ArrayUtil::normalize(
				$item,
				fieldsToFloat: ['RATE'],
				fieldsToBool: ['EXCLUDE_VAT'],
			), $result),
		);
	}

	/**
	 * Get pre-defined catalog product groups (from HL-block)
	 * @return array<int,array<string,mixed>>|null
	 */
	public static function getCatalogProductGroups(): ?array
	{
		if (!BxLoader::includeModule('highloadblock')) {
			return null;
		}

		$filter = [
			'NAME' => 'ProductMarkingCodeGroup',
		];
		$select = ['ID', 'NAME', 'TABLE_NAME'];
		$hlblock = BxHigloadBlock::query()
			->setSelect($select)
			->setFilter($filter)
			->fetch();
		if (!$hlblock) {
			return null;
		}

		$class = BxHigloadBlock::compileEntity($hlblock)
			->getDataClass();
		$select = ['ID', 'UF_XML_ID', 'UF_NAME'];
		$result = $class::query()
			->setSelect($select)
			->setOrder(['ID' => 'ASC'])
			->fetchAll();

		// Normalize and transform to associative
		return array_combine(
			array_column($result, 'ID'),
			array_map(fn($item) => ArrayUtil::normalize(
				$item,
			), $result),
		);
	}

	/**
	 * Get raw product price array
	 * @return array<string,mixed>|null
	 */
	public static function loadProductPrice(int $elementId, int $priceTypeId): ?array
	{
		return BxPrice::query()
			->registerRuntimeField(static::runtimeFieldConsideringQuantity($priceTypeId))
			->setSelect(['*'])
			->setFilter(['=PRODUCT_ID' => $elementId])
			->fetch() ?: null;
	}

	/**
	 * Get ID of the base price type (or `null` when it is not configured)
	 * @return ?int
	 */
	public static function getBasePriceTypeId(): ?int
	{
		foreach (static::getPriceTypes() as $priceType) {
			if (!empty($priceType['BASE'])) {
				return (int)$priceType['ID'];
			}
		}

		return null;
	}

	/**
	 * Get base prices for elements
	 * @param int[] $elementIds
	 * @return array<int,array{PRICE:float,CURRENCY:string}>
	 */
	public static function getBasePrices(array $elementIds): array
	{
		$elementIds = array_values(array_filter(array_map('intval', $elementIds)));
		if (!$elementIds || !BxLoader::includeModule('catalog')) {
			return [];
		}

		$priceTypeId = static::getBasePriceTypeId();
		if (is_null($priceTypeId)) {
			return [];
		}

		$rows = BxPrice::query()
			->setSelect(['PRODUCT_ID', 'PRICE', 'CURRENCY'])
			->setFilter([
				'@PRODUCT_ID' => $elementIds,
				'=CATALOG_GROUP_ID' => $priceTypeId,
			])
			->setOrder(['PRODUCT_ID' => 'ASC', 'QUANTITY_FROM' => 'ASC'])
			->fetchAll();

		$prices = [];
		foreach ($rows as $row) {
			$productId = (int)$row['PRODUCT_ID'];
			if (array_key_exists($productId, $prices)) {
				continue;
			}

			$prices[$productId] = [
				'PRICE' => (float)$row['PRICE'],
				'CURRENCY' => (string)$row['CURRENCY'],
			];
		}

		return $prices;
	}

	/**
	 * Get total stock (quantity) for elements
	 * @param int[] $elementIds
	 * @return array<int,float>
	 */
	public static function getTotalStocks(array $elementIds): array
	{
		$elementIds = array_values(array_filter(array_map('intval', $elementIds)));
		if (!$elementIds || !BxLoader::includeModule('catalog')) {
			return [];
		}

		$rows = BxProduct::query()
			->setSelect(['ID', 'QUANTITY'])
			->setFilter(['@ID' => $elementIds])
			->fetchAll();

		return array_combine(
			array_map('intval', array_column($rows, 'ID')),
			array_map('floatval', array_column($rows, 'QUANTITY')),
		) ?: [];
	}

	/**
	 * Get price with discounts
	 * @param array<string,mixed> $price
	 * @return array{
	 *   PRODUCT_ID: int,
	 *   IBLOCK_ID: int,
	 *   PRICE_TYPE: int,
	 *   PRICE_ID: int,
	 *   BASE_PRICE: float,
	 *   DISCOUNT_PRICE: float,
	 *   CURRENCY: string,
	 *   DISCOUNT: float,
	 *   DISCOUNT_ID: ?int,
	 *   DISCOUNT_NAME: ?string,
	 *   DISCOUNT_PERCENT: string,
	 *   VAT_RATE: ?int,
	 *   VAT_INCLUDED: bool,
	 *   NO_VAT: bool,
	 *   UNROUND_BASE_PRICE: float,
	 *   UNROUND_DISCOUNT_PRICE: float,
	 * }
	 */
	public static function getOptimalPrice(
		int $elementId,
		?array $price = null,
		?string $siteId = null
	): array {
		if (isset($price['CURRENCY'])) {
			BxPriceCalculation::setConfig([
				'CURRENCY' => $price['CURRENCY'],
			]);
		}

		$priceResult = BxCatalogProduct::getOptimalPrice(
			$elementId,
			quantity: 1,
			priceList: $price ? [$price] : [],
			siteID: $siteId ?? false,
		);

		$ok = is_array($priceResult);
		// ToDo: use element VAT settings if !$ok

		// Defaults (defaults are empty)
		if (is_null($price)) {
			$price = [];
		}

		return [
			'PRODUCT_ID' => $elementId,
			'IBLOCK_ID' => 0,  // ToDo: is it need?
			'PRICE_TYPE' => (int)($ok ?
				$priceResult['RESULT_PRICE']['PRICE_TYPE_ID'] : $price['CATALOG_GROUP_ID']),
			'PRICE_ID' => (int)($ok ?
				$priceResult['RESULT_PRICE']['ID'] : $price['ID']),
			'BASE_PRICE' => (float)($ok ?
				$priceResult['RESULT_PRICE']['BASE_PRICE'] : $price['PRICE']),
			'DISCOUNT_PRICE' => (float)($ok ?
				$priceResult['RESULT_PRICE']['DISCOUNT_PRICE'] : $price['PRICE']),
			'CURRENCY' => (string)($ok ?
				$priceResult['RESULT_PRICE']['CURRENCY'] : $price['CURRENCY']),
			'DISCOUNT' => (float)($ok ?
				$priceResult['RESULT_PRICE']['DISCOUNT'] : 0),
			'DISCOUNT_ID' => $ok ?
				(int)$priceResult['DISCOUNT']['ID'] : null,
			'DISCOUNT_NAME' => $ok ?
				(string)$priceResult['DISCOUNT']['NAME'] : null,
			'DISCOUNT_PERCENT' => $ok ?
				$priceResult['RESULT_PRICE']['PERCENT'] : null,
			'DISCOUNT_PERCENT_VALUE' => (int)($ok ?
				$priceResult['RESULT_PRICE']['PERCENT'] : null),
			'VAT_RATE' => $ok ?
				$priceResult['RESULT_PRICE']['VAT_RATE'] : null,
			'VAT_INCLUDED' => $ok ?
				$priceResult['RESULT_PRICE']['VAT_INCLUDED'] === 'Y' : false,
			'NO_VAT' => $ok ?
				$priceResult['RESULT_PRICE']['NO_VAT'] === 'Y' : false,
			'UNROUND_BASE_PRICE' => (float)($ok ?
				$priceResult['RESULT_PRICE']['UNROUND_BASE_PRICE'] : $price['PRICE']),
			'UNROUND_DISCOUNT_PRICE' => (float)($ok ?
				$priceResult['RESULT_PRICE']['UNROUND_DISCOUNT_PRICE'] : 0),
		];
	}

	/**
	 * Format price to display in admin
	 * @return string
	 */
	public static function formatPrice(float $price, string $currency): string
	{
		$formatted = '';

		// Default formatted
		if (BxLoader::includeModule('currency')) {
			$tmp = BxCurrencyLang::currencyFormat($price, $currency, useTemplate: true);
			if (is_string($tmp) && mb_strlen($tmp)) {
				$tmp = str_replace('&nbsp;', ' ', $tmp);
				$formatted = $tmp;
			}
		}

		// Fallback formatter (without currency)
		if (empty($formatted)) {
			$formatted = number_format($price, 2, '.', '');
		}

		return $formatted;
	}

	/**
	 * Build runtime field with consider QUANTITY_FROM and QUANTITY_TO
	 * @return BxReference
	 */
	public static function runtimeFieldConsideringQuantity(int $priceTypeId): BxReference
	{
		/** @var BxConditionTree $subfilter1 */
		$subfilter1 = (new BxConditionTree())->logic('OR');

		/** @var BxConditionTree $subfilter2 */
		$subfilter2 = (new BxConditionTree())->logic('OR');

		return new BxReference(
			sprintf('PRICE_%d', $priceTypeId),
			BxPrice::class,
			BxJoin::on('this.ID', 'ref.PRODUCT_ID')
				->where('ref.CATALOG_GROUP_ID', $priceTypeId)
				->where(
					$subfilter1
						->where('ref.QUANTITY_FROM', '<=', 1)
						->whereNull('ref.QUANTITY_FROM')
				)
				->where(
					$subfilter2
						->where('ref.QUANTITY_TO', '>=', 1)
						->whereNull('ref.QUANTITY_TO')
				)
		);
	}

	/**
	 * Get all product barcodes
	 * @return string[]
	 */
	public static function getProductBarcodes(int $elementId): array
	{
		$result = BxStoreBarcode::query()
			->setSelect(['BARCODE'])
			->setFilter(['=PRODUCT_ID' => $elementId])
			->fetchAll();

		return array_column($result, 'BARCODE');
	}
}
