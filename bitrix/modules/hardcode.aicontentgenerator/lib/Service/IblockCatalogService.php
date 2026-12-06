<?php

namespace Hardcode\AiContentGenerator\Service;

use Bitrix\Catalog\GroupTable;
use Bitrix\Catalog\PriceTable;
use Bitrix\Iblock\IblockTable;
use Bitrix\Iblock\SectionTable;
use Bitrix\Iblock\TypeLanguageTable;
use Bitrix\Main\Loader;
use CCatalogSKU;
use CIBlockElement;
use CIBlockProperty;
use CIBlockPropertyEnum;

class IblockCatalogService
{
    public static function ensureIblock(): void
    {
        if (!Loader::includeModule('iblock')) {
            throw new \RuntimeException('Модуль iblock не установлен');
        }
    }

    public static function getIblocksGroupedByType(): array
    {
        self::ensureIblock();

        $result = [];
        $rs = IblockTable::getList([
            'select' => ['ID', 'NAME', 'IBLOCK_TYPE_ID', 'CODE'],
            'filter' => ['ACTIVE' => 'Y'],
            'order' => ['IBLOCK_TYPE_ID' => 'ASC', 'NAME' => 'ASC'],
        ]);

        while ($row = $rs->fetch()) {
            $typeId = (string)$row['IBLOCK_TYPE_ID'];
            if (!isset($result[$typeId])) {
                $result[$typeId] = [
                    'typeId' => $typeId,
                    'typeName' => self::resolveIblockTypeName($typeId),
                    'iblocks' => [],
                ];
            }
            $result[$typeId]['iblocks'][] = [
                'id' => (int)$row['ID'],
                'name' => (string)$row['NAME'],
                'code' => (string)$row['CODE'],
            ];
        }

        return array_values($result);
    }

    private static function resolveIblockTypeName(string $typeId): string
    {
        if ($typeId === '') {
            return '';
        }

        try {
            $rs = \CIBlockType::GetList(['SORT' => 'ASC'], ['ID' => $typeId]);
            if (is_object($rs)) {
                $type = $rs->Fetch();
                if (is_array($type)) {
                    $name = trim((string)($type['NAME'] ?? $type['~NAME'] ?? ''));
                    if ($name !== '') {
                        return $name;
                    }
                }
            }

            if (class_exists(TypeLanguageTable::class)) {
                $langId = defined('LANGUAGE_ID') ? (string)LANGUAGE_ID : 'ru';
                $row = TypeLanguageTable::getList([
                    'filter' => [
                        '=IBLOCK_TYPE_ID' => $typeId,
                        '=LID' => $langId,
                    ],
                    'select' => ['NAME'],
                    'limit' => 1,
                ])->fetch();

                if (is_array($row) && trim((string)($row['NAME'] ?? '')) !== '') {
                    return trim((string)$row['NAME']);
                }

                $row = TypeLanguageTable::getList([
                    'filter' => ['=IBLOCK_TYPE_ID' => $typeId],
                    'select' => ['NAME'],
                    'limit' => 1,
                ])->fetch();

                if (is_array($row) && trim((string)($row['NAME'] ?? '')) !== '') {
                    return trim((string)$row['NAME']);
                }
            }
        } catch (\Throwable) {
            // fallback to symbolic code below
        }

        return $typeId;
    }

    public static function getSectionsTree(int $iblockId): array
    {
        self::ensureIblock();

        $sections = [];
        $rs = SectionTable::getList([
            'select' => ['ID', 'NAME', 'IBLOCK_SECTION_ID', 'DEPTH_LEVEL', 'LEFT_MARGIN'],
            'filter' => ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y'],
            'order' => ['LEFT_MARGIN' => 'ASC'],
        ]);

        while ($row = $rs->fetch()) {
            $sections[] = [
                'id' => (int)$row['ID'],
                'name' => (string)$row['NAME'],
                'parentId' => (int)($row['IBLOCK_SECTION_ID'] ?? 0),
                'depth' => max(0, (int)$row['DEPTH_LEVEL'] - 1),
            ];
        }

        return $sections;
    }

