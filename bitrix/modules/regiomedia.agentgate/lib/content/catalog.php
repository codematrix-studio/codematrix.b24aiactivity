<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Loader;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\ToolError;

/**
 * Каталог глазами агента: цены, остатки, предложения. Только чтение.
 *
 * Цены отдаются такими, какие лежат в базе по типам цен, плюс цена для гостя —
 * её же считает корзина для неавторизованного покупателя. Если сайт считает
 * персональные цены своим кодом при выводе (так бывает в B2B), агент об этом
 * предупреждён: в базе их нет.
 */
final class Catalog
{
    private const GUEST_GROUP = 2;

    public static function available(): bool
    {
        return Loader::includeModule('iblock') && Loader::includeModule('catalog');
    }

    /** Типы цен: номер, код, название, базовый ли. */
    public static function priceTypes(): array
    {
        $types = [];
        foreach (\Bitrix\Catalog\GroupTable::getList(['select' => ['ID', 'NAME', 'BASE', 'SORT'], 'order' => ['SORT' => 'ASC', 'ID' => 'ASC']])->fetchAll() as $row) {
            $types[(int) $row['ID']] = ['id' => (int) $row['ID'], 'code' => (string) $row['NAME'], 'base' => $row['BASE'] === 'Y'];
        }
        $names = \Bitrix\Catalog\GroupLangTable::getList(['select' => ['CATALOG_GROUP_ID', 'NAME'], 'filter' => ['=LANG' => 'ru']])->fetchAll();
        foreach ($names as $row) {
            if (isset($types[(int) $row['CATALOG_GROUP_ID']]) && $row['NAME'] !== '') {
                $types[(int) $row['CATALOG_GROUP_ID']]['name'] = (string) $row['NAME'];
            }
        }
        return $types;
    }

    /**
     * Товар целиком: цены по типам, цена для гостя, остатки по складам, предложения.
     *
     * @param int[] $iblocks типы контента, доступные ключу
     */
    public static function product(int $id, array $iblocks, bool $withCost): array
    {
        $element = \Bitrix\Iblock\ElementTable::getList(['select' => ['ID', 'IBLOCK_ID', 'NAME', 'ACTIVE', 'IBLOCK_SECTION_ID'], 'filter' => ['=ID' => $id]])->fetch();
        if (!$element) {
            throw new ToolError('Товара № ' . $id . ' нет.');
        }
        $parent = \CCatalogSku::GetProductInfo($id);
        if (is_array($parent)) {
            throw new ToolError('№ ' . $id . ' — торговое предложение товара № ' . (int) $parent['ID'] . '. Запросите товар: предложения придут вместе с ним.');
        }
        if (!in_array((int) $element['IBLOCK_ID'], $iblocks, true)) {
            throw new ToolError('Товара № ' . $id . ' нет среди доступных этому ключу.', true);
        }
        $product = \Bitrix\Catalog\ProductTable::getList(['select' => ['ID', 'TYPE', 'AVAILABLE', 'QUANTITY', 'QUANTITY_TRACE', 'CAN_BUY_ZERO', 'PURCHASING_PRICE', 'PURCHASING_CURRENCY', 'MEASURE'], 'filter' => ['=ID' => $id]])->fetch();
        if (!$product) {
            throw new ToolError('№ ' . $id . ' не товар каталога: у него нет цен и остатков.');
        }
        $types = self::priceTypes();
        $stores = self::stores();
        $result = [
            'product_id' => $id,
            'iblock_id' => (int) $element['IBLOCK_ID'],
            'name' => (string) $element['NAME'],
            'active' => $element['ACTIVE'] === 'Y',
            'kind' => (int) $product['TYPE'] === \Bitrix\Catalog\ProductTable::TYPE_SKU ? 'товар с предложениями' : 'простой товар',
        ];
        if ((int) $product['TYPE'] === \Bitrix\Catalog\ProductTable::TYPE_SKU) {
            $offers = [];
            $list = \CCatalogSku::getOffersList([$id], 0, [], ['ID', 'NAME', 'ACTIVE'], []);
            foreach (array_slice($list[$id] ?? [], 0, 100, true) as $offer) {
                $offers[] = ['offer_id' => (int) $offer['ID'], 'name' => (string) $offer['NAME'], 'active' => ($offer['ACTIVE'] ?? 'Y') === 'Y'] + self::stock((int) $offer['ID'], $types, $stores, $withCost);
            }
            $result['available'] = $product['AVAILABLE'] === 'Y';
            $result['offers'] = $offers;
            $prices = array_filter(array_column($offers, 'guest_price'));
            $result['guest_price_from'] = $prices ? min($prices) : null;
        } else {
            $result += self::stock($id, $types, $stores, $withCost);
        }
        $hidden = ShopConfig::hiddenProperty();
        if ($hidden !== null) {
            $result['hidden_from_storefront'] = (bool) \CIBlockElement::GetList([], ['ID' => $id, 'PROPERTY_' . $hidden['property'] => $hidden['value'], 'CHECK_PERMISSIONS' => 'N'], []);
        }
        $result['price_note'] = 'Цены — как в базе, только типы, открытые агенту владельцем, с его подписями (label); guest_price — что заплатит неавторизованный покупатель с учётом скидок. Цены с подписью «не публиковать» используйте только для выводов. Если сайт считает персональные цены своим кодом при выводе (бывает в B2B), их здесь нет.';
        $result['stock_note'] = 'stock — остаток на складе (например, из 1С); can_buy — можно ли купить на сайте. Бывает, что сайт продаёт и без остатка — тогда это «под заказ», а не «нет в продаже».';
        return $result;
    }

