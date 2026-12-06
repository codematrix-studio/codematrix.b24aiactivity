<?php
namespace Mcp\Gateway\Service;

use Bitrix\Catalog\ProductTable;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlockElement;
use CIBlockProperty;

/**
 * A price list handed over as rows (key + new price and/or stock) applied to existing products.
 *
 * Every row is resolved first and nothing is guessed: a key that matches no product, several
 * products, or occurs twice in the table is set aside with the reason. Only the base price and
 * the stock named in a row are written. Products are never created, hidden or deleted here, and
 * products missing from the table are left alone.
 */
class PriceTableService
{
    public const ROW_LIMIT = 300;
    public const KEY_TYPES = ['id', 'article', 'xml_id', 'name'];
    private const ARTICLE_CODES = ['ARTNUMBER', 'CML2_ARTICLE', 'ARTICLE', 'ARTIKUL'];
    private const TYPE_SKU = 3;

    private static function norm(string $key, string $keyType): string
    {
        $key = trim($key);
        if ($keyType === 'id') {
            return ctype_digit($key) ? (string)(int)$key : '';
        }
        if ($keyType === 'xml_id') {
            return $key;
        }

        return mb_strtolower((string)CharsetService::toService($key), 'UTF-8');
    }

    /** A non-negative number from "1 290,50" or 1290.5; null when it is not one. */
    private static function number($value): ?float
    {
        if (is_bool($value) || is_array($value) || $value === null) {
            return null;
        }
        $text = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim((string)$value));
        if ($text === '' || !is_numeric($text)) {
            return null;
        }
        $number = (float)$text;

