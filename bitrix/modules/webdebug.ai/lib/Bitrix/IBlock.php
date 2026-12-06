<?php

declare(strict_types=1);

namespace WD\AI\Bitrix;

use RuntimeException;

use CIBlock as BxIBlockOld;
use CIBlockElement as BxElementOld;
use CIBlockResult as BxIBlockResultOld;

use Bitrix\Main\Loader as BxLoader;
use Bitrix\Iblock\{
	IblockTable as BxIBlockTable,
	IblockSiteTable as BxIBlockSiteTable,
	ElementTable as BxElementTable,
	SectionTable as BxSectionTable,
	TypeTable as BxIBlockTypeTable,
	TypeLanguageTable as BxIBlockTypeLanguageTable,
	PropertyTable as BxProperty,
};

use WD\AI\Http\Url;
use WD\AI\Support\ArrayUtil;

class IBlock
{
	/**
	 * Connect module
	 */
	public static function includeModule(): bool
	{
		return BxLoader::includeModule('iblock');
	}

	/**
	 * Get list of iblock
	 * @param int[] $ids
	 * @return array<string,mixed>[]
	 * @throws RuntimeException
	 */
	public static function getList(
		array $ids = [],
		?string $siteId = null,
	): array {
		if (!static::includeModule()) {
			throw new RuntimeException('No iblock module');
		}

		// Using cache if exists
		static $cache = [];
		$cacheKey = $siteId . '_' . implode(',', $ids);
		$result = &$cache[$cacheKey];
		if (is_array($result)) {
			return $result;
		}

		$result = [];

		// Bitrix catalogs
		$catalogs = Catalog::getCatalogs();

		// Get count of elements and sections
		$elementsCount = self::getIBlockElementsCount();
		$sectionsCount = self::getIBlockSectionsCount();

		// Prepare query
		$filter = [];
		if (!empty($ids)) {
			$filter['@ID'] = $ids;
		}

		$runtime = [];
		$select = ['*'];

		// Join to IBLOCK_TYPE
		$runtime['IBLOCK_TYPE'] = [
			'join_type' => 'LEFT',
			'data_type' => BxIBlockTypeTable::getEntity(),
			'reference' => [
				'=this.IBLOCK_TYPE_ID' => 'ref.ID',
			],
		];
		$select['IBLOCK_TYPE_HAS_SECTIONS'] = 'IBLOCK_TYPE.SECTIONS';
		$select['IBLOCK_TYPE_SORT'] = 'IBLOCK_TYPE.SORT';

		// Filter by SITE_ID
		if ($siteId) {
			$runtime['IBLOCK_SITE'] = [
				'join_type' => 'LEFT',
				'data_type' => BxIBlockSiteTable::getEntity(),
				'reference' => [
					'=this.LID' => 'ref.SITE_ID',
				],
			];
			$select['SITE_ID'] = 'IBLOCK_SITE.SITE_ID';
			$filter['SITE_ID'] = $siteId;
		}

		// Build query
		$query = [
			'order' => ['SORT' => 'ASC', 'NAME' => 'ASC'],
			'runtime' => $runtime,
			'filter' => $filter,
			'select' => $select,
		];

		// Execute
		$iblocks = BxIBlockTable::getList($query);

		// Process results
		while ($iblock = $iblocks->fetch()) {
			$iblockId = (int)$iblock['ID'];

			// Count
			$iblock['ELEMENTS_COUNT'] = $elementsCount[$iblockId] ?? 0;
			$iblock['SECTIONS_COUNT'] = $sectionsCount[$iblockId] ?? 0;

			// Bitrix catalog
			$iblock['CATALOG'] = $catalogs[$iblockId];

			// Normalize
			$result[$iblock['ID']] = self::normalizeIBlock($iblock);
		}

		return $result;
	}