    /**
     * Расширяет выбранные разделы всеми активными подразделами (nested set).
     */
    public static function expandSectionIds(int $iblockId, array $sectionIds): array
    {
        $sectionIds = array_values(array_unique(array_filter(array_map('intval', $sectionIds))));
        if ($sectionIds === []) {
            return [];
        }

        $selected = SectionTable::getList([
            'select' => ['ID', 'LEFT_MARGIN', 'RIGHT_MARGIN'],
            'filter' => [
                'IBLOCK_ID' => $iblockId,
                'ACTIVE' => 'Y',
                '@ID' => $sectionIds,
            ],
        ]);

        $ranges = [];
        while ($row = $selected->fetch()) {
            $ranges[] = [
                'left' => (int)$row['LEFT_MARGIN'],
                'right' => (int)$row['RIGHT_MARGIN'],
            ];
        }

        if ($ranges === []) {
            return $sectionIds;
        }

        $expanded = $sectionIds;
        $all = SectionTable::getList([
            'select' => ['ID', 'LEFT_MARGIN', 'RIGHT_MARGIN'],
            'filter' => ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y'],
            'order' => ['LEFT_MARGIN' => 'ASC'],
        ]);

        while ($row = $all->fetch()) {
            $left = (int)$row['LEFT_MARGIN'];
            $right = (int)$row['RIGHT_MARGIN'];
            foreach ($ranges as $range) {
                if ($left >= $range['left'] && $right <= $range['right']) {
                    $expanded[] = (int)$row['ID'];
                    break;
                }
            }
        }

        return array_values(array_unique($expanded));
    }

    public static function getProducts(int $iblockId, array $sectionIds, array $filters = []): array
    {
        self::ensureIblock();

        $filter = [
            'IBLOCK_ID' => $iblockId,
            'ACTIVE' => 'Y',
            'ACTIVE_DATE' => 'Y',
            'CHECK_PERMISSIONS' => 'Y',
        ];

        if ($sectionIds !== []) {
            $expandedSectionIds = self::expandSectionIds($iblockId, $sectionIds);
            $filter['SECTION_ID'] = $expandedSectionIds;
            $filter['INCLUDE_SUBSECTIONS'] = 'N';
        }

        if (!empty($filters['name'])) {
            $filter['%NAME'] = $filters['name'];
        }

        $select = ['ID', 'NAME', 'IBLOCK_SECTION_ID'];
        $propertyFilters = $filters['properties'] ?? [];
        foreach ($propertyFilters as $code => $value) {
            $code = trim((string)$code);
            if ($code === '') {
                continue;
            }

            if (is_array($value)) {
                $values = array_values(array_filter(array_map('strval', $value), static fn(string $item): bool => $item !== ''));
                if ($values === []) {
                    continue;
                }
                $filter['PROPERTY_' . $code] = count($values) === 1 ? $values[0] : $values;
            } else {
                $value = trim((string)$value);
                if ($value === '') {
                    continue;
                }
                $filter['%PROPERTY_' . $code] = $value;
            }

            $select[] = 'PROPERTY_' . $code;
        }

        $offerElementIds = self::getCatalogOfferElementIds($iblockId);

        $products = [];
        $rs = CIBlockElement::GetList(
            ['NAME' => 'ASC'],
            $filter,
            false,
            false,
            $select
        );

        while ($item = $rs->GetNext()) {
            $elementId = (int)$item['ID'];
            if ($offerElementIds !== [] && isset($offerElementIds[$elementId])) {
                continue;
            }

            $products[] = [
                'id' => $elementId,
                'name' => (string)$item['NAME'],
                'iblockId' => $iblockId,
                'sectionId' => (int)($item['IBLOCK_SECTION_ID'] ?? 0),
            ];
        }

        return $products;
    }

    /**
     * Минимальная базовая цена товара: без SKU — цена самого товара, с SKU — минимум по предложениям.
     *
     * @return array{price: ?float, currency: string, formatted: string}
     */
    public static function getElementPrice(int $iblockId, int $elementId): array
    {
        $empty = ['price' => null, 'currency' => '', 'formatted' => ''];

        if ($elementId <= 0 || $iblockId <= 0 || !Loader::includeModule('catalog')) {
            return $empty;
        }

        $priceTypeId = self::getBasePriceTypeId();
        if ($priceTypeId <= 0) {
            return $empty;
        }

        $productIds = self::getElementPriceProductIds($iblockId, $elementId);
        if ($productIds === []) {
            return $empty;
        }

        $minPrice = null;
        $currency = '';

        foreach ($productIds as $productId) {
            $row = self::getBasePriceRow($productId, $priceTypeId);
            if ($row === null) {
                continue;
            }
            if ($minPrice === null || $row['PRICE'] < $minPrice) {
                $minPrice = $row['PRICE'];
                $currency = $row['CURRENCY'];
            }
        }

        if ($minPrice === null) {
            return $empty;
        }

        return [
            'price' => $minPrice,
            'currency' => $currency,
            'formatted' => self::formatPrice($minPrice, $currency),
        ];
    }

