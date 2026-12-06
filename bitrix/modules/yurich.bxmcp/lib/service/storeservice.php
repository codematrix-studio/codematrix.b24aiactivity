<?php
namespace Mcp\Gateway\Service;

use Bitrix\Catalog\Model\Product;
use Bitrix\Catalog\StoreBarcodeTable;
use Bitrix\Catalog\StoreProductTable;
use Bitrix\Catalog\StoreTable;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;

/**
 * Warehouses and pickup points, the stock of a product in each of them, and the trade parameters
 * of a product: VAT, unit of measure, weight and dimensions, barcode. Changes preview by default
 * and are undone by the gateway.
 */
class StoreService
{
    private static function checkModule(): void
    {
        if (!Loader::includeModule('catalog') || !Loader::includeModule('iblock')) {
            throw new SystemException('Module catalog (trade catalog) is not installed.');
        }
    }

    private static function dryRun(array $params): bool
    {
        return !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
    }

    private static function inventoryManagement(): bool
    {
        return class_exists('\\Bitrix\\Catalog\\Config\\State') && \Bitrix\Catalog\Config\State::isUsedInventoryManagement();
    }

    /** Warehouses and pickup points of the store. */
    public static function listStores(): array
    {
        self::checkModule();
        $stores = [];
        $res = StoreTable::getList([
            'select' => ['ID', 'TITLE', 'ADDRESS', 'ACTIVE', 'ISSUING_CENTER', 'SHIPPING_CENTER', 'PHONE', 'SCHEDULE', 'SORT'],
            'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
            'limit' => 200,
        ]);
        while ($row = $res->fetch()) {
            $stores[] = [
                'store_id' => (int)$row['ID'],
                'title' => (string)$row['TITLE'],
                'address' => (string)$row['ADDRESS'],
                'active' => $row['ACTIVE'] === 'Y',
                'pickup_point' => $row['ISSUING_CENTER'] === 'Y',
                'ships_orders' => $row['SHIPPING_CENTER'] === 'Y',
                'phone' => (string)$row['PHONE'],
                'schedule' => (string)$row['SCHEDULE'],
            ];
        }

        return ['stores' => $stores, 'inventory_management' => self::inventoryManagement()];
    }

    /** @return array<int, array{amount: float, reserved: float}> store id => stock */
    private static function amounts(int $productId): array
    {
        $out = [];
        $res = StoreProductTable::getList(['select' => ['STORE_ID', 'AMOUNT', 'QUANTITY_RESERVED'], 'filter' => ['=PRODUCT_ID' => $productId]]);
        while ($row = $res->fetch()) {
            $out[(int)$row['STORE_ID']] = ['amount' => (float)$row['AMOUNT'], 'reserved' => (float)($row['QUANTITY_RESERVED'] ?? 0)];
        }

        return $out;
    }

    /** Stock of one product in every warehouse, with the total of the product. */
    public static function getStoreStock(array $params): array
    {
        self::checkModule();
        $product = ProductResolver::resolve((int)($params['iblock_id'] ?? 0), $params['product'] ?? '');
        $amounts = self::amounts($product['id']);
        $rows = [];
        foreach (self::listStores()['stores'] as $s) {
            $rows[] = $s + ['amount' => $amounts[$s['store_id']]['amount'] ?? 0.0, 'reserved' => $amounts[$s['store_id']]['reserved'] ?? 0.0];
        }

        return [
            'product_id' => $product['id'],
            'product_name' => $product['name'],
            'total' => StockService::readStock($product['id'])['quantity'],
            'sum_of_stores' => array_sum(array_column($rows, 'amount')),
            'stores' => $rows,
            'inventory_management' => self::inventoryManagement(),
        ];
    }