	/**
	 * Normalize field of single iblock
	 * @param array<string,mixed> &$iblockRaw
	 * @return array<string,mixed>
	 */
	private static function normalizeIBlock(array $iblockRaw): array
	{
		$result = $iblockRaw;

		// Convert int fields (nulled PICTURE and DETAIL_PICTURE will be int(0))
		$fieldsToInt = [
			'ID',
			'SORT',
			'PICTURE',
			'DETAIL_PICTURE',
			'VERSION',
			'IBLOCK_TYPE_SORT',  // custom type
		];
		foreach ($fieldsToInt as $field) {
			if (!array_key_exists($field, $result)) {
				continue;
			}
			$result[$field] = (int)$result[$field];
		}

		$booleanFields = [
			'ACTIVE',
			'REST_ON',
			'INDEX_ELEMENT',
			'INDEX_SECTION',
			'WORKFLOW',
			'BIZPROC',
			'SECTION_PROPERTY',
			'PROPERTY_INDEX',
			'FULLTEXT_INDEX',
			'IBLOCK_TYPE_HAS_SECTIONS',  // custom field
		];
		foreach ($booleanFields as $field) {
			if (!array_key_exists($field, $result)) {
				continue;
			}
			$result[$field] = $result[$field] === 'Y' ? true : false;
		}

		// Convert dates
		$result['TIMESTAMP_X'] = $result['TIMESTAMP_X']->toString();

		// Trash
		$trashFields = [
			'EDIT_FILE_BEFORE',
			'EDIT_FILE_AFTER',
			'SOCNET_GROUP_ID',
			'LAST_CONV_ELEMENT',
		];
		foreach ($trashFields as $field) {
			if (!array_key_exists($field, $result)) {
				continue;
			}
			unset($result[$field]);
		}

		// Catalog
		if (is_array($result['CATALOG'])) {
			$catalog = &$result['CATALOG'];

			// Int
			$fieldsToInt = [
				'VAT_ID',
				'PRODUCT_IBLOCK_ID',
				'SKU_PROPERTY_ID',
				'OFFERS_PROPERTY_ID',
				'OFFERS_IBLOCK_ID',
			];
			foreach ($fieldsToInt as $field) {
				if (!array_key_exists($field, $catalog)) {
					continue;
				}
				$catalog[$field] = (int)$catalog[$field];
			}

			// Bool
			$booleanFields = [
				'IBLOCK_ACTIVE',
				'YANDEX_EXPORT',
				'SUBSCRIPTION',
			];
			foreach ($booleanFields as $field) {
				if (!array_key_exists($field, $catalog)) {
					continue;
				}
				$catalog[$field] = $catalog[$field] === 'Y' ? true : false;
			}
		}

		return $result;
	}

	/**
	 * Get list of iblock grouped by IBLOCK_TYPE_ID
	 * @return array<string,mixed>
	 */
	public static function getListGrouped(?string $siteId = null): array
	{
		return static::groupIBlocks(static::getList(siteId: $siteId));
	}

	/**
	 * Group iblocks by IBLOCK_TYPE_ID
	 * @param array<string,mixed>[] $iblocks
	 * @return array<string,mixed>
	 */
	public static function groupIBlocks(array $iblocks): array
	{
		$result = [];

		foreach (static::getTypes() as $typeId => $type) {
			$typeIblocks = array_filter($iblocks, function ($iblock) use ($typeId) {
				return $iblock['IBLOCK_TYPE_ID'] === $typeId;
			});

			if (empty($typeIblocks)) {
				continue;
			}

			$result[$type['ID']] = array_merge($type, ['IBLOCKS' => $typeIblocks]);
		}

		return $result;
	}

	/**
	 * Get iblock types
	 * @return array<string,mixed>
	 */
	public static function getTypes(): array
	{
		if (!static::includeModule()) {
			return [];
		}

		$result = [];

		// Detect lang data for iblock type
		$iblockLanguages = BxIBlockTypeLanguageTable::getList([
			'filter' => ['=LANGUAGE_ID' => LANGUAGE_ID],
		])->fetchAll();
		$iblockLanguages = array_combine(
			array_column($iblockLanguages, 'IBLOCK_TYPE_ID'),
			$iblockLanguages
		);

		// Get types
		$iblockTypes = BxIBlockTypeTable::getList([
			'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
		])->fetchAll();

		foreach ($iblockTypes as $type) {
			$result[$type['ID']] = array_merge($type, $iblockLanguages[$type['ID']] ?? []);
		}

		// Normalize iblock type
		foreach ($result as &$type) {
			self::normalizeType($type);
		}

		return $result;
	}

	/**
	 * Normalize field of single iblock type
	 * @param array<string,mixed> &$type
	 * @return void
	 */
	private static function normalizeType(array &$type): void
	{
		// Convert int fields (nulled PICTURE and DETAIL_PICTURE will be int(0))
		$fieldsToInt = [
			'SORT',
		];
		foreach ($fieldsToInt as $field) {
			if (!array_key_exists($field, $type)) {
				continue;
			}
			$type[$field] = (int)$type[$field];
		}

		// Convert bool fields
		$booleanFields = [
			'SECTIONS',
			'IN_RSS',
		];
		foreach ($booleanFields as $field) {
			if (!array_key_exists($field, $type)) {
				continue;
			}
			$type[$field] = $type[$field] === 'Y' ? true : false;
		}

		// Trash
		$trashFields = [
			'EDIT_FILE_BEFORE',
			'EDIT_FILE_AFTER',
		];
		foreach ($trashFields as $field) {
			if (!array_key_exists($field, $type)) {
				continue;
			}
			unset($type[$field]);
		}
	}