    /**
     * @return int[]
     */
    private static function getElementPriceProductIds(int $iblockId, int $elementId): array
    {
        if (!Loader::includeModule('catalog')) {
            return [$elementId];
        }

        $offerIblockId = (int)(\CIBlockPriceTools::GetOffersIBlock($iblockId)[0] ?? 0);
        if ($offerIblockId <= 0) {
            return [$elementId];
        }

        $offers = CCatalogSKU::getOffersList(
            $elementId,
            $iblockId,
            ['ACTIVE' => 'Y'],
            ['ID']
        );

        $offerIds = [];
        if (!empty($offers[$elementId]) && is_array($offers[$elementId])) {
            $offerIds = array_map('intval', array_keys($offers[$elementId]));
        }

        if ($offerIds !== []) {
            return $offerIds;
        }

        return [$elementId];
    }

    /**
     * @return array{PRICE: float, CURRENCY: string}|null
     */
    private static function getBasePriceRow(int $productId, int $priceTypeId): ?array
    {
        $row = PriceTable::getList([
            'filter' => [
                '=PRODUCT_ID' => $productId,
                '=CATALOG_GROUP_ID' => $priceTypeId,
            ],
            'select' => ['PRICE', 'CURRENCY'],
            'order' => ['PRICE' => 'ASC'],
            'limit' => 1,
        ])->fetch();

        if (!$row) {
            return null;
        }

        return [
            'PRICE' => (float)$row['PRICE'],
            'CURRENCY' => (string)$row['CURRENCY'],
        ];
    }

    private static function getBasePriceTypeId(): int
    {
        static $priceTypeId = null;
        if ($priceTypeId !== null) {
            return $priceTypeId;
        }

        $group = GroupTable::getList([
            'filter' => ['=BASE' => 'Y'],
            'select' => ['ID'],
            'limit' => 1,
        ])->fetch();

        $priceTypeId = $group ? (int)$group['ID'] : 1;

        return $priceTypeId;
    }

    private static function formatPrice(float $price, string $currency): string
    {
        if ($currency !== '' && Loader::includeModule('currency')) {
            return trim(strip_tags((string)\CCurrencyLang::CurrencyFormat($price, $currency, true)));
        }

        $decimals = fmod($price, 1.0) === 0.0 ? 0 : 2;
        $formatted = number_format($price, $decimals, '.', ' ');

        return $currency !== '' ? $formatted . ' ' . $currency : $formatted;
    }

    /**
     * ID элементов-торговых предложений (SKU), их не показываем в списке товаров.
     */
    private static function getCatalogOfferElementIds(int $iblockId): array
    {
        if (!Loader::includeModule('catalog')) {
            return [];
        }

        $offerIblockId = (int)\CIBlockPriceTools::GetOffersIBlock($iblockId)[0];
        if ($offerIblockId <= 0) {
            return [];
        }

        $ids = [];
        $rs = CIBlockElement::GetList(
            ['ID' => 'ASC'],
            [
                'IBLOCK_ID' => $offerIblockId,
                'ACTIVE' => 'Y',
                'CHECK_PERMISSIONS' => 'Y',
            ],
            false,
            false,
            ['ID']
        );

        while ($item = $rs->GetNext()) {
            $ids[(int)$item['ID']] = true;
        }

        return $ids;
    }