    /**
     * Set the stock of a product in one warehouse. With `sync_total` (default true) the total
     * stock of the product becomes the sum over the warehouses, as buyers see it.
     */
    public static function setStoreStock(array $params): array
    {
        self::checkModule();
        if (self::inventoryManagement()) {
            throw new SystemException('Warehouse accounting is on: stock in warehouses changes only through documents (arrival, moving, write-off) in the administrative part. Changing it directly would break the documents.');
        }
        $dry = self::dryRun($params);
        $iblockId = (int)($params['iblock_id'] ?? 0);
        $product = ProductResolver::resolve($iblockId, $params['product'] ?? '');
        $storeId = (int)($params['store_id'] ?? 0);
        $stores = array_column(self::listStores()['stores'], null, 'store_id');
        if (!isset($stores[$storeId])) {
            throw new SystemException("Unknown warehouse #{$storeId}. Warehouses: " . implode('; ', array_map(static fn($s) => $s['store_id'] . ' — ' . $s['title'], $stores)) . '.');
        }
        $amount = $params['amount'] ?? null;
        if (!is_numeric($amount) || (float)$amount < 0 || !is_finite((float)$amount) || (float)$amount > 10000000) {
            throw new SystemException("'amount' must be a number from 0.");
        }
        $amount = (float)$amount;
        $sync = !array_key_exists('sync_total', $params) || $params['sync_total'] !== false;

        $amounts = self::amounts($product['id']);
        $was = $amounts[$storeId]['amount'] ?? 0.0;
        $totalWas = StockService::readStock($product['id'])['quantity'];
        $after = $amounts;
        $after[$storeId] = ['amount' => $amount, 'reserved' => $amounts[$storeId]['reserved'] ?? 0.0];
        $totalWill = $sync ? array_sum(array_column($after, 'amount')) : $totalWas;

        $result = [
            'dry_run' => $dry,
            'product_id' => $product['id'],
            'product_name' => $product['name'],
            'store' => ['store_id' => $storeId, 'title' => $stores[$storeId]['title']],
            'amount_was' => $was,
            'amount_will' => $amount,
            'total_was' => $totalWas,
            'total_will' => $totalWill,
        ];
        $sumWas = array_sum(array_column($amounts, 'amount'));
        if ($sync && abs($sumWas - $totalWas) > 0.0001) {
            // warehouses that are not kept up would silently cut (or swell) what buyers see
            $result['warning'] = "The warehouses add up to {$sumWas}, but the total stock buyers see is {$totalWas}: "
                . "the warehouses are probably not kept up. With sync_total the total becomes {$totalWill}. "
                . 'To change only this warehouse and leave the total as it is, repeat with sync_total=false.';
        }
        if ($dry || (abs($was - $amount) < 0.0001 && abs($totalWas - $totalWill) < 0.0001)) {
            return $result + ($dry ? [] : ['message' => 'Nothing to change.']);
        }

        $row = StoreProductTable::getList(['select' => ['ID'], 'filter' => ['=PRODUCT_ID' => $product['id'], '=STORE_ID' => $storeId], 'limit' => 1])->fetch();
        $r = $row
            ? StoreProductTable::update($row['ID'], ['AMOUNT' => $amount])
            : StoreProductTable::add(['PRODUCT_ID' => $product['id'], 'STORE_ID' => $storeId, 'AMOUNT' => $amount]);
        if (!$r->isSuccess()) {
            throw new SystemException('The warehouse stock was not saved: ' . implode('; ', $r->getErrorMessages()));
        }
        if ($sync && abs($totalWas - $totalWill) > 0.0001) {
            StockService::writeQuantity($product['id'], $totalWill);
        }
        ElementService::clearIblockTaggedCache($iblockId);

        return $result + [
            'message' => "'{$product['name']}' in '{$stores[$storeId]['title']}': {$was} → {$amount}" . ($sync ? ", total {$totalWas} → {$totalWill}." : '.'),
            'undo' => UndoService::make(
                array_values(array_filter([
                    ['action' => 'set_store_stock', 'params' => ['iblock_id' => $iblockId, 'product' => $product['id'], 'store_id' => $storeId, 'amount' => $was, 'sync_total' => false, 'dry_run' => false]],
                    $sync ? ['action' => 'set_stock', 'params' => ['iblock_id' => $iblockId, 'product' => $product['id'], 'quantity' => $totalWas]] : null,
                ])),
                ["store_stock:{$product['id']}:{$storeId}", "stock:{$product['id']}"]
            ),
        ];
    }