    /**
     * Поиск товаров с фильтрами. Цена — базовая, остаток — доступное количество.
     *
     * @param int[] $iblocks
     */
    public static function find(array $iblocks, array $filter, int $limit, int $page, bool $withCost = false): array
    {
        $iblockId = (int) ($filter['iblock_id'] ?? 0);
        if ($iblockId > 0) {
            if (!in_array($iblockId, $iblocks, true)) {
                throw new ToolError('Типа контента № ' . $iblockId . ' нет среди доступных этому ключу.', true);
            }
            $iblocks = [$iblockId];
        }
        $iblocks = self::productIblocks($iblocks);
        if (!$iblocks) {
            throw new ToolError('Среди доступных ключу типов контента нет торгового каталога.');
        }
        $base = self::basePriceType();
        // базовая цена — только если её тип разрешено показывать (настройки магазина для агентов)
        $priceHidden = $base > 0 && !ShopConfig::visible($base, $withCost);
        if ($priceHidden) {
            if (isset($filter['price_min']) || isset($filter['price_max']) || ($filter['sort'] ?? '') === 'price') {
                throw new ToolError('Базовый тип цены скрыт от агентов в настройках магазина: отбирать и сортировать по нему нельзя.', true);
            }
            $base = 0;
        }
        $where = ['IBLOCK_ID' => $iblocks, 'CHECK_PERMISSIONS' => 'N'];
        if (isset($filter['active'])) {
            $where['ACTIVE'] = $filter['active'] ? 'Y' : 'N';
        }
        if (!empty($filter['section_id'])) {
            $where['SECTION_ID'] = (int) $filter['section_id'];
            $where['INCLUDE_SUBSECTIONS'] = 'Y';
        }
        if (!empty($filter['query'])) {
            $where['%NAME'] = (string) $filter['query'];
        }
        $where += ShopConfig::visibleFilter();
        // склад: у простых товаров — их остаток, у товаров с предложениями — есть ли что купить
        $simple = [\Bitrix\Catalog\ProductTable::TYPE_PRODUCT, \Bitrix\Catalog\ProductTable::TYPE_SET];
        $stock = (string) ($filter['stock'] ?? 'any');
        if ($stock === 'none') {
            $where[] = ['LOGIC' => 'OR', ['TYPE' => $simple, '<=QUANTITY' => 0], ['TYPE' => \Bitrix\Catalog\ProductTable::TYPE_SKU, 'AVAILABLE' => 'N']];
        } elseif ($stock === 'in') {
            $where[] = ['LOGIC' => 'OR', ['TYPE' => $simple, '>QUANTITY' => 0], ['TYPE' => \Bitrix\Catalog\ProductTable::TYPE_SKU, 'AVAILABLE' => 'Y']];
        } elseif ($stock === 'low') {
            $where['TYPE'] = $simple;
            $where['<=QUANTITY'] = max(1, (int) ($filter['low_threshold'] ?? 3));
            $where['>QUANTITY'] = 0;
        }
        if (isset($filter['can_buy'])) {
            $where['AVAILABLE'] = $filter['can_buy'] ? 'Y' : 'N';
        }
        if ($base > 0 && isset($filter['price_min'])) {
            $where['>=PRICE_' . $base] = (float) $filter['price_min'];
        }
        if ($base > 0 && isset($filter['price_max'])) {
            $where['<=PRICE_' . $base] = (float) $filter['price_max'];
        }
        $sortField = ['price' => $base > 0 ? 'PRICE_' . $base : 'ID', 'quantity' => 'QUANTITY', 'name' => 'NAME', 'changed' => 'TIMESTAMP_X'][(string) ($filter['sort'] ?? 'changed')] ?? 'TIMESTAMP_X';
        $order = [$sortField => ($filter['order'] ?? '') === 'asc' ? 'ASC' : 'DESC', 'ID' => 'DESC'];
        $select = ['ID', 'IBLOCK_ID', 'NAME', 'ACTIVE', 'IBLOCK_SECTION_ID', 'AVAILABLE', 'QUANTITY', 'TYPE', 'DETAIL_PAGE_URL'];
        if ($base > 0) {
            $select[] = 'PRICE_' . $base;
            $select[] = 'CURRENCY_' . $base;
        }
        $rows = \CIBlockElement::GetList($order, $where, false, ['nPageSize' => $limit, 'iNumPage' => $page, 'checkOutOfRange' => true], $select);
        $items = [];
        $raw = [];
        while ($row = $rows->GetNext()) {
            $raw[] = $row;
        }
        $quantities = self::quantities(array_column(array_map(static fn($r) => ['id' => (int) $r['ID'], 'type' => (int) $r['TYPE'], 'quantity' => (float) $r['QUANTITY']], $raw), null, 'id'));
        foreach ($raw as $row) {
            $items[] = [
                'product_id' => (int) $row['ID'],
                'name' => (string) $row['~NAME'],
                'active' => $row['ACTIVE'] === 'Y',
                'can_buy' => $row['AVAILABLE'] === 'Y',
                'stock' => $quantities[(int) $row['ID']] ?? (float) $row['QUANTITY'],
                'base_price' => $base > 0 && $row['PRICE_' . $base] !== null ? (float) $row['PRICE_' . $base] : null,
                'currency' => $base > 0 ? (string) $row['CURRENCY_' . $base] : '',
                'with_offers' => (int) $row['TYPE'] === \Bitrix\Catalog\ProductTable::TYPE_SKU,
                'url' => (string) $row['~DETAIL_PAGE_URL'],
            ];
        }
        return [
            'items' => $items,
            'total' => (int) $rows->NavRecordCount,
            'page' => $page,
            'pages' => (int) $rows->NavPageCount,
            'note' => ($priceHidden ? 'Базовая цена скрыта от агентов в настройках магазина, base_price не показывается. ' : 'base_price — базовый тип цены (у товара с предложениями — наименьшая из них); ') . 'stock — остаток на складе, у товара с предложениями — сумма остатков его активных предложений; can_buy — можно ли купить на сайте. Подробно — catalog_product.',
        ];
    }