    public static function getElementFieldsAndProperties(int $iblockId): array
    {
        self::ensureIblock();

        $fields = [
            ['id' => 'NAME', 'label' => 'Название товара', 'kind' => 'field', 'promptVar' => 'NAME'],
            ['id' => 'PREVIEW_TEXT', 'label' => 'Анонс', 'kind' => 'field', 'promptVar' => 'PREVIEW_TEXT'],
            ['id' => 'DETAIL_TEXT', 'label' => 'Детальное описание', 'kind' => 'field', 'promptVar' => 'DETAIL_TEXT'],
            ['id' => 'IPROPERTY_TEMPLATES_ELEMENT_META_TITLE', 'label' => 'Meta Title', 'kind' => 'seo', 'promptVar' => 'META_TITLE'],
            ['id' => 'IPROPERTY_TEMPLATES_ELEMENT_META_DESCRIPTION', 'label' => 'Meta Description', 'kind' => 'seo', 'promptVar' => 'META_DESCRIPTION'],
            ['id' => 'IPROPERTY_TEMPLATES_ELEMENT_META_KEYWORDS', 'label' => 'Meta Keywords', 'kind' => 'seo', 'promptVar' => 'META_KEYWORDS'],
        ];

        $properties = [];
        $rs = CIBlockProperty::GetList(['SORT' => 'ASC', 'NAME' => 'ASC'], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y']);
        while ($prop = $rs->Fetch()) {
            $code = trim((string)$prop['CODE']);
            if ($code === '') {
                continue;
            }
            $properties[] = [
                'id' => 'PROPERTY_' . $code,
                'label' => (string)$prop['NAME'],
                'kind' => 'property',
                'promptVar' => $code,
                'propertyType' => (string)$prop['PROPERTY_TYPE'],
                'userType' => (string)($prop['USER_TYPE'] ?? ''),
                'isDirectory' => (string)$prop['PROPERTY_TYPE'] === 'S'
                    && strtolower(trim((string)($prop['USER_TYPE'] ?? ''))) === 'directory',
                'propertyCode' => strtoupper($code),
            ];
        }

        return array_merge($fields, $properties);
    }

    public static function getFilterableProperties(int $iblockId): array
    {
        self::ensureIblock();

        $items = [];
        $rs = CIBlockProperty::GetList(['SORT' => 'ASC', 'NAME' => 'ASC'], [
            'IBLOCK_ID' => $iblockId,
            'ACTIVE' => 'Y',
            'FILTRABLE' => 'Y',
        ]);

        while ($prop = $rs->Fetch()) {
            $type = (string)$prop['PROPERTY_TYPE'];
            $code = trim((string)$prop['CODE']);
            if ($code === '' || in_array($type, ['F', 'G'], true)) {
                continue;
            }
            $filterMeta = self::getPropertyFilterMeta($prop, $iblockId);
            $items[] = array_merge([
                'id' => 'property_' . $code,
                'label' => (string)$prop['NAME'],
                'code' => $code,
                'propertyType' => $type,
                'multiple' => ($prop['MULTIPLE'] ?? 'N') === 'Y',
            ], $filterMeta);
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $prop
     * @return array{filterKind: string, values: array<int, array{id: string, label: string, xmlId: string}>}
     */
    private static function getPropertyFilterMeta(array $prop, int $iblockId): array
    {
        $type = (string)$prop['PROPERTY_TYPE'];
        $userType = (string)($prop['USER_TYPE'] ?? '');

        if ($type === 'L') {
            $values = self::getListPropertyValues((int)$prop['ID']);
            if ($values !== []) {
                return ['filterKind' => 'list', 'values' => $values];
            }
        }

        if ($type === 'S' && $userType === 'directory') {
            $values = self::getDirectoryPropertyValues($prop, $iblockId);
            if ($values !== []) {
                return ['filterKind' => 'directory', 'values' => $values];
            }
        }

        return ['filterKind' => 'text', 'values' => []];
    }

    /**
     * @return array<int, array{id: string, label: string, xmlId: string}>
     */
    private static function getListPropertyValues(int $propertyId): array
    {
        $values = [];
        $rs = CIBlockPropertyEnum::GetList(
            ['SORT' => 'ASC', 'VALUE' => 'ASC'],
            ['PROPERTY_ID' => $propertyId]
        );

        while ($row = $rs->Fetch()) {
            $values[] = [
                'id' => (string)$row['ID'],
                'label' => (string)$row['VALUE'],
                'xmlId' => (string)($row['XML_ID'] ?? ''),
            ];
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $prop
     * @return array<int, array{id: string, label: string, xmlId: string}>
     */
    private static function getDirectoryPropertyValues(array $prop, int $iblockId): array
    {
        if (!Loader::includeModule('highloadblock')) {
            return [];
        }

        $tableName = DirectoryLabelService::getTableNameFromProperty($prop);
        if ($tableName === '') {
            return [];
        }

        $propertyCode = strtoupper(trim((string)($prop['CODE'] ?? '')));
        $labelMap = DirectoryLabelService::getLabelFieldMap($iblockId);
        $fields = DirectoryLabelService::getHighloadStringFields($tableName);
        $availableIds = array_column($fields, 'id');
        $savedField = strtoupper(trim((string)($labelMap[$propertyCode] ?? '')));
        $labelField = in_array($savedField, $availableIds, true)
            ? $savedField
            : DirectoryLabelService::pickDefaultLabelField($fields);

        if ($labelField === '' || !in_array($labelField, $availableIds, true)) {
            return [];
        }

        $hlblock = \Bitrix\Highloadblock\HighloadBlockTable::getList([
            'filter' => ['=TABLE_NAME' => $tableName],
            'limit' => 1,
        ])->fetch();

        if (!$hlblock) {
            return [];
        }

        $entity = \Bitrix\Highloadblock\HighloadBlockTable::compileEntity($hlblock);
        $dataClass = $entity->getDataClass();
        $select = ['ID', 'UF_XML_ID', $labelField];

        $rs = $dataClass::getList([
            'select' => $select,
            'order' => [$labelField => 'ASC'],
        ]);

        $values = [];
        while ($row = $rs->fetch()) {
            $xmlId = trim((string)($row['UF_XML_ID'] ?? ''));
            if ($xmlId === '') {
                continue;
            }
            $values[] = [
                'id' => $xmlId,
                'label' => trim((string)($row[$labelField] ?? $xmlId)) ?: $xmlId,
                'xmlId' => $xmlId,
            ];
        }

        return $values;
    }

    /**
     * @param mixed $settings
     * @return array<string, mixed>
     */
    private static function normalizeUserTypeSettings($settings): array
    {
        if (is_array($settings)) {
            return $settings;
        }

        if (is_string($settings) && $settings !== '') {
            return \Hardcode\AiContentGenerator\Helper\BitrixSerializedData::toArray($settings);
        }

        return [];
    }

    public static function getGenerationTargetOptions(int $iblockId): array
    {
        self::ensureIblock();

        $fields = [
            ['id' => 'NAME', 'label' => 'Название товара', 'kind' => 'field', 'promptVar' => 'NAME'],
            ['id' => 'PREVIEW_TEXT', 'label' => 'Анонс', 'kind' => 'field', 'promptVar' => 'PREVIEW_TEXT'],
            ['id' => 'DETAIL_TEXT', 'label' => 'Детальное описание', 'kind' => 'field', 'promptVar' => 'DETAIL_TEXT'],
            ['id' => 'IPROPERTY_TEMPLATES_ELEMENT_META_TITLE', 'label' => 'Meta Title', 'kind' => 'seo', 'promptVar' => 'META_TITLE'],
            ['id' => 'IPROPERTY_TEMPLATES_ELEMENT_META_DESCRIPTION', 'label' => 'Meta Description', 'kind' => 'seo', 'promptVar' => 'META_DESCRIPTION'],
            ['id' => 'IPROPERTY_TEMPLATES_ELEMENT_META_KEYWORDS', 'label' => 'Meta Keywords', 'kind' => 'seo', 'promptVar' => 'META_KEYWORDS'],
        ];

        $properties = [];
        $rs = CIBlockProperty::GetList(['SORT' => 'ASC', 'NAME' => 'ASC'], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y']);
        while ($prop = $rs->Fetch()) {
            if (!self::isTextLikeProperty($prop)) {
                continue;
            }
            $code = trim((string)$prop['CODE']);
            if ($code === '') {
                continue;
            }
            $properties[] = [
                'id' => 'PROPERTY_' . $code,
                'label' => self::formatGenerationTargetPropertyLabel($prop),
                'kind' => 'property',
                'promptVar' => $code,
                'propertyType' => (string)$prop['PROPERTY_TYPE'],
                'userType' => (string)($prop['USER_TYPE'] ?? ''),
            ];
        }

        return array_merge($fields, $properties);
    }

    /**
     * @param array<string, mixed> $prop
     */
    private static function formatGenerationTargetPropertyLabel(array $prop): string
    {
        $label = (string)$prop['NAME'];
        $userType = strtolower(trim((string)($prop['USER_TYPE'] ?? '')));

        if ($userType === 'html') {
            return $label . ' (HTML/текст)';
        }

        if (in_array($userType, ['text', 'textarea', 'sasdtextarea'], true) || (int)($prop['ROW_COUNT'] ?? 1) > 1) {
            return $label . ' (текст)';
        }

        return $label;
    }

    /**
     * Свойства типа «строка», «текст» или «HTML/текст».
     *
     * @param array<string, mixed> $prop
     */
    private static function isTextLikeProperty(array $prop): bool
    {
        if ((string)$prop['PROPERTY_TYPE'] !== 'S') {
            return false;
        }

        $userType = strtolower(trim((string)($prop['USER_TYPE'] ?? '')));

        static $excludedUserTypes = [
            'directory',
            'date',
            'datetime',
            'userid',
            'employee',
            'map_yandex',
            'map_google',
            'elementxmlid',
            'topicid',
            'fileman',
            'sequence',
            'eautocomplete',
            'elist',
            'sku',
            'money',
        ];

        if ($userType !== '' && in_array($userType, $excludedUserTypes, true)) {
            return false;
        }

        static $textUserTypes = [
            '',
            'html',
            'text',
            'textarea',
            'sasdtextarea',
        ];

        if (in_array($userType, $textUserTypes, true)) {
            return true;
        }

        // Многострочное свойство без user type — «Текст» в настройках инфоблока.
        return (int)($prop['ROW_COUNT'] ?? 1) > 1;
    }

    public static function getElementPublicUrl(int $iblockId, int $elementId): string
    {
        self::ensureIblock();

        $rs = CIBlockElement::GetList(
            [],
            ['ID' => $elementId, 'IBLOCK_ID' => $iblockId],
            false,
            false,
            ['ID', 'IBLOCK_ID', 'DETAIL_PAGE_URL']
        );

        $element = $rs->GetNext();
        if (!$element || empty($element['DETAIL_PAGE_URL'])) {
            return '';
        }

        $path = (string)$element['DETAIL_PAGE_URL'];
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $serverName = self::resolveSiteServerName($iblockId);
        if ($serverName === '') {
            return '';
        }

        $protocol = (string)\Bitrix\Main\Config\Option::get('main', 'server_protocol', 'https');
        if ($protocol === '') {
            $protocol = 'https';
        }

        return $protocol . '://' . $serverName . $path;
    }

    public static function getElementAdminUrl(int $iblockId, int $elementId): string
    {
        if ($iblockId <= 0 || $elementId <= 0) {
            return '';
        }

        self::ensureIblock();

        $iblock = \CIBlock::GetByID($iblockId)->Fetch();
        if (!$iblock) {
            return '';
        }

        $lang = defined('LANGUAGE_ID') ? LANGUAGE_ID : 'ru';
        $type = (string)($iblock['IBLOCK_TYPE_ID'] ?? '');
        $query = [
            'IBLOCK_ID' => $iblockId,
            'type' => $type,
            'ID' => $elementId,
            'lang' => $lang,
            'find_section_section' => -1,
            'WF' => 'Y',
        ];

        if (Loader::includeModule('catalog')) {
            $productIblock = CCatalogSKU::GetInfoByProductIBlock($iblockId);
            if (is_array($productIblock)) {
                $query['type'] = 'catalog';

                return '/bitrix/admin/cat_product_edit.php?' . http_build_query($query);
            }
        }

        return '/bitrix/admin/iblock_element_edit.php?' . http_build_query($query);
    }

    private static function resolveSiteServerName(int $iblockId): string
    {
        $iblock = \CIBlock::GetByID($iblockId)->Fetch();
        $siteId = $iblock['LID'] ?? '';
        if (is_array($siteId)) {
            $siteId = (string)($siteId[0] ?? '');
        }

        if ($siteId === '' && defined('SITE_ID')) {
            $siteId = (string)SITE_ID;
        }

        if ($siteId === '') {
            return (string)\Bitrix\Main\Config\Option::get('main', 'server_name', '');
        }

        $site = \CSite::GetByID($siteId)->Fetch();

        return trim((string)($site['SERVER_NAME'] ?? ''));
    }
}