    // ----- trade parameters of a product --------------------------------------------------

    private const PARAMS = ['vat_id', 'vat_included', 'measure_id', 'weight', 'length', 'width', 'height', 'barcode'];

    /** @return array<int, array{name: string, rate: ?float}> */
    private static function vats(): array
    {
        $out = [];
        $res = \Bitrix\Catalog\VatTable::getList(['select' => ['ID', 'NAME', 'RATE', 'ACTIVE'], 'order' => ['SORT' => 'ASC']]);
        while ($row = $res->fetch()) {
            if ($row['ACTIVE'] === 'Y') {
                $out[(int)$row['ID']] = ['name' => (string)$row['NAME'], 'rate' => $row['RATE'] === null ? null : (float)$row['RATE']];
            }
        }

        return $out;
    }

    /** @return array<int, string> */
    private static function measures(): array
    {
        $out = [];
        $res = \Bitrix\Catalog\MeasureTable::getList(['select' => ['ID', 'MEASURE_TITLE', 'SYMBOL']]);
        while ($row = $res->fetch()) {
            $out[(int)$row['ID']] = trim($row['MEASURE_TITLE'] . ' (' . $row['SYMBOL'] . ')');
        }

        return $out;
    }

    private static function barcode(int $productId): ?string
    {
        $row = StoreBarcodeTable::getList(['select' => ['ID', 'BARCODE'], 'filter' => ['=PRODUCT_ID' => $productId], 'order' => ['ID' => 'ASC'], 'limit' => 1])->fetch();

        return $row ? (string)$row['BARCODE'] : null;
    }

    private static function readParams(int $productId): array
    {
        $row = \Bitrix\Catalog\ProductTable::getList([
            'select' => ['VAT_ID', 'VAT_INCLUDED', 'MEASURE', 'WEIGHT', 'LENGTH', 'WIDTH', 'HEIGHT'],
            'filter' => ['=ID' => $productId],
            'limit' => 1,
        ])->fetch() ?: [];

        return [
            'vat_id' => isset($row['VAT_ID']) ? (int)$row['VAT_ID'] : null,
            'vat_included' => ($row['VAT_INCLUDED'] ?? 'Y') === 'Y',
            'measure_id' => isset($row['MEASURE']) ? (int)$row['MEASURE'] : null,
            'weight' => isset($row['WEIGHT']) ? (float)$row['WEIGHT'] : null,
            'length' => isset($row['LENGTH']) ? (float)$row['LENGTH'] : null,
            'width' => isset($row['WIDTH']) ? (float)$row['WIDTH'] : null,
            'height' => isset($row['HEIGHT']) ? (float)$row['HEIGHT'] : null,
            'barcode' => self::barcode($productId),
        ];
    }

    /** VAT, unit, weight (grams), dimensions (mm) and barcode of a product, with the choices. */
    public static function getProductParams(array $params): array
    {
        self::checkModule();
        $product = ProductResolver::resolve((int)($params['iblock_id'] ?? 0), $params['product'] ?? '');

        return [
            'product_id' => $product['id'],
            'product_name' => $product['name'],
            'params' => self::readParams($product['id']),
            'vats' => array_map(static fn($id, $v) => ['vat_id' => $id] + $v, array_keys(self::vats()), self::vats()),
            'measures' => array_map(static fn($id, $n) => ['measure_id' => $id, 'name' => $n], array_keys(self::measures()), self::measures()),
            'units' => 'weight in grams, length, width and height in millimetres',
        ];
    }