        return (is_finite($number) && $number >= 0) ? $number : null;
    }

    private static function articleCode(int $iblockId, ?string $code): string
    {
        $codes = self::ARTICLE_CODES;
        if ($code !== null && $code !== '') {
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,49}$/', $code)) {
                BulkGuard::refuse('bad_article_property', 'article_property must be a property code such as ARTNUMBER.');
            }
            HiddenService::assertVisible($iblockId, [$code]);
            $codes = [$code];
        }
        foreach ($codes as $candidate) {
            $prop = CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y', 'CODE' => $candidate])->Fetch();
            if ($prop && HiddenService::isHidden($iblockId, (int)$prop['ID'])) {
                continue;
            }
            if ($prop && $prop['MULTIPLE'] !== 'Y' && in_array($prop['PROPERTY_TYPE'], ['S', 'N'], true)) {
                return (string)$prop['CODE'];
            }
        }
        BulkGuard::refuse('no_article_property', 'The infoblock has no article property.', ['looked_for' => $codes]);
    }

    /**
     * Products matching the keys as [normalised key => [[id, name], ...]].
     *
     * @param string[] $keys Raw keys as written in the table
     * @return array<string, array<int, array{id: int, name: string}>>
     */
    private static function resolve(int $iblockId, string $keyType, array $keys, ?string $articleCode): array
    {
        $field = ['id' => 'ID', 'xml_id' => 'XML_ID', 'name' => 'NAME'][$keyType] ?? ('PROPERTY_' . $articleCode);
        $valueKey = $keyType === 'article' ? 'PROPERTY_' . strtoupper((string)$articleCode) . '_VALUE' : $field;
        $found = [];
        foreach (array_chunk($keys, 150) as $chunk) {
            $res = CIBlockElement::GetList(
                ['ID' => 'ASC'],
                ['IBLOCK_ID' => $iblockId, '=' . $field => $chunk],
                false,
                false,
                array_values(array_unique(['ID', 'NAME', $field]))
            );
            while ($row = $res->Fetch()) {
                $key = self::norm((string)($row[$valueKey] ?? ''), $keyType);
                $found[$key][(int)$row['ID']] = ['id' => (int)$row['ID'], 'name' => (string)$row['NAME']];
            }
        }

        return array_map('array_values', $found);
    }

    /**
     * Preview or apply a table of new prices and/or stock.
     *
     * @param array<int, array{key?: mixed, price?: mixed, stock?: mixed}> $rows
     */
    public static function apply(
        int $iblockId,
        string $keyType,
        array $rows,
        string $currency = 'RUB',
        ?string $articleProperty = null,
        bool $includeSuspicious = false,
        bool $dryRun = true,
        ?string $expectedPlan = null
    ): array {
        if (!Loader::includeModule('iblock') || !Loader::includeModule('catalog')) {
            throw new SystemException('Modules iblock and catalog (trade catalog) are required.');
        }
        if (!IblockService::isIblockAllowed($iblockId)) {
            BulkGuard::refuse('iblock_closed', "Access to infoblock #{$iblockId} is restricted.", ['iblock_id' => $iblockId]);
        }
        if (!\CCatalog::GetByID($iblockId)) {
            BulkGuard::refuse('not_a_catalog', "Infoblock #{$iblockId} is not a trade catalog: its elements have no prices or stock.", ['iblock_id' => $iblockId]);
        }
        if (!in_array($keyType, self::KEY_TYPES, true)) {
            BulkGuard::refuse('unknown_key_type', "Unknown key type '{$keyType}'.", ['allowed' => self::KEY_TYPES]);
        }
        $rows = array_values($rows);
        if (!$rows) {
            BulkGuard::refuse('no_rows', 'The table is empty.');
        }
        if (count($rows) > self::ROW_LIMIT) {
            BulkGuard::refuse('too_many', 'Too many rows in one call.', ['cap' => self::ROW_LIMIT, 'given' => count($rows)]);
        }
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            BulkGuard::refuse('bad_currency', 'currency must be a three-letter code such as RUB.');
        }
        $articleCode = $keyType === 'article' ? self::articleCode($iblockId, $articleProperty) : null;

        $lists = ['to_change' => [], 'unchanged' => [], 'cannot_change' => [], 'suspicious' => []];
        $refuse = static function (array $row, string $reason, array $extra = []) use (&$lists): void {
            $lists['cannot_change'][] = $row + ['reason' => $reason] + $extra;
        };

        // 1. Read the rows; keys that occur twice are never applied (which row is right is not ours to guess)
        $parsed = [];
        $seen = [];
        foreach ($rows as $index => $raw) {
            $raw = is_array($raw) ? $raw : [];
            $row = ['row' => $index + 1, 'key' => is_scalar($raw['key'] ?? null) ? trim((string)$raw['key']) : ''];
            $norm = self::norm($row['key'], $keyType);
            if ($norm === '') {
                $refuse($row, $keyType === 'id' && $row['key'] !== '' ? 'bad_id' : 'empty_key');
                continue;
            }
            $hasPrice = array_key_exists('price', $raw) && $raw['price'] !== null && $raw['price'] !== '';
            $hasStock = array_key_exists('stock', $raw) && $raw['stock'] !== null && $raw['stock'] !== '';
            $price = $hasPrice ? self::number($raw['price']) : null;
            $stock = $hasStock ? self::number($raw['stock']) : null;
            $seen[$norm][] = $index;
            $parsed[$index] = ['row' => $row, 'norm' => $norm, 'price' => $price, 'stock' => $stock, 'error' => null];
            if (!$hasPrice && !$hasStock) {
                $parsed[$index]['error'] = 'nothing_to_set';
            } elseif ($hasPrice && $price === null) {
                $parsed[$index]['error'] = 'bad_price';
            } elseif ($hasPrice && $price <= 0) {
                $parsed[$index]['error'] = 'zero_price';
            } elseif ($hasStock && $stock === null) {
                $parsed[$index]['error'] = 'bad_stock';
            }
        }
        $duplicateKeys = 0;
        foreach ($parsed as $index => $entry) {
            if (count($seen[$entry['norm']]) > 1) {
                $duplicateKeys++;
                $refuse($entry['row'], 'duplicate_key', ['rows' => array_map(static fn($i) => $i + 1, $seen[$entry['norm']])]);
                unset($parsed[$index]);
            } elseif ($entry['error'] !== null) {
                $refuse($entry['row'], $entry['error']);
                unset($parsed[$index]);
            }
        }

        // 2. Find the products
        $matches = $parsed ? self::resolve($iblockId, $keyType, array_map(static fn($e) => $e['row']['key'], $parsed), $articleCode) : [];
        $notFound = 0;
        $ambiguous = 0;
        $products = [];
        foreach ($parsed as $index => $entry) {
            $candidates = $matches[$entry['norm']] ?? [];
            if (!$candidates) {
                $notFound++;
                $refuse($entry['row'], 'not_found');
                unset($parsed[$index]);
            } elseif (count($candidates) > 1) {
                $ambiguous++;
                $refuse($entry['row'], 'ambiguous', ['candidates' => array_slice($candidates, 0, 5), 'candidates_total' => count($candidates)]);
                unset($parsed[$index]);
            } else {
                $parsed[$index]['product'] = $candidates[0];
                $products[$candidates[0]['id']][] = $index;
            }
        }

        // 3. Compare with what the shop has now
        $ids = array_keys($products);
        $prices = [];
        $purchase = [];
        $stock = [];
        foreach (array_chunk($ids, 300) as $chunk) {
            $prices += PriceService::readBasePrices($chunk);
            $purchase += PriceGuard::readPurchase($chunk);
            $res = ProductTable::getList(['select' => ['ID', 'QUANTITY', 'TYPE'], 'filter' => ['@ID' => $chunk]]);
            while ($p = $res->fetch()) {
                $stock[(int)$p['ID']] = ['quantity' => (float)$p['QUANTITY'], 'type' => (int)$p['TYPE']];
            }
        }
        $candidates = [];
        foreach ($parsed as $entry) {
            $id = $entry['product']['id'];
            $row = $entry['row'] + ['id' => $id, 'name' => $entry['product']['name']];
            if (count($products[$id]) > 1) {
                $refuse($row, 'duplicate_key', ['rows' => array_map(static fn($i) => $i + 1, $products[$id])]);
                $duplicateKeys++;
                continue;
            }
            if (($stock[$id]['type'] ?? 0) === self::TYPE_SKU) {
                $refuse($row, 'has_offers');
                continue;
            }
            $oldPrice = $prices[$id]['price'] ?? null;
            $oldStock = $stock[$id]['quantity'] ?? 0.0;
            if ($entry['price'] !== null && $oldPrice !== null && (string)$prices[$id]['currency'] !== $currency) {
                $refuse($row, 'currency_mismatch', ['product_currency' => (string)$prices[$id]['currency'], 'table_currency' => $currency]);
                continue;
            }
            $newPrice = ($entry['price'] !== null && ($oldPrice === null || abs($entry['price'] - $oldPrice) >= 0.005)) ? round($entry['price'], 2) : null;
            $newStock = ($entry['stock'] !== null && abs($entry['stock'] - $oldStock) > 0.0001) ? $entry['stock'] : null;
            $item = $row;
            if ($entry['price'] !== null) {
                $item += ['old_price' => $oldPrice, 'new_price' => round($entry['price'], 2), 'currency' => $currency];
                $item += PriceGuard::marginFields($oldPrice, round($entry['price'], 2), PriceService::purchaseIn($purchase[$id] ?? null, $currency));
            }
            if ($entry['stock'] !== null) {
                $item += ['old_stock' => $oldStock, 'new_stock' => $entry['stock']];
            }
            if ($newPrice === null && $newStock === null) {
                $lists['unchanged'][] = $item;
                continue;
            }
            $raw = $newPrice !== null
                ? BulkGuard::priceWarnings($oldPrice, $newPrice, PriceService::purchaseIn($purchase[$id] ?? null, $currency))
                : [];
            // a hidden purchase price is not compared in the preview (it would tell the price by yes/no)
            $warnings = PriceGuard::shownWarnings($raw, false);
            $candidates[] = [
                'item' => $item, 'warnings' => $warnings, 'new_price' => $newPrice, 'new_stock' => $newStock,
                'purchase_hold' => PriceGuard::comparesPurchase($raw),
                'old_price' => $oldPrice, 'old_stock' => $oldStock, 'to_zero' => $newStock !== null && $oldStock > 0 && $newStock <= 0,
            ];
        }
        $toZero = count(array_filter($candidates, static fn($c) => $c['to_zero']));
        $manyToZero = $toZero > count($rows) / 2;
        $changes = [];
        $heldIds = []; // below the hidden purchase price: held back on the write without a consent
        foreach ($candidates as $candidate) {
            if ($candidate['to_zero'] && $manyToZero) {
                $candidate['warnings'][] = 'stock_to_zero';
            }
            $changes[$candidate['item']['id']] = $candidate;
            if ($candidate['warnings']) {
                $lists['suspicious'][] = $candidate['item'] + ['warnings' => $candidate['warnings']];
            } else {
                $lists['to_change'][] = $candidate['item'];
                if ($candidate['purchase_hold']) {
                    $heldIds[$candidate['item']['id']] = true;
                }
            }
        }

        $apply = $includeSuspicious ? array_merge($lists['to_change'], $lists['suspicious']) : $lists['to_change'];
        usort($apply, static fn($a, $b) => $a['id'] <=> $b['id']);
        $plan = BulkGuard::planHash(array_map(static function ($i) use ($changes, $currency) {
            $c = $changes[$i['id']];
            return [$i['id'], $c['old_price'], $c['new_price'], $currency, $c['old_stock'], $c['new_stock']];
        }, $apply));

        $response = BulkGuard::response($dryRun, $lists, $apply, $includeSuspicious, count($rows), 0);
        $response['totals'] += ['not_found' => $notFound, 'ambiguous' => $ambiguous, 'duplicate_keys' => $duplicateKeys, 'stock_to_zero' => $toZero];
        $response['iblock_id'] = $iblockId;
        $response['key_type'] = $keyType;
        $response['article_property'] = $articleCode;
        $response['currency'] = $currency;
        $response['plan_hash'] = $plan;
        $response['price_guard'] = PriceGuard::limits();
        if ($dryRun) {
            return $response;
        }

        BulkGuard::checkPlan($expectedPlan, $plan);

        if ($heldIds && !$includeSuspicious) {
            $held = [];
            foreach ($apply as $k => $item) {
                if (isset($heldIds[$item['id']])) {
                    $held[] = ['row' => $item['row'], 'key' => $item['key'], 'id' => $item['id'], 'name' => $item['name'], 'new_price' => $changes[$item['id']]['new_price'], 'warnings' => [PriceGuard::HIDDEN_PURCHASE_WARNING]];
                    unset($apply[$k]);
                }
            }
            $apply = array_values($apply);
            $response['held_back'] = $held;
            $response['held_note'] = 'These rows were not written: their prices need a separate consent (the comparison with the purchase price is hidden by the owner). They are written by the same table with include_suspicious after an explicit consent.';
        }

        $applied = 0;
        $failed = [];
        $restorePrices = [];
        $restoreStock = [];
        $newPrices = 0;
        foreach ($apply as $item) {
            $id = $item['id'];
            $change = $changes[$id];
            $done = false;
            try {
                if ($change['new_price'] !== null) {
                    PriceService::setBasePrice($id, $change['new_price'], $currency);
                    $done = true;
                    if ($change['old_price'] !== null) {
                        $restorePrices[] = ['id' => $id, 'price' => $change['old_price'], 'expected' => $change['new_price'], 'currency' => $currency];
                    } else {
                        $newPrices++;
                    }
                }
                if ($change['new_stock'] !== null) {
                    StockService::writeQuantity($id, $change['new_stock']);
                    $done = true;
                    $restoreStock[] = ['id' => $id, 'quantity' => $change['old_stock']];
                }
            } catch (\Throwable $e) {
                $failed[] = ['row' => $item['row'], 'key' => $item['key'], 'id' => $id, 'name' => $item['name'], 'error' => SecurityService::publicError($e), 'partly_applied' => $done];
            }
            $applied += $done ? 1 : 0;
        }
        if ($applied) {
            ElementService::clearIblockTaggedCache($iblockId);
        }
        $steps = [];
        foreach (array_chunk($restorePrices, PriceService::BULK_LIMIT) as $chunk) {
            $steps[] = PriceService::restoreStep($iblockId, $chunk);
        }
        if ($restoreStock) {
            $steps[] = ['action' => 'restore_stock', 'params' => ['iblock_id' => $iblockId, 'items' => $restoreStock]];
        }
        if ($steps) {
            $response['undo'] = UndoService::make(
                $steps,
                array_merge(
                    array_map(static fn($r) => 'price:' . $r['id'], $restorePrices),
                    array_map(static fn($r) => 'stock:' . $r['id'], $restoreStock)
                ),
                $newPrices ? ['products that had no price before'] : []
            );
        }
        $response['applied'] = $applied;
        $response['failed'] = $failed;
        $response['message'] = "Price table applied to {$applied} of " . count($apply) . ' products.';

        return $response;
    }

    /** Rows a supplier price list may hold in one reconciliation call (read only, so more than a write). */
    public const RECONCILE_LIMIT = 1000;
    /** Active products checked for "not in the price list". */
    private const MISSING_SCAN = 5000;
    /** How many entries each list of the reconciliation answer shows (the totals count them all). */
    private const LIST_CAP = 200;
    /** Rows not found on the site that get a look-up of similar names. */
    private const LOOKUP_CAP = 30;

    /**
     * Compare a supplier price list with the catalogue, read only: what changed in price and stock,
     * which rows of the list are not on the site, which active products are not in the list, and
     * which rows match several products. Nothing is written; the changed rows come back ready for
     * apply_price_table, which previews, guards and undoes them.
     *
     * @param array<int, array{key?: mixed, price?: mixed, stock?: mixed, name?: mixed}> $rows
     */
    public static function reconcile(
        int $iblockId,
        string $keyType,
        array $rows,
        string $currency = 'RUB',
        ?string $articleProperty = null,
        float $threshold = 10.0,
        ?int $sectionId = null,
        bool $checkMissing = true
    ): array {
        if (!Loader::includeModule('iblock') || !Loader::includeModule('catalog')) {
            throw new SystemException('Modules iblock and catalog (trade catalog) are required.');
        }
        if (!IblockService::isIblockAllowed($iblockId)) {
            BulkGuard::refuse('iblock_closed', "Access to infoblock #{$iblockId} is restricted.", ['iblock_id' => $iblockId]);
        }
        if (!\CCatalog::GetByID($iblockId)) {
            BulkGuard::refuse('not_a_catalog', "Infoblock #{$iblockId} is not a trade catalog: its elements have no prices or stock.", ['iblock_id' => $iblockId]);
        }
        if (!in_array($keyType, self::KEY_TYPES, true)) {
            BulkGuard::refuse('unknown_key_type', "Unknown key type '{$keyType}'.", ['allowed' => self::KEY_TYPES]);
        }
        $rows = array_values($rows);
        if (!$rows) {
            BulkGuard::refuse('no_rows', 'The table is empty.');
        }
        if (count($rows) > self::RECONCILE_LIMIT) {
            BulkGuard::refuse('too_many', 'Too many rows in one call.', ['cap' => self::RECONCILE_LIMIT, 'given' => count($rows)]);
        }
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            BulkGuard::refuse('bad_currency', 'currency must be a three-letter code such as RUB.');
        }
        $threshold = max(0.0, min(1000.0, $threshold));
        if ($sectionId !== null && $sectionId > 0) {
            $section = \CIBlockSection::GetList([], ['ID' => $sectionId, 'IBLOCK_ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N'], false, ['ID'])->Fetch();
            if (!$section) {
                BulkGuard::refuse('section_not_found', "Section #{$sectionId} not found in infoblock #{$iblockId}.", ['section_id' => $sectionId]);
            }
        }
        $articleCode = $keyType === 'article' ? self::articleCode($iblockId, $articleProperty) : null;

        $problems = [];
        $notOnSite = [];
        $ambiguous = [];
        // 1. Read the rows: the same checks as the write, so what is reported here is what it would take
        $parsed = [];
        $seen = [];
        foreach ($rows as $index => $raw) {
            $raw = is_array($raw) ? $raw : [];
            $row = ['row' => $index + 1, 'key' => is_scalar($raw['key'] ?? null) ? trim((string)$raw['key']) : ''];
            $label = is_scalar($raw['name'] ?? null) ? mb_substr(trim((string)$raw['name']), 0, 255) : '';
            $norm = self::norm($row['key'], $keyType);
            if ($norm === '') {
                $problems[] = $row + ['reason' => $keyType === 'id' && $row['key'] !== '' ? 'bad_id' : 'empty_key'];
                continue;
            }
            $hasPrice = array_key_exists('price', $raw) && $raw['price'] !== null && $raw['price'] !== '';
            $hasStock = array_key_exists('stock', $raw) && $raw['stock'] !== null && $raw['stock'] !== '';
            $price = $hasPrice ? self::number($raw['price']) : null;
            $stock = $hasStock ? self::number($raw['stock']) : null;
            $error = null;
            if ($hasPrice && $price === null) {
                $error = 'bad_price';
            } elseif ($hasPrice && $price <= 0) {
                $error = 'zero_price';
            } elseif ($hasStock && $stock === null) {
                $error = 'bad_stock';
            }
            $seen[$norm][] = $index;
            $parsed[$index] = ['row' => $row, 'label' => $label, 'norm' => $norm, 'price' => $price, 'stock' => $stock, 'error' => $error];
        }
        // every key is looked up, even of a row with a bad price: its product is in the list all the same
        $allKeys = array_map(static fn($e) => $e['row']['key'], $parsed);
        foreach ($parsed as $index => $entry) {
            if (count($seen[$entry['norm']]) > 1) {
                $problems[] = $entry['row'] + ['reason' => 'duplicate_key', 'rows' => array_map(static fn($i) => $i + 1, $seen[$entry['norm']])];
                unset($parsed[$index]);
            } elseif ($entry['error'] !== null) {
                $problems[] = $entry['row'] + ['reason' => $entry['error']];
                unset($parsed[$index]);
            }
        }

        // 2. Find the products (the same matching as apply_price_table)
        $matches = $allKeys ? self::resolve($iblockId, $keyType, array_values(array_unique($allKeys)), $articleCode) : [];
        $products = [];
        foreach ($parsed as $index => $entry) {
            $candidates = $matches[$entry['norm']] ?? [];
            if (!$candidates) {
                $notOnSite[] = $entry;
                unset($parsed[$index]);
            } elseif (count($candidates) > 1) {
                $ambiguous[] = $entry['row'] + ['candidates' => array_slice($candidates, 0, 5), 'candidates_total' => count($candidates)];
                unset($parsed[$index]);
            } else {
                $parsed[$index]['product'] = $candidates[0];
                $products[$candidates[0]['id']][] = $index;
            }
        }

        // 3. Compare with what the shop has now
        $ids = array_keys($products);
        $prices = [];
        $stockNow = [];
        foreach (array_chunk($ids, 300) as $chunk) {
            $prices += PriceService::readBasePrices($chunk);
            $res = ProductTable::getList(['select' => ['ID', 'QUANTITY', 'TYPE'], 'filter' => ['@ID' => $chunk]]);
            while ($p = $res->fetch()) {
                $stockNow[(int)$p['ID']] = ['quantity' => (float)$p['QUANTITY'], 'type' => (int)$p['TYPE']];
            }
        }
        $changed = [];
        $unchanged = 0;
        $big = 0;
        $applyRows = [];
        foreach ($parsed as $entry) {
            $id = $entry['product']['id'];
            $row = $entry['row'] + ['id' => $id, 'name' => $entry['product']['name']];
            if (count($products[$id]) > 1) {
                $problems[] = $row + ['reason' => 'duplicate_key', 'rows' => array_map(static fn($i) => $i + 1, $products[$id])];
                continue;
            }
            if (($stockNow[$id]['type'] ?? 0) === self::TYPE_SKU) {
                $problems[] = $row + ['reason' => 'has_offers'];
                continue;
            }
            $oldPrice = isset($prices[$id]) ? (float)$prices[$id]['price'] : null;
            $oldStock = $stockNow[$id]['quantity'] ?? 0.0;
            if ($entry['price'] !== null && $oldPrice !== null && (string)$prices[$id]['currency'] !== $currency) {
                $problems[] = $row + ['reason' => 'currency_mismatch', 'product_currency' => (string)$prices[$id]['currency'], 'table_currency' => $currency];
                continue;
            }
            $item = $row;
            $priceMoves = $entry['price'] !== null && ($oldPrice === null || abs($entry['price'] - $oldPrice) >= 0.005);
            $stockMoves = $entry['stock'] !== null && abs($entry['stock'] - $oldStock) > 0.0001;
            if ($entry['price'] !== null) {
                $item += [
                    'old_price' => $oldPrice,
                    'new_price' => round($entry['price'], 2),
                    'price_change_percent' => ($oldPrice !== null && $oldPrice > 0) ? round(($entry['price'] - $oldPrice) / $oldPrice * 100, 1) : null,
                ];
            }
            if ($entry['stock'] !== null) {
                $item += ['old_stock' => $oldStock, 'new_stock' => $entry['stock']];
                if ($oldStock > 0 && $entry['stock'] <= 0) {
                    $item['runs_out'] = true;
                } elseif ($oldStock <= 0 && $entry['stock'] > 0) {
                    $item['back_in_stock'] = true;
                }
            }
            if (!$priceMoves && !$stockMoves) {
                $unchanged++;
                continue;
            }
            $percent = $item['price_change_percent'] ?? null;
            $item['big_change'] = $priceMoves && ($percent === null || abs($percent) >= $threshold);
            $big += $item['big_change'] ? 1 : 0;
            $changed[] = $item;
            $applyRow = ['key' => $entry['row']['key']];
            if ($priceMoves) {
                $applyRow['price'] = round($entry['price'], 2);
            }
            if ($stockMoves) {
                $applyRow['stock'] = $entry['stock'];
            }
            $applyRows[] = $applyRow;
        }
        usort($changed, static function ($a, $b) {
            return abs($b['price_change_percent'] ?? 0) <=> abs($a['price_change_percent'] ?? 0) ?: $a['row'] <=> $b['row'];
        });

        // 4. Rows of the list that are not on the site: candidates for new products, with similar names as a hint
        $notOnSiteOut = [];
        $looked = 0;
        foreach ($notOnSite as $entry) {
            if (count($notOnSiteOut) >= self::LIST_CAP) {
                break;
            }
            $item = $entry['row'];
            if ($entry['label'] !== '') {
                $item['supplier_name'] = $entry['label'];
            }
            if ($entry['price'] !== null) {
                $item['price'] = round($entry['price'], 2);
            }
            if ($entry['stock'] !== null) {
                $item['stock'] = $entry['stock'];
            }
            $text = $entry['label'] !== '' ? $entry['label'] : ($keyType === 'name' ? $entry['row']['key'] : '');
            if ($text !== '' && $looked < self::LOOKUP_CAP) {
                $looked++;
                $similar = self::similarNames($iblockId, $text);
                if ($similar) {
                    $item['maybe'] = $similar;
                }
            }
            $notOnSiteOut[] = $item;
        }

        // 5. Active products of the catalogue (or of a section) that the list does not have
        $missing = [];
        $missingTotal = 0;
        $scanned = 0;
        $scanComplete = true;
        if ($checkMissing) {
            $listed = [];
            foreach ($matches as $found) {
                foreach ($found as $p) {
                    $listed[$p['id']] = true;
                }
            }
            $filter = ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y'];
            if ($sectionId !== null && $sectionId > 0) {
                $filter['SECTION_ID'] = $sectionId;
                $filter['INCLUDE_SUBSECTIONS'] = 'Y';
            }
            $select = ['ID', 'NAME', 'XML_ID'];
            $articleField = null;
            $missingArticle = $keyType === 'article' ? $articleCode : self::guessArticleCode($iblockId);
            if ($missingArticle !== null) {
                $select[] = 'PROPERTY_' . $missingArticle;
                $articleField = 'PROPERTY_' . strtoupper($missingArticle) . '_VALUE';
            }
            $res = CIBlockElement::GetList(['ID' => 'ASC'], $filter, false, ['nTopCount' => self::MISSING_SCAN + 1], $select);
            $page = [];
            while ($el = $res->Fetch()) {
                if (++$scanned > self::MISSING_SCAN) {
                    $scanComplete = false;
                    $scanned = self::MISSING_SCAN;
                    break;
                }
                $id = (int)$el['ID'];
                if (isset($listed[$id])) {
                    continue;
                }
                $missingTotal++;
                if (count($page) < self::LIST_CAP) {
                    $page[$id] = ['id' => $id, 'name' => (string)$el['NAME']]
                        + ($articleField !== null && (string)($el[$articleField] ?? '') !== '' ? ['article' => (string)$el[$articleField]] : [])
                        + ((string)$el['XML_ID'] !== '' && (string)$el['XML_ID'] !== (string)$id ? ['xml_id' => (string)$el['XML_ID']] : []);
                }
            }
            if ($page) {
                $q = ProductTable::getList(['select' => ['ID', 'QUANTITY'], 'filter' => ['@ID' => array_keys($page)]]);
                while ($p = $q->fetch()) {
                    $page[(int)$p['ID']]['stock'] = (float)$p['QUANTITY'];
                }
                foreach (PriceService::readBasePrices(array_keys($page)) as $pid => $price) {
                    $page[$pid]['price'] = (float)$price['price'];
                }
            }
            $missing = array_values($page);
        }

        $sku = \CCatalogSku::GetInfoByProductIBlock($iblockId);
        $offersIblock = is_array($sku) ? (int)$sku['IBLOCK_ID'] : 0;
        $notes = [];
        if ($ambiguous) {
            $notes[] = 'ambiguous';
        }
        if (array_filter($problems, static fn($p) => $p['reason'] === 'has_offers')) {
            $notes[] = 'has_offers';
        }
        if (!$scanComplete) {
            $notes[] = 'scan_incomplete';
        }

        return [
            'iblock_id' => $iblockId,
            'key_type' => $keyType,
            'article_property' => $articleCode,
            'currency' => $currency,
            'threshold_percent' => $threshold,
            'section_id' => $sectionId,
            'offers_iblock_id' => $offersIblock ?: null,
            'totals' => [
                'rows' => count($rows),
                'matched' => count($changed) + $unchanged,
                'changed' => count($changed),
                'big_changes' => $big,
                'unchanged' => $unchanged,
                'not_on_site' => count($notOnSite),
                'missing_from_price' => $checkMissing ? $missingTotal : null,
                'ambiguous' => count($ambiguous),
                'problems' => count($problems),
            ],
            'changed' => array_slice($changed, 0, self::LIST_CAP),
            'not_on_site' => $notOnSiteOut,
            'missing_from_price' => $missing,
            'ambiguous' => array_slice($ambiguous, 0, self::LIST_CAP),
            'problems' => array_slice($problems, 0, self::LIST_CAP),
            'apply_rows' => $applyRows,
            'scan_complete' => $scanComplete,
            'checked_products' => $scanned,
            'notes' => $notes,
        ];
    }

    /** Up to 3 products whose name contains the supplier's name, or its first two words. */
    private static function similarNames(int $iblockId, string $text): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        $tries = [$text];
        $words = array_values(array_filter(explode(' ', $text), static fn($w) => mb_strlen($w) >= 3));
        if (count($words) >= 2) {
            $tries[] = $words[0] . ' ' . $words[1];
        }
        foreach ($tries as $try) {
            if (mb_strlen($try) < 3) {
                continue;
            }
            $out = [];
            $res = CIBlockElement::GetList(['ID' => 'ASC'], ['IBLOCK_ID' => $iblockId, '%NAME' => $try], false, ['nTopCount' => 3], ['ID', 'NAME']);
            while ($row = $res->Fetch()) {
                $out[] = ['id' => (int)$row['ID'], 'name' => (string)$row['NAME']];
            }
            if ($out) {
                return $out;
            }
        }

        return [];
    }

    /** The article property of the infoblock if it has one of the usual codes, else null (no refusal). */
    private static function guessArticleCode(int $iblockId): ?string
    {
        foreach (self::ARTICLE_CODES as $candidate) {
            $prop = CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y', 'CODE' => $candidate])->Fetch();
            // a hidden article stays out of the answer, as in articleCode()
            if ($prop && HiddenService::isHidden($iblockId, (int)$prop['ID'])) {
                continue;
            }
            if ($prop && $prop['MULTIPLE'] !== 'Y' && in_array($prop['PROPERTY_TYPE'], ['S', 'N'], true)) {
                return (string)$prop['CODE'];
            }
        }

        return null;
    }

    /**
     * Put stock quantities back (used by undo). Items: [{id, quantity}].
     */
    public static function restoreStock(int $iblockId, array $items): array
    {
        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }
        if (count($items) > self::ROW_LIMIT) {
            throw new SystemException('Too many items to restore in one call.');
        }
        // only products of this infoblock: an undo step names the infoblock it was made in
        $owned = IblockService::elementIdsInIblock($iblockId, array_column($items, 'id'));
        $restored = 0;
        $failed = [];
        foreach ($items as $item) {
            if (!isset($owned[(int)($item['id'] ?? 0)])) {
                $failed[] = ['id' => (int)($item['id'] ?? 0), 'error' => "Not found in infoblock #{$iblockId}."];
                continue;
            }
            try {
                StockService::writeQuantity((int)$item['id'], (float)$item['quantity']);
                $restored++;
            } catch (\Throwable $e) {
                $failed[] = ['id' => (int)$item['id'], 'error' => SecurityService::publicError($e)];
            }
        }
        if ($restored) {
            ElementService::clearIblockTaggedCache($iblockId);
        }

        return ['restored' => $restored, 'failed' => $failed, 'message' => "Stock restored for {$restored} product(s)."];
    }
}