    /**
     * Карточки с пробелами: без цены, картинки, описания, раздела; активные без
     * остатка; с ценой ноль. Считает по всему каталогу, примеры — первые.
     *
     * @param int[] $iblocks
     */
    public static function audit(array $iblocks, int $examples = 5): array
    {
        $iblocks = self::productIblocks($iblocks);
        if (!$iblocks) {
            throw new ToolError('Среди доступных ключу типов контента нет торгового каталога.');
        }
        $base = self::basePriceType();
        $checks = [
            'no_price' => ['Нет базовой цены (у простых товаров)', ['TYPE' => [\Bitrix\Catalog\ProductTable::TYPE_PRODUCT, \Bitrix\Catalog\ProductTable::TYPE_SET], 'PRICE_' . $base => false]],
            'zero_price' => ['Базовая цена — ноль', ['PRICE_' . $base => 0]],
            'no_picture' => ['Нет ни картинки анонса, ни детальной', ['PREVIEW_PICTURE' => false, 'DETAIL_PICTURE' => false]],
            'no_text' => ['Нет описания', ['DETAIL_TEXT' => false]],
            'no_section' => ['Не привязан к разделу', ['SECTION_ID' => false]],
            'not_available' => ['Активен, но купить на сайте нельзя', ['AVAILABLE' => 'N']],
            'no_stock_buyable' => ['Нет на складе, но продаётся под заказ (для сведения)', ['TYPE' => [\Bitrix\Catalog\ProductTable::TYPE_PRODUCT, \Bitrix\Catalog\ProductTable::TYPE_SET], '<=QUANTITY' => 0, 'AVAILABLE' => 'Y']],
        ];
        $report = [];
        foreach ($checks as $code => [$title, $extra]) {
            if ($base <= 0 && strpos((string) array_key_first($extra), 'PRICE_') === 0) {
                continue;
            }
            $where = ['IBLOCK_ID' => $iblocks, 'ACTIVE' => 'Y', 'CHECK_PERMISSIONS' => 'N'] + $extra + ShopConfig::visibleFilter();
            $count = (int) \CIBlockElement::GetList([], $where, []);
            $list = [];
            if ($count > 0) {
                $rows = \CIBlockElement::GetList(['ID' => 'DESC'], $where, false, ['nTopCount' => $examples], ['ID', 'IBLOCK_ID', 'NAME']);
                while ($row = $rows->Fetch()) {
                    $list[] = ['product_id' => (int) $row['ID'], 'name' => (string) $row['NAME']];
                }
            }
            $report[] = ['check' => $code, 'title' => $title, 'count' => $count, 'examples' => $list];
        }
        $report[] = self::brokenSections($iblocks, $examples);
        $total = (int) \CIBlockElement::GetList([], ['IBLOCK_ID' => $iblocks, 'ACTIVE' => 'Y', 'CHECK_PERMISSIONS' => 'N'] + ShopConfig::visibleFilter(), []);
        return ['active_products' => $total, 'checks' => $report, 'note' => 'Считаются только активные товары. Описание и картинки можно поправить через content_check и content_update, если ключу разрешено; цены и остатки шлюз не меняет.'];
    }