    /** Change any of: vat_id, vat_included, measure_id, weight, length, width, height, barcode. */
    public static function updateProductParams(array $params): array
    {
        self::checkModule();
        $dry = self::dryRun($params);
        $iblockId = (int)($params['iblock_id'] ?? 0);
        $product = ProductResolver::resolve($iblockId, $params['product'] ?? '');
        $current = self::readParams($product['id']);
        $vats = self::vats();
        $measures = self::measures();

        $want = [];
        foreach (self::PARAMS as $key) {
            if (!array_key_exists($key, $params) || $params[$key] === null) {
                continue;
            }
            $v = $params[$key];
            switch ($key) {
                case 'vat_id':
                    if (!isset($vats[(int)$v])) {
                        throw new SystemException("Unknown VAT rate #{$v}. Rates: " . implode('; ', array_map(static fn($id, $x) => "{$id} — {$x['name']}", array_keys($vats), $vats)) . '.');
                    }
                    $want[$key] = (int)$v;
                    break;
                case 'vat_included':
                    $want[$key] = (bool)$v;
                    break;
                case 'measure_id':
                    if (!isset($measures[(int)$v])) {
                        throw new SystemException("Unknown unit #{$v}. Units: " . implode('; ', array_map(static fn($id, $n) => "{$id} — {$n}", array_keys($measures), $measures)) . '.');
                    }
                    $want[$key] = (int)$v;
                    break;
                case 'barcode':
                    $v = trim((string)$v);
                    if ($v !== '' && !preg_match('/^[0-9A-Za-z\-]{4,64}$/', $v)) {
                        throw new SystemException("'barcode' must be 4–64 digits or latin letters (empty removes it).");
                    }
                    $want[$key] = $v === '' ? null : $v;
                    break;
                default:
                    if (!is_numeric($v) || (float)$v < 0 || (float)$v > 100000000) {
                        throw new SystemException("'{$key}' must be a number from 0.");
                    }
                    $want[$key] = (float)$v;
            }
        }
        if (!$want) {
            throw new SystemException('Nothing to change: give one of ' . implode(', ', self::PARAMS) . '.');
        }
        if (isset($want['barcode'])) {
            $taken = StoreBarcodeTable::getList(['select' => ['PRODUCT_ID'], 'filter' => ['=BARCODE' => $want['barcode'], '!=PRODUCT_ID' => $product['id']], 'limit' => 1])->fetch();
            if ($taken) {
                throw new SystemException("Штрихкод {$want['barcode']} уже принадлежит " . self::barcodeOwner((int)$taken['PRODUCT_ID']) . '.');
            }
        }
        $changes = [];
        $restore = [];
        foreach ($want as $key => $v) {
            if ($current[$key] !== $v) {
                $changes[] = ['what' => $key, 'was' => $current[$key], 'will' => $v];
                $restore[$key] = $key === 'barcode' ? ($current[$key] ?? '') : $current[$key];
            }
        }
        $result = ['dry_run' => $dry, 'product_id' => $product['id'], 'product_name' => $product['name'], 'changes' => $changes];
        if (!$changes || $dry) {
            return $result + ($changes ? [] : ['message' => 'Nothing to change: the product already has these values.']);
        }

        $fields = [];
        $map = ['vat_id' => 'VAT_ID', 'measure_id' => 'MEASURE', 'weight' => 'WEIGHT', 'length' => 'LENGTH', 'width' => 'WIDTH', 'height' => 'HEIGHT'];
        foreach ($map as $key => $field) {
            if (array_key_exists($key, $restore)) {
                $fields[$field] = $want[$key];
            }
        }
        if (array_key_exists('vat_included', $restore)) {
            $fields['VAT_INCLUDED'] = $want['vat_included'] ? 'Y' : 'N';
        }
        if ($fields) {
            $r = Product::update($product['id'], ['fields' => $fields]);
            if (!$r->isSuccess()) {
                throw new SystemException('The product was not saved: ' . implode('; ', $r->getErrorMessages()));
            }
        }
        if (array_key_exists('barcode', $restore)) {
            $rows = StoreBarcodeTable::getList(['select' => ['ID'], 'filter' => ['=PRODUCT_ID' => $product['id']], 'order' => ['ID' => 'ASC']])->fetchAll();
            if ($want['barcode'] === null) {
                foreach ($rows as $row) {
                    StoreBarcodeTable::delete($row['ID']);
                }
            } elseif ($rows) {
                StoreBarcodeTable::update($rows[0]['ID'], ['BARCODE' => $want['barcode']]);
            } else {
                StoreBarcodeTable::add(['PRODUCT_ID' => $product['id'], 'BARCODE' => $want['barcode'], 'STORE_ID' => 0]);
            }
        }
        ElementService::clearIblockTaggedCache($iblockId);

        return $result + [
            'message' => "'{$product['name']}': " . implode(', ', array_column($changes, 'what')) . ' changed.',
            'undo' => UndoService::make(
                [['action' => 'update_product_params', 'params' => ['iblock_id' => $iblockId, 'product' => $product['id'], 'dry_run' => false] + $restore]],
                ["product_params:{$product['id']}"]
            ),
        ];
    }