	/**
	 * Count elements for each iblock
	 * @return array<int,int>
	 */
	private static function getIBlockElementsCount(): array
	{
		$result = BxElementTable::query()
			->setSelect(['IBLOCK_ID', 'CNT'])
			->setGroup(['IBLOCK_ID'])
			->registerRuntimeField('CNT', [
				'expression' => ['COUNT(*)']
			])
			->fetchAll();

		$ids = array_map(fn($c) => (int)$c, array_column($result, 'IBLOCK_ID'));
		$count = array_map(fn($c) => (int)$c, array_column($result, 'CNT'));

		return array_combine($ids, $count);
	}

	/**
	 * Count sections for each iblock
	 * @return array<int,int>
	 */
	private static function getIBlockSectionsCount(): array
	{
		$result = BxSectionTable::query()
			->setSelect(['IBLOCK_ID', 'CNT'])
			->setGroup(['IBLOCK_ID'])
			->registerRuntimeField('CNT', [
				'expression' => ['COUNT(*)']
			])
			->fetchAll();

		$ids = array_column($result, 'IBLOCK_ID');
		$count = array_map(fn($c) => (int)$c, array_column($result, 'CNT'));

		return array_combine($ids, $count);
	}

	/**
	 * Get list of properties
	 * @param array<string,string> $sort
	 * @return array<string,mixed>[]
	 */
	public static function getIBlockProperties(
		int $iblockId,
		array $sort = []
	): array {
		$filter = [
			'IBLOCK_ID' => $iblockId,
		];
		$propsRaw = BxProperty::query()
			->setSelect(['*'])
			->setFilter($filter)
			->setOrder($sort ?: ['SORT' => 'ASC', 'NAME' => 'ASC'])
			->exec();

		$props = [];
		while ($prop = $propsRaw->fetch()) {
			// Correct some key values
			// $prop['VERSION'] = (int)$prop['VERSION'];

			// Normalize
			$props[] = static::normalizeProperty($prop);
		}

		return $props;
	}

	/**
	 * Get property array
	 * @return array<string,mixed>|null
	 */
	public static function getIBlockProperty(int $iblockId, int $id): ?array
	{
		$filter = [
			'=IBLOCK_ID' => $iblockId,
			'=ID' => $id,
		];

		$property = BxProperty::query()
			->setSelect(['*'])
			->setFilter($filter)
			->setLimit(1)
			->fetch();

		if (!$property) {
			return null;
		}

		return static::normalizeProperty($property);
	}

	/**
	 * Normalize single property
	 * @param array<string,mixed> $property
	 * @return array<string,mixed>
	 */
	public static function normalizeProperty(array $property): array
	{
		return ArrayUtil::normalize(
			$property,
			fieldsToInt: [
				'COL_COUNT',
				'IBLOCK_ID',
				'LINK_IBLOCK_ID',
				'MULTIPLE_CNT',
				'ROW_COUNT',
				'SORT',
				'VERSION',
			],
			fieldsToBool: [
				'FILTRABLE',
				'IS_REQUIRED',
				'MULTIPLE',
				'SEARCHABLE',
				'WITH_DESCRIPTION',
			],
		);
	}

	/**
	 * Get iblock ID from element ID
	 * @return ?int
	 */
	public static function getElementIBlockId(int $elementId): ?int
	{
		$query = BxElementTable::query()
			->setSelect(['IBLOCK_ID'])
			->setFilter(['=ID' => $elementId])
			->setLimit(1)
			->setCacheTtl(24 * 60 * 60);

		$element = $query->fetch();
		if (!$element) {
			return null;
		}

		return (int)$element['IBLOCK_ID'];
	}

	/**
	 * Get parent element ID for offer
	 * @return ?int
	 */
	public static function getOfferParentElementId(
		int $offerId,
		int $offerIblockId,
		int $propertyId,
	): ?int {
		$property = "PROPERTY_{$propertyId}";
		$propertyValue = "PROPERTY_{$propertyId}_VALUE";

		$filter = [
			'ID' => $offerId,
			'IBLOCK_ID' => $offerIblockId,
		];

		$select = [
			$property,
		];

		/** @var BxIBlockResultOld $query */
		$query = BxElementOld::getList([], $filter, false, false, $select);
		$offer = $query->getNext();
		if (!$offer) {
			return null;
		}

		$parentElementId = (int)$offer[$propertyValue];
		if ($parentElementId <= 0) {
			return null;
		}

		return $parentElementId;
	}