    // ---------- служебное ----------

    /** Активные товары, чей основной раздел удалён или выключен: на сайте их не видно. */
    private static function brokenSections(array $iblocks, int $examples): array
    {
        $connection = \Bitrix\Main\Application::getConnection();
        $ids = implode(',', array_map('intval', $iblocks));
        $sql = "FROM b_iblock_element e LEFT JOIN b_iblock_section s ON s.ID = e.IBLOCK_SECTION_ID"
            . " WHERE e.IBLOCK_ID IN ({$ids}) AND e.ACTIVE = 'Y' AND e.IBLOCK_SECTION_ID IS NOT NULL AND e.IBLOCK_SECTION_ID > 0"
            . " AND (s.ID IS NULL OR s.ACTIVE = 'N' OR s.GLOBAL_ACTIVE = 'N')";
        $count = (int) ($connection->query('SELECT COUNT(*) C ' . $sql)->fetch()['C'] ?? 0);
        $list = [];
        if ($count > 0) {
            foreach ($connection->query('SELECT e.ID, e.NAME, e.IBLOCK_SECTION_ID, s.ID AS SID ' . $sql . ' ORDER BY e.ID DESC LIMIT ' . (int) $examples)->fetchAll() as $row) {
                $list[] = ['product_id' => (int) $row['ID'], 'name' => (string) $row['NAME'], 'section' => (int) $row['IBLOCK_SECTION_ID'] . ($row['SID'] === null ? ' (раздела нет)' : ' (раздел выключен)')];
            }
        }
        return ['check' => 'broken_section', 'title' => 'Раздел товара удалён или выключен — на сайте товар не виден', 'count' => $count, 'examples' => $list];
    }