    // ----- trade parameters of many goods at once (VAT, unit) -------------------------------

    /** Goods per call, and catalogue rows per call (a product with sizes is several rows). */
    public const BULK_PARAMS_ELEMENTS = 500;
    public const BULK_PARAMS_ROWS = 2000;
    private const BULK_PARAMS = ['vat_id', 'vat_included', 'measure_id'];

    private static function paramsLabel(array $v, array $vats, array $measures): string
    {
        $parts = [];
        if (array_key_exists('vat_id', $v)) {
            $parts[] = 'VAT ' . ($v['vat_id'] === null ? 'not set' : ($vats[$v['vat_id']]['name'] ?? '#' . $v['vat_id']));
        }
        if (array_key_exists('vat_included', $v)) {
            $parts[] = $v['vat_included'] ? 'VAT included in the price' : 'VAT on top of the price';
        }
        if (array_key_exists('measure_id', $v)) {
            $parts[] = 'unit ' . ($v['measure_id'] === null ? 'not set' : ($measures[$v['measure_id']] ?? '#' . $v['measure_id']));
        }

        return implode(', ', $parts);
    }

    /** VAT rate, VAT in price and unit of catalogue rows, as [id => ['type' => int, 'vat_id', 'vat_included', 'measure_id']]. */
    private static function bulkRows(array $ids): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
            $res = \Bitrix\Catalog\ProductTable::getList(['select' => ['ID', 'TYPE', 'VAT_ID', 'VAT_INCLUDED', 'MEASURE'], 'filter' => ['@ID' => $chunk]]);
            while ($row = $res->fetch()) {
                $out[(int)$row['ID']] = [
                    'type' => (int)$row['TYPE'],
                    'vat_id' => $row['VAT_ID'] !== null && (int)$row['VAT_ID'] > 0 ? (int)$row['VAT_ID'] : null,
                    'vat_included' => ($row['VAT_INCLUDED'] ?? 'Y') === 'Y',
                    'measure_id' => $row['MEASURE'] !== null && (int)$row['MEASURE'] > 0 ? (int)$row['MEASURE'] : null,
                ];
            }
        }

        return $out;
    }

    /**
     * VAT rate, "VAT included in the price" and the unit of many goods at once: a section with its
     * subsections, a list of goods, or the whole catalogue on an explicit flag. A product with sizes
     * or colours changes together with its offers, which needs their infoblock open as well.
     *
     * A guarded bulk change: preview first, applied only with the plan hash of the preview, undone as
     * one entry.
     */
    public static function bulkUpdateProductParams(array $params): array
    {
        self::checkModule();
        $iblockId = (int)($params['iblock_id'] ?? 0);
        if (!IblockService::isIblockAllowed($iblockId)) {
            BulkGuard::refuse('iblock_closed', "Access to infoblock #{$iblockId} is restricted.", ['iblock_id' => $iblockId]);
        }
        $dry = self::dryRun($params);
        $vats = self::vats();
        $measures = self::measures();

        $want = [];
        if (isset($params['vat_id'])) {
            if (!isset($vats[(int)$params['vat_id']])) {
                BulkGuard::refuse('unknown_vat', "Unknown VAT rate #{$params['vat_id']}.", ['vats' => array_map(static fn($id, $x) => "{$id} — {$x['name']}", array_keys($vats), $vats)]);
            }
            $want['vat_id'] = (int)$params['vat_id'];
        }
        if (isset($params['vat_included'])) {
            if (!is_bool($params['vat_included'])) {
                BulkGuard::refuse('bad_value', "'vat_included' must be true or false.");
            }
            $want['vat_included'] = $params['vat_included'];
        }
        if (isset($params['measure_id'])) {
            if (!isset($measures[(int)$params['measure_id']])) {
                BulkGuard::refuse('unknown_measure', "Unknown unit #{$params['measure_id']}.", ['measures' => array_map(static fn($id, $n) => "{$id} — {$n}", array_keys($measures), $measures)]);
            }
            $want['measure_id'] = (int)$params['measure_id'];
        }
        if (!$want) {
            BulkGuard::refuse('nothing_to_change', 'Give vat_id, vat_included or measure_id.');
        }

        // the goods of this call
        $sectionId = isset($params['section_id']) && (int)$params['section_id'] > 0 ? (int)$params['section_id'] : null;
        $elementIds = array_values(array_unique(array_filter(array_map('intval', (array)($params['element_ids'] ?? [])), static fn($id) => $id > 0)));
        $whole = ($params['whole_iblock'] ?? false) === true;
        if ($sectionId === null && !$elementIds && !$whole) {
            BulkGuard::refuse('no_selection', "Specify 'section_id', 'element_ids' or whole_iblock=true.");
        }
        if (count($elementIds) > self::BULK_PARAMS_ELEMENTS) {
            BulkGuard::refuse('too_many', 'Too many goods in one call.', ['cap' => self::BULK_PARAMS_ELEMENTS, 'given' => count($elementIds)]);
        }
        $filter = ['IBLOCK_ID' => $iblockId];
        if ($sectionId !== null) {
            if (!\CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $sectionId], false, ['ID'])->Fetch()) {
                BulkGuard::refuse('section_not_found', "Section #{$sectionId} not found.", ['section_id' => $sectionId]);
            }
            $filter['SECTION_ID'] = $sectionId;
            $filter['INCLUDE_SUBSECTIONS'] = 'Y';
        }
        if ($elementIds) {
            $filter['=ID'] = $elementIds;
        }
        $afterId = max(0, (int)($params['after_id'] ?? 0));
        $filter['>ID'] = $afterId;
        $total = (int)\CIBlockElement::GetList([], $filter, []);
        $elements = [];
        $res = \CIBlockElement::GetList(['ID' => 'ASC'], $filter, false, ['nTopCount' => self::BULK_PARAMS_ELEMENTS], ['ID', 'NAME']);
        while ($row = $res->Fetch()) {
            $elements[(int)$row['ID']] = (string)$row['NAME'];
        }
        $missing = ($sectionId === null && $elementIds) ? array_values(array_diff($elementIds, array_keys($elements))) : [];

        $rows = self::bulkRows(array_keys($elements));
        // offers of the products with sizes or colours, when their infoblock is open
        $sku = \CCatalogSku::GetInfoByProductIBlock($iblockId);
        $offersIblock = is_array($sku) ? (int)$sku['IBLOCK_ID'] : 0;
        $offersOpen = $offersIblock > 0 && IblockService::isIblockAllowed($offersIblock);
        $offersOf = [];
        $withOffers = array_keys(array_filter($rows, static fn($r) => $r['type'] === \Bitrix\Catalog\ProductTable::TYPE_SKU));
        if ($withOffers && $offersOpen) {
            foreach (array_chunk($withOffers, 100) as $chunk) {
                $list = \CCatalogSku::getOffersList($chunk, $iblockId, [], ['ID']);
                foreach ((array)$list as $pid => $offers) {
                    foreach ($offers as $offer) {
                        $offersOf[(int)$pid][] = (int)$offer['ID'];
                    }
                }
            }
            $rows += self::bulkRows(array_merge([], ...array_values($offersOf)));
        }

        $lists = ['to_change' => [], 'unchanged' => [], 'cannot_change' => [], 'suspicious' => []];
        foreach ($missing as $id) {
            $lists['cannot_change'][] = ['id' => $id, 'reason' => 'not_found'];
        }
        $plan = [];
        $byChange = [];
        $usedRows = 0;
        $lastId = null;
        $taken = 0;
        foreach ($elements as $id => $name) {
            $targets = isset($rows[$id]) ? array_merge([$id], $offersOf[$id] ?? []) : [];
            if (count($targets) > self::BULK_PARAMS_ROWS) {
                // more sizes than one call takes: named, not changed half-way
                $taken++;
                $lastId = $id;
                $lists['cannot_change'][] = ['id' => $id, 'name' => $name, 'reason' => 'too_many_offers'];
                continue;
            }
            if ($usedRows + count($targets) > self::BULK_PARAMS_ROWS && $taken > 0) {
                break; // the rest goes to the next call
            }
            $taken++;
            $lastId = $id;
            $usedRows += count($targets);
            $item = ['id' => $id, 'name' => $name];
            if (!isset($rows[$id])) {
                $lists['cannot_change'][] = $item + ['reason' => 'not_a_product'];
                continue;
            }
            if ($rows[$id]['type'] === \Bitrix\Catalog\ProductTable::TYPE_SKU && !$offersOpen) {
                $lists['cannot_change'][] = $item + ['reason' => 'offers_closed'];
                continue;
            }
            $changed = [];
            foreach ($targets as $rowId) {
                $old = array_intersect_key($rows[$rowId], $want);
                if ($old != $want) {
                    $changed[$rowId] = $old;
                }
            }
            $shownOld = array_intersect_key($rows[$id], $want);
            $item += ['old' => self::paramsLabel($shownOld, $vats, $measures), 'new' => self::paramsLabel($want, $vats, $measures)];
            if (count($targets) > 1) {
                $item['offers'] = count($targets) - 1;
            }
            if (!$changed) {
                $lists['unchanged'][] = $item;
                continue;
            }
            $lists['to_change'][] = $item;
            $key = $item['old'] . ' → ' . $item['new'];
            $byChange[$key] = ($byChange[$key] ?? 0) + 1;
            foreach ($changed as $rowId => $old) {
                $plan[$rowId] = $old;
            }
        }
        $leftOut = max(0, $total - $taken);
        ksort($plan);
        $hash = BulkGuard::planHash(array_map(static fn($id, $old) => [$id, $old, $want], array_keys($plan), $plan));

        $response = BulkGuard::response($dry, $lists, $lists['to_change'], false, $taken + count($missing), $leftOut);
        $response['iblock_id'] = $iblockId;
        $response['will_set'] = self::paramsLabel($want, $vats, $measures);
        $response['by_change'] = $byChange;
        $response['catalog_rows'] = count($plan);
        $response['next_after_id'] = $leftOut > 0 ? $lastId : null;
        $response['plan_hash'] = $hash;
        if ($dry) {
            return $response;
        }

        BulkGuard::checkPlan(isset($params['expected_plan']) ? (string)$params['expected_plan'] : null, $hash);

        $fields = [];
        if (array_key_exists('vat_id', $want)) {
            $fields['VAT_ID'] = $want['vat_id'];
        }
        if (array_key_exists('vat_included', $want)) {
            $fields['VAT_INCLUDED'] = $want['vat_included'] ? 'Y' : 'N';
        }
        if (array_key_exists('measure_id', $want)) {
            $fields['MEASURE'] = $want['measure_id'];
        }
        $restore = [];
        $failed = [];
        foreach ($plan as $rowId => $old) {
            $r = Product::update($rowId, ['fields' => $fields]);
            if ($r->isSuccess()) {
                $restore[] = ['id' => $rowId] + $old;
            } else {
                $failed[] = ['id' => $rowId, 'error' => implode('; ', $r->getErrorMessages())];
            }
        }
        if ($restore) {
            ElementService::clearIblockTaggedCache($iblockId);
            $response['undo'] = UndoService::make(
                [['action' => 'restore_product_params', 'params' => ['iblock_id' => $iblockId, 'items' => $restore]]],
                array_map(static fn($r) => 'product_params:' . $r['id'], $restore)
            );
        }
        $response['applied'] = count($lists['to_change']) - count(array_unique(array_column($failed, 'id')));
        $response['applied_rows'] = count($restore);
        $response['failed'] = $failed;
        $response['message'] = 'Trade parameters changed for ' . count($restore) . ' catalogue rows of ' . count($plan) . '.';

        return $response;
    }

    /** Put VAT, VAT in price and unit back (used by undo). Items: [{id, vat_id?, vat_included?, measure_id?}]. */
    public static function restoreProductParams(array $params): array
    {
        self::checkModule();
        $iblockId = (int)($params['iblock_id'] ?? 0);
        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }
        $items = (array)($params['items'] ?? []);
        if (count($items) > self::BULK_PARAMS_ROWS) {
            throw new SystemException('Too many items to restore in one call.');
        }
        // offers (sizes, colours) are restored only when their infoblock is open too, as everywhere
        $sku = \CCatalogSku::GetInfoByProductIBlock($iblockId);
        $ok = [$iblockId];
        if (is_array($sku) && (int)$sku['IBLOCK_ID'] > 0 && IblockService::isIblockAllowed((int)$sku['IBLOCK_ID'])) {
            $ok[] = (int)$sku['IBLOCK_ID'];
        }
        // any rate the site has, switched off or not: after moving to a new rate the old one is often
        // switched off, and undo must still be able to put it back
        $vats = [];
        $res = \Bitrix\Catalog\VatTable::getList(['select' => ['ID']]);
        while ($row = $res->fetch()) {
            $vats[(int)$row['ID']] = true;
        }
        $measures = self::measures();
        $ids = array_values(array_filter(array_map(static fn($i) => is_array($i) ? (int)($i['id'] ?? 0) : 0, $items), static fn($id) => $id > 0));
        $inScope = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $res = \CIBlockElement::GetList([], ['IBLOCK_ID' => $ok, '=ID' => $chunk], false, false, ['ID']);
            while ($row = $res->Fetch()) {
                $inScope[(int)$row['ID']] = true;
            }
        }
        $restored = 0;
        foreach ($items as $item) {
            $id = (int)($item['id'] ?? 0);
            if (!is_array($item) || !isset($inScope[$id])) {
                continue;
            }
            $fields = [];
            if (array_key_exists('vat_id', $item)) {
                // a rate the site has, or none: nothing else is written back
                if ($item['vat_id'] !== null && !isset($vats[(int)$item['vat_id']])) {
                    continue;
                }
                $fields['VAT_ID'] = $item['vat_id'] === null ? false : (int)$item['vat_id'];
            }
            if (array_key_exists('vat_included', $item)) {
                if (!is_bool($item['vat_included'])) {
                    continue;
                }
                $fields['VAT_INCLUDED'] = $item['vat_included'] ? 'Y' : 'N';
            }
            if (array_key_exists('measure_id', $item)) {
                if ($item['measure_id'] !== null && !isset($measures[(int)$item['measure_id']])) {
                    continue;
                }
                $fields['MEASURE'] = $item['measure_id'] === null ? false : (int)$item['measure_id'];
            }
            if ($fields && Product::update($id, ['fields' => $fields])->isSuccess()) {
                $restored++;
            }
        }
        if ($restored) {
            ElementService::clearIblockTaggedCache($iblockId);
        }

        $skipped = count($items) - $restored;

        return ['restored' => $restored, 'skipped' => $skipped, 'message' => "Trade parameters restored for {$restored} catalogue rows."
            . ($skipped > 0 ? " {$skipped} skipped: gone, outside the open infoblocks, or a rate or unit the site no longer has." : '')];
    }

    /** Who has a barcode already: a product of an open infoblock by id and name, any other one unnamed. */
    private static function barcodeOwner(int $productId): string
    {
        $iblockId = $productId > 0 ? (int)\CIBlockElement::GetIBlockByID($productId) : 0;
        if ($iblockId > 0 && IblockService::isIblockAllowed($iblockId)) {
            $row = \CIBlockElement::GetList([], ['=ID' => $productId, 'IBLOCK_ID' => $iblockId], false, false, ['ID', 'NAME'])->Fetch();
            if ($row) {
                return "товару #{$productId} «{$row['NAME']}»";
            }
        }

        return 'другому товару';
    }
}