	/**
	 * Get public URL of element (detail page)
	 *
	 * Bitrix builds `DETAIL_PAGE_URL` for the site bound to the iblock (`b_iblock.LID`),
	 * so macros are replaced manually for the required site (see `CIBlock::ReplaceDetailUrl`)
	 * @param bool $absolute Return absolute URL (with proto and domain)
	 * @param ?string $siteId Site ID (default site is used if not specified)
	 * @return ?string
	 */
	public static function getElementPublicUrl(
		int $elementId,
		bool $absolute = false,
		?string $siteId = null,
	): ?string {
		if (!static::includeModule()) {
			throw new RuntimeException('No iblock module');
		}

		$filter = ['ID' => $elementId];
		$select = ['ID', 'IBLOCK_ID', 'IBLOCK_SECTION_ID', 'CODE', 'EXTERNAL_ID', 'DETAIL_PAGE_URL'];

		// `fetch()` (not `getNext()`) is used: getNext() replaces macros with no way
		// to choose the site (it always takes iblock's site)
		/** @var BxIBlockResultOld $query */
		$query = BxElementOld::getList([], $filter, false, false, $select);
		$element = $query->fetch();
		if (!$element) {
			return null;
		}

		$template = $element['DETAIL_PAGE_URL'] ?? null;
		if (!is_string($template) || !mb_strlen($template)) {
			return null;
		}

		// Required site: specified or default
		$site = $siteId
			? Site::getById($siteId)
			: Site::getDefaultSite();
		if ($site) {
			$element['LANG_DIR'] = (string)$site['DIR'];
			$element['LID'] = (string)$site['LID'];

			// Site macros are replaced manually: in public/CLI contexts Bitrix uses
			// the SITE_DIR/SITE_SERVER_NAME constants and ignores the LID
			$template = str_replace(
				['#SITE_DIR#', '#SERVER_NAME#', '#LANG#'],
				[(string)$site['DIR'], (string)$site['SERVER_NAME'], (string)$site['DIR']],
				$template,
			);
		}

		$url = BxIBlockOld::ReplaceDetailUrl($template, $element, true, 'E');
		if (!mb_strlen($url)) {
			return null;
		}

		if ($absolute) {
			$url = Url::getAbsoluteUrl($url);
		}

		return $url;
	}

	/**
	 * Get admin URL to edit element (relative by default)
	 * If element is an offer - parent product is used instead
	 * @param bool $absolute Return absolute URL (with proto and domain)
	 * @return ?string
	 */
	public static function getElementAdminUrl(int $elementId, bool $absolute = false): ?string
	{
		if (!static::includeModule()) {
			throw new RuntimeException('No iblock module');
		}

		$filter = ['ID' => $elementId];
		$select = ['ID', 'IBLOCK_ID', 'IBLOCK_SECTION_ID'];

		/** @var BxIBlockResultOld $query */
		$query = BxElementOld::getList([], $filter, false, false, $select);
		$element = $query->getNext();
		if (!$element) {
			return null;
		}

		$iblockId = (int)$element['IBLOCK_ID'];
		$sectionId = (int)$element['IBLOCK_SECTION_ID'];

		// Offer is replaced with its parent product
		$catalog = Catalog::getCatalog($iblockId);
		$parentIblockId = (int)($catalog['PRODUCT_IBLOCK_ID'] ?? 0);
		$propertyId = (int)($catalog['SKU_PROPERTY_ID'] ?? 0);
		if ($catalog && $parentIblockId > 0 && $propertyId > 0) {
			$parentElementId = static::getOfferParentElementId($elementId, $iblockId, $propertyId);
			if ($parentElementId) {
				/** @var BxIBlockResultOld $query */
				$query = BxElementOld::getList([], [
					'ID' => $parentElementId,
					'IBLOCK_ID' => $parentIblockId,
				], false, false, $select);
				$parentElement = $query->getNext();
				if ($parentElement) {
					$elementId = (int)$parentElement['ID'];
					$iblockId = (int)$parentElement['IBLOCK_ID'];
					$sectionId = (int)$parentElement['IBLOCK_SECTION_ID'];
				}
			}
		}

		// Iblock type (needed for admin page)
		$iblock = static::getList([$iblockId])[$iblockId] ?? null;
		$iblockTypeId = $iblock['IBLOCK_TYPE_ID'] ?? null;

		$url = '/bitrix/admin/iblock_element_edit.php?' . http_build_query([
			'IBLOCK_ID' => $iblockId,
			'type' => $iblockTypeId,
			'lang' => LANGUAGE_ID,
			'ID' => $elementId,
			'find_section_section' => $sectionId,
			'WF' => 'Y',
		]);

		return $absolute ? Url::getAbsoluteUrl($url) : $url;
	}