    /**
     * Остаток товаров: у товара с предложениями — сумма остатков активных предложений.
     *
     * @param array<int, array{type:int, quantity:float}> $products номер => тип и свой остаток
     * @return array<int, float>
     */
    public static function quantities(array $products): array
    {
        $result = [];
        $skus = [];
        foreach ($products as $id => $product) {
            if ((int) $product['type'] === \Bitrix\Catalog\ProductTable::TYPE_SKU) {
                $skus[] = (int) $id;
                $result[(int) $id] = 0.0;
            } else {
                $result[(int) $id] = (float) $product['quantity'];
            }
        }
        foreach (array_chunk($skus, 200) as $chunk) {
            $offers = \CCatalogSku::getOffersList($chunk, 0, ['=ACTIVE' => 'Y'], ['ID'], []);
            $offerToParent = [];
            foreach ((array) $offers as $parentId => $list) {
                foreach ($list as $offer) {
                    $offerToParent[(int) $offer['ID']] = (int) $parentId;
                }
            }
            foreach (array_chunk(array_keys($offerToParent), 500) as $ids) {
                foreach (\Bitrix\Catalog\ProductTable::getList(['select' => ['ID', 'QUANTITY'], 'filter' => ['@ID' => $ids]])->fetchAll() as $row) {
                    $result[$offerToParent[(int) $row['ID']]] += max(0.0, (float) $row['QUANTITY']);
                }
            }
        }
        return $result;
    }

    /** Предложения → их товары; номер, не являющийся предложением, остаётся собой. @return array<int, int> */
    public static function parents(array $ids): array
    {
        $map = [];
        $list = $ids ? \CCatalogSku::getProductList($ids) : [];
        foreach ($ids as $id) {
            $map[(int) $id] = is_array($list) && isset($list[$id]['ID']) ? (int) $list[$id]['ID'] : (int) $id;
        }
        return $map;
    }

    /** Только инфоблоки товаров (не предложений) из доступных. @return int[] */
    public static function productIblocks(array $iblocks): array
    {
        $catalogs = [];
        foreach (\Bitrix\Catalog\CatalogIblockTable::getList(['select' => ['IBLOCK_ID', 'PRODUCT_IBLOCK_ID']])->fetchAll() as $row) {
            if ((int) $row['PRODUCT_IBLOCK_ID'] === 0) {
                $catalogs[] = (int) $row['IBLOCK_ID'];
            }
        }
        return array_values(array_intersect($iblocks, $catalogs));
    }

    private static function basePriceType(): int
    {
        $row = \Bitrix\Catalog\GroupTable::getList(['select' => ['ID'], 'filter' => ['=BASE' => 'Y'], 'limit' => 1])->fetch();
        return (int) ($row['ID'] ?? 0);
    }