	/**
	 * Get dictionary of elements (ID => item) with admin URL
	 * Only existing elements are included, keys are element IDs
	 * @param int[] $ids
	 * @return array<int, array{ID:int, IBLOCK_ID:int, NAME:string, URL:?string}>
	 * @throws RuntimeException
	 */
	public static function getElementsDictionary(array $ids, bool $absolute = false): array
	{
		if (!static::includeModule()) {
			throw new RuntimeException('No iblock module');
		}

		// Normalize and filter element IDs
		$ids = array_values(array_unique(array_filter(
			array_map(fn($id) => (int)$id, $ids),
			fn(int $id) => $id > 0,
		)));
		if (!$ids) {
			return [];
		}

		$result = [];

		$query = BxElementTable::query()
			->setSelect(['ID', 'IBLOCK_ID', 'NAME'])
			->setFilter(['@ID' => $ids]);

		foreach ($query->fetchAll() as $element) {
			$elementId = (int)$element['ID'];

			$result[$elementId] = [
				'ID' => $elementId,
				'IBLOCK_ID' => (int)$element['IBLOCK_ID'],
				'NAME' => (string)$element['NAME'],
				'URL' => static::getElementAdminUrl($elementId, $absolute),
			];
		}

		return $result;
	}

	/**
	 * Get dictionary of sections (ID => item) with admin URL
	 * Only existing sections are included, keys are section IDs
	 *
	 * Admin page depends on the iblock list mode:
	 *   - `C` (or module option `iblock.combined_list_mode = Y`) - combined list of sections & elements;
	 *   - `S` (or not set) - separate elements list.
	 * @param int[] $ids
	 * @param bool $absolute Return absolute URL (with proto and domain)
	 * @return array<int, array{ID:int, IBLOCK_ID:int, NAME:string, URL:string}>
	 * @throws RuntimeException
	 */
	public static function getSectionsDictionary(array $ids, bool $absolute = false): array
	{
		if (!static::includeModule()) {
			throw new RuntimeException('No iblock module');
		}

		// Normalize and filter section IDs
		$ids = array_values(array_unique(array_filter(
			array_map(fn($id) => (int)$id, $ids),
			fn(int $id) => $id > 0,
		)));
		if (!$ids) {
			return [];
		}

		// Module option is used when the iblock has no own list mode
		static $optionCombined = null;
		if (is_null($optionCombined)) {
			$optionCombined = Option::get('combined_list_mode', moduleId: 'iblock') === 'Y';
		}

		$result = [];

		// Sections with their iblock list mode (join to `b_iblock.LIST_MODE`)
		$query = BxSectionTable::query()
			->setSelect([
				'ID',
				'IBLOCK_ID',
				'NAME',
				'IBLOCK_LIST_MODE' => 'IBLOCK.LIST_MODE',
			])
			->setFilter(['@ID' => $ids])
			->registerRuntimeField(
				'IBLOCK',
				[
					'join_type' => 'LEFT',
					'data_type' => BxIBlockTable::getEntity(),
					'reference' => [
						'=this.IBLOCK_ID' => 'ref.ID',
					],
				]
			);

		foreach ($query->fetchAll() as $section) {
			$sectionId = (int)$section['ID'];
			$iblockId = (int)$section['IBLOCK_ID'];

			// `C` - combined list, `S` - separate list,
			// other (or empty) - module option
			$listMode = mb_strtoupper(trim((string)($section['IBLOCK_LIST_MODE'] ?? '')));
			$combined = match ($listMode) {
				'C' => true,
				'S' => false,
				default => $optionCombined,
			};

			$iblock = static::getList([$iblockId])[$iblockId] ?? null;
			$iblockTypeId = $iblock['IBLOCK_TYPE_ID'] ?? null;

			$adminPage = $combined
				? 'iblock_list_admin.php'
				: 'iblock_element_admin.php';

			$url = '/bitrix/admin/' . $adminPage . '?' . http_build_query([
				'IBLOCK_ID' => $iblockId,
				'type' => $iblockTypeId,
				'lang' => LANGUAGE_ID,
				'find_section_section' => $sectionId,
				'SECTION_ID' => $sectionId,
				'apply_filter' => 'Y',
			]);

			$result[$sectionId] = [
				'ID' => $sectionId,
				'IBLOCK_ID' => $iblockId,
				'NAME' => (string)$section['NAME'],
				'URL' => $absolute ? Url::getAbsoluteUrl($url) : $url,
			];
		}

		return $result;
	}
}