    /** @return array<int, string> склады: номер => название */
    private static function stores(): array
    {
        $stores = [];
        foreach (\Bitrix\Catalog\StoreTable::getList(['select' => ['ID', 'TITLE', 'ACTIVE']])->fetchAll() as $row) {
            $stores[(int) $row['ID']] = (string) $row['TITLE'] . ($row['ACTIVE'] === 'Y' ? '' : ' (выключен)');
        }
        return $stores;
    }

    /** Цены, цена для гостя, остатки одной позиции. */
    private static function stock(int $id, array $types, array $stores, bool $withCost): array
    {
        $product = \Bitrix\Catalog\ProductTable::getList(['select' => ['AVAILABLE', 'QUANTITY', 'QUANTITY_TRACE', 'CAN_BUY_ZERO', 'PURCHASING_PRICE', 'PURCHASING_CURRENCY'], 'filter' => ['=ID' => $id]])->fetch() ?: [];
        $prices = [];
        $roles = ShopConfig::priceRoles();
        foreach (\Bitrix\Catalog\PriceTable::getList(['select' => ['CATALOG_GROUP_ID', 'PRICE', 'CURRENCY', 'QUANTITY_FROM', 'QUANTITY_TO'], 'filter' => ['=PRODUCT_ID' => $id]])->fetchAll() as $row) {
            $typeId = (int) $row['CATALOG_GROUP_ID'];
            $role = $roles[$typeId]['role'] ?? ShopConfig::ROLE_HIDE;
            // скрытые типы агенту не показываем; закупочные — только с правом на маржу
            if ($role === ShopConfig::ROLE_HIDE || ($role === ShopConfig::ROLE_COST && !$withCost)) {
                continue;
            }
            $type = $types[$typeId] ?? ['code' => '№ ' . $typeId];
            $prices[] = array_filter([
                'type' => $type['name'] ?? $type['code'],
                'label' => ($roles[$typeId]['label'] ?? '') !== '' ? $roles[$typeId]['label'] : null,
                'purchase' => $role === ShopConfig::ROLE_COST ? true : null,
                'code' => $type['code'],
                'base' => $type['base'] ?? false,
                'price' => (float) $row['PRICE'],
                'currency' => (string) $row['CURRENCY'],
                'from_qty' => $row['QUANTITY_FROM'] !== null ? (int) $row['QUANTITY_FROM'] : null,
                'to_qty' => $row['QUANTITY_TO'] !== null ? (int) $row['QUANTITY_TO'] : null,
            ], static fn($v) => $v !== null);
        }
        $guest = \CCatalogProduct::GetOptimalPrice($id, 1, [self::GUEST_GROUP], 'N', [], Config::siteId());
        $byStore = [];
        foreach (\Bitrix\Catalog\StoreProductTable::getList(['select' => ['STORE_ID', 'AMOUNT'], 'filter' => ['=PRODUCT_ID' => $id]])->fetchAll() as $row) {
            if ((float) $row['AMOUNT'] != 0.0) {
                $byStore[] = ['store' => $stores[(int) $row['STORE_ID']] ?? '№ ' . (int) $row['STORE_ID'], 'amount' => (float) $row['AMOUNT']];
            }
        }
        $quantity = (float) ($product['QUANTITY'] ?? 0);
        $canBuy = ($product['AVAILABLE'] ?? 'N') === 'Y';
        $result = [
            'can_buy' => $canBuy,
            'stock' => $quantity,
            'stock_state' => $quantity > 0 ? 'на складе' : ($canBuy ? 'нет на складе, продаётся под заказ' : 'нет на складе, купить нельзя'),
            'stores' => $byStore,
            'prices' => $prices,
            'guest_price' => is_array($guest) && isset($guest['RESULT_PRICE']['DISCOUNT_PRICE']) ? (float) $guest['RESULT_PRICE']['DISCOUNT_PRICE'] : null,
        ];
        if ($withCost) {
            $result['purchase_price'] = isset($product['PURCHASING_PRICE']) && $product['PURCHASING_PRICE'] !== null ? (float) $product['PURCHASING_PRICE'] : null;
        }
        return $result;
    }
}
