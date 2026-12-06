<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\ORM\Fields\ExpressionField;
use Bitrix\Main\SystemException;
use Bitrix\Main\Type\DateTime;
use Bitrix\Sale\Internals\BasketTable;
use CIBlockElement;
use CIBlockProperty;
use CIBlockPropertyEnum;

/**
 * The shop window by data: which goods deserve the «Хит» / «Новинка» / «Распродажа» marks and in
 * what order the goods stand in their sections, from the sales of a period.
 *
 * The plan itself is read only. It is applied by the guarded bulk writes the module already has:
 * the marks through bulk_update_properties, the order through bulk_set_sort (here), each with a
 * preview, suspicious items apart and one undo.
 */
class MerchandisingService
{
    private const MODULE_ID = 'yurich.bxmcp';
    /** Elements a plan looks at in one call. */
    private const SCAN = 3000;
    /** Elements one bulk call takes, as bulk_update_properties. */
    public const BULK_LIMIT = 200;
    /** The value Bitrix gives a new element: an order nobody chose by hand. */
    public const DEFAULT_SORT = 500;
    private const MAX_SORT = 1000000;
    private const LIST_CAP = 50;

    /** Codes the usual templates give the marks, and words that name them in a list of values. */
    private const KINDS = [
        'hit' => ['codes' => ['SALELEADER', 'HIT', 'HITS', 'BESTSELLER', 'LEADER'], 'words' => ['хит', 'лидер', 'hit', 'best']],
        'new' => ['codes' => ['NEWPRODUCT', 'NEW', 'NOVINKA', 'NEWITEM'], 'words' => ['новин', 'new']],
        'sale' => ['codes' => ['SPECIALOFFER', 'SALE', 'DISCOUNT', 'RASPRODAZHA', 'AKCIYA', 'ACTION'], 'words' => ['распрод', 'акци', 'скидк', 'спецпредлож', 'sale']],
    ];

    private static function checkOrders(): void
    {
        if (Option::get(self::MODULE_ID, 'allow_orders', 'N') !== 'Y') {
            throw new SystemException(
                'Access to orders is disabled. The site administrator can enable it in the settings of the yurich.bxmcp module.'
            );
        }
        if (!Loader::includeModule('sale') || !Loader::includeModule('iblock')) {
            throw new SystemException('Modules sale (online store) and iblock are required.');
        }
    }

    private static function lower(string $text): string
    {
        return mb_strtolower((string)CharsetService::toService(trim($text)), 'UTF-8');
    }

    /**
     * The property and its list value that hold one mark, or a reason why there is none.
     *
     * @return array{property?: string, property_name?: string, multiple?: bool, value?: string, found: bool, why?: string, values?: string[]}
     */
    private static function markProperty(int $iblockId, string $kind, ?string $asked): array
    {
        $props = [];
        $res = CIBlockProperty::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y']);
        while ($p = $res->Fetch()) {
            if (HiddenService::isHidden($iblockId, (string)(int)$p['ID'])) {
                continue; // a property the owner hid is neither read, nor filtered on, nor written
            }
            $props[strtoupper((string)$p['CODE'])] = $p;
        }
        if ($asked !== null && $asked !== '') {
            HiddenService::assertVisible($iblockId, [$asked]);
        }
        $words = self::KINDS[$kind]['words'];
        $pick = static function (array $prop, bool $named) use ($words): array {
            $info = ['property' => (string)$prop['CODE'], 'property_name' => (string)$prop['NAME'], 'multiple' => $prop['MULTIPLE'] === 'Y'];
            if ($prop['PROPERTY_TYPE'] !== 'L' || (string)$prop['USER_TYPE'] !== '') {
                return $info + ['found' => false, 'why' => 'not_a_list'];
            }
            $values = [];
            $e = CIBlockPropertyEnum::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], ['PROPERTY_ID' => (int)$prop['ID']]);
            while ($v = $e->Fetch()) {
                $values[] = (string)$v['VALUE'];
            }
            if (count($values) === 1) {
                return $info + ['found' => true, 'value' => $values[0]];
            }
            foreach ($values as $v) {
                foreach ($words as $w) {
                    if (str_contains(self::lower($v), $w)) {
                        return $info + ['found' => true, 'value' => $v];
                    }
                }
            }

            return $info + ['found' => false, 'why' => $values ? 'value_unclear' : 'no_values', 'values' => array_slice($values, 0, 20)];
        };

        if ($asked !== null && $asked !== '') {
            $prop = $props[strtoupper($asked)] ?? null;
            if (!$prop) {
                BulkGuard::refuse('unknown_property', "Infoblock #{$iblockId} has no property '{$asked}'.", ['property' => $asked, 'available' => array_slice(array_keys($props), 0, 40)]);
            }
            return $pick($prop, true);
        }
        foreach (self::KINDS[$kind]['codes'] as $code) {
            if (isset($props[$code])) {
                return $pick($props[$code], false);
            }
        }
        // a template that keeps all marks in one list («Хит», «Новинка», «Акция»)
        foreach ($props as $prop) {
            if ($prop['PROPERTY_TYPE'] === 'L' && (string)$prop['USER_TYPE'] === '') {
                $found = $pick($prop, false);
                if ($found['found'] && preg_match('/^(MARK|LABEL|STICKER|FLAG|HIT)/i', (string)$prop['CODE'])) {
                    return $found;
                }
            }
        }

        return ['found' => false, 'why' => 'no_property'];
    }

    /** @return array<int, true> elements of the list that carry the value */
    private static function flagged(int $iblockId, array $mark, array $ids): array
    {
        $out = [];
        if (!$ids || empty($mark['found'])) {
            return $out;
        }
        foreach (array_chunk($ids, 500) as $chunk) {
            $res = CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $chunk, 'PROPERTY_' . $mark['property'] . '_VALUE' => $mark['value']], false, false, ['ID']);
            while ($row = $res->Fetch()) {
                $out[(int)$row['ID']] = true;
            }
        }

        return $out;
    }

    /**
     * A plan for the marks and the order of goods, read only.
     *
     * Params: iblock_id, section_id (with subsections), days (sales period, 7..365, default 30),
     * by (revenue|quantity), hits (how many best sellers get «Хит», default 10), new_days (how
     * young a «Новинка» is, default 30), hit_property / new_property / sale_property (codes, else
     * found by the usual codes), sort_top (how many best sellers get an order, default 30),
     * sort_start, sort_step.
     */
    public static function plan(array $params): array
    {
        self::checkOrders();
        $iblockId = (int)($params['iblock_id'] ?? 0);
        if (!IblockService::isIblockAllowed($iblockId)) {
            BulkGuard::refuse('iblock_closed', "Access to infoblock #{$iblockId} is restricted.", ['iblock_id' => $iblockId]);
        }
        $days = max(7, min(365, (int)($params['days'] ?? 30)));
        $by = (string)($params['by'] ?? 'revenue');
        if (!in_array($by, ['revenue', 'quantity'], true)) {
            throw new SystemException("'by' must be 'revenue' or 'quantity'.");
        }
        $hits = max(1, min(100, (int)($params['hits'] ?? 10)));
        $newDays = max(1, min(365, (int)($params['new_days'] ?? 30)));
        $sortTop = max(1, min(self::BULK_LIMIT, (int)($params['sort_top'] ?? 30)));
        $sortStart = max(0, min(self::MAX_SORT, (int)($params['sort_start'] ?? 10)));
        $sortStep = max(1, min(1000, (int)($params['sort_step'] ?? 10)));
        $sectionId = (int)($params['section_id'] ?? 0);

        $filter = ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y'];
        if ($sectionId > 0) {
            if (!\CIBlockSection::GetList([], ['ID' => $sectionId, 'IBLOCK_ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N'], false, ['ID'])->Fetch()) {
                BulkGuard::refuse('section_not_found', "Section #{$sectionId} not found.", ['section_id' => $sectionId]);
            }
            $filter['SECTION_ID'] = $sectionId;
            $filter['INCLUDE_SUBSECTIONS'] = 'Y';
        }
        $elements = [];
        $scanComplete = true;
        $res = CIBlockElement::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], $filter, false, ['nTopCount' => self::SCAN + 1], ['ID', 'NAME', 'SORT', 'DATE_CREATE']);
        while ($row = $res->Fetch()) {
            if (count($elements) >= self::SCAN) {
                $scanComplete = false;
                break;
            }
            $elements[(int)$row['ID']] = [
                'id' => (int)$row['ID'],
                'name' => (string)$row['NAME'],
                'sort' => (int)$row['SORT'],
                'created' => MakeTimeStamp((string)$row['DATE_CREATE']),
                'units' => 0.0,
                'revenue' => 0.0,
            ];
        }
        $ids = array_keys($elements);

        // sales of the period; a size or colour sells its product
        $since = (new DateTime())->add('-' . $days . ' days');
        $res = BasketTable::getList([
            'select' => ['PRODUCT_ID', 'QTY', 'REVENUE'],
            'filter' => ['>ORDER_ID' => 0, '>=ORDER.DATE_INSERT' => $since, '=ORDER.CANCELED' => 'N'],
            'runtime' => [
                new ExpressionField('QTY', 'SUM(%s)', ['QUANTITY']),
                new ExpressionField('REVENUE', 'SUM(%s * %s)', ['PRICE', 'QUANTITY']),
            ],
            'group' => ['PRODUCT_ID'],
        ]);
        $sold = [];
        while ($row = $res->fetch()) {
            $sold[(int)$row['PRODUCT_ID']] = [(float)$row['QTY'], (float)$row['REVENUE']];
        }
        $parents = [];
        if ($sold && Loader::includeModule('catalog')) {
            foreach (array_chunk(array_keys($sold), 500) as $chunk) {
                foreach (\CCatalogSku::getProductList($chunk) ?: [] as $offerId => $row) {
                    $parents[(int)$offerId] = (int)$row['ID'];
                }
            }
        }
        foreach ($sold as $pid => [$qty, $sum]) {
            $id = $parents[$pid] ?? $pid;
            if (isset($elements[$id])) {
                $elements[$id]['units'] += $qty;
                $elements[$id]['revenue'] += $sum;
            }
        }
        $ranked = array_values(array_filter($elements, static fn($e) => $e['units'] > 0));
        $key = $by === 'revenue' ? 'revenue' : 'units';
        usort($ranked, static fn($a, $b) => $b[$key] <=> $a[$key] ?: $b['units'] <=> $a['units'] ?: $a['id'] <=> $b['id']);

        // the order: best sellers first, unsold goods keep theirs
        $sortPlan = [];
        $sortItems = [];
        foreach (array_slice($ranked, 0, $sortTop) as $i => $e) {
            $new = $sortStart + $i * $sortStep;
            $sortPlan[] = [
                'id' => $e['id'], 'name' => $e['name'], 'units' => $e['units'], 'revenue' => round($e['revenue'], 2),
                'old_sort' => $e['sort'], 'new_sort' => $new,
                'manual_sort' => $e['sort'] !== self::DEFAULT_SORT && $e['sort'] !== $new,
            ];
            if ($e['sort'] !== $new) {
                $sortItems[] = ['id' => $e['id'], 'sort' => $new];
            }
        }
        $lastNew = $sortPlan ? end($sortPlan)['new_sort'] : null;
        $planned = array_flip(array_column($sortPlan, 'id'));
        $above = [];
        $aboveTotal = 0;
        if ($lastNew !== null) {
            foreach ($elements as $e) {
                if (!isset($planned[$e['id']]) && $e['sort'] <= $lastNew) {
                    $aboveTotal++;
                    if (count($above) < 10) {
                        $above[] = ['id' => $e['id'], 'name' => $e['name'], 'sort' => $e['sort'], 'units' => $e['units']];
                    }
                }
            }
        }

        // the marks
        $stock = self::stockOf($iblockId, $ids);
        $young = time() - $newDays * 86400;
        $targets = [
            'hit' => array_column(array_slice($ranked, 0, $hits), 'id'),
            'new' => array_values(array_map(static fn($e) => $e['id'], array_filter($elements, static fn($e) => $e['created'] >= $young))),
            'sale' => [],
        ];
        $stale = array_filter($elements, static fn($e) => $e['units'] <= 0 && $e['created'] < $young && ($stock[$e['id']] ?? 0) > 0);
        uasort($stale, static fn($a, $b) => ($stock[$b['id']] ?? 0) <=> ($stock[$a['id']] ?? 0));
        $targets['sale'] = array_slice(array_keys($stale), 0, self::LIST_CAP);

        $marks = [];
        $steps = [];
        foreach (array_keys(self::KINDS) as $kind) {
            $mark = self::markProperty($iblockId, $kind, isset($params[$kind . '_property']) ? (string)$params[$kind . '_property'] : null);
            $entry = ['kind' => $kind] + $mark;
            if (!$mark['found']) {
                $marks[] = $entry;
                continue;
            }
            $has = self::flagged($iblockId, $mark, $ids);
            $want = array_flip($targets[$kind]);
            $add = array_values(array_filter($targets[$kind], static fn($id) => !isset($has[$id])));
            if ($kind === 'sale') {
                // the owner decides when a sale ends; only the sold-out ones are offered to unmark
                $remove = array_values(array_filter(array_keys($has), static fn($id) => ($stock[$id] ?? 0) <= 0));
            } else {
                $remove = array_values(array_filter(array_keys($has), static fn($id) => !isset($want[$id])));
            }
            $named = static fn(array $list) => array_map(static fn($id) => ['id' => $id, 'name' => $elements[$id]['name'], 'units' => $elements[$id]['units']], array_slice($list, 0, self::LIST_CAP));
            $entry += [
                'marked_now' => count($has),
                'add' => $named($add),
                'add_total' => count($add),
                'remove' => $named($remove),
                'remove_total' => count($remove),
                'keep_total' => count(array_filter(array_keys($has), static fn($id) => isset($want[$id]))),
            ];
            $marks[] = $entry;
            foreach (array_chunk($add, self::BULK_LIMIT) as $chunk) {
                $steps[] = ['tool' => 'bitrix_bulk_update_properties', 'arguments' => [
                    'iblock_id' => $iblockId, 'property' => $mark['property'], 'operation' => $mark['multiple'] ? 'append' : 'set',
                    'value' => $mark['value'], 'element_ids' => $chunk,
                ], 'kind' => $kind, 'does' => 'add'];
            }
            foreach (array_chunk($remove, self::BULK_LIMIT) as $chunk) {
                $steps[] = ['tool' => 'bitrix_bulk_update_properties', 'arguments' => [
                    'iblock_id' => $iblockId, 'property' => $mark['property'], 'operation' => $mark['multiple'] ? 'remove' : 'clear',
                    'element_ids' => $chunk,
                ] + ($mark['multiple'] ? ['value' => $mark['value']] : []), 'kind' => $kind, 'does' => 'remove'];
            }
        }
        if ($sortItems) {
            $steps[] = ['tool' => 'bitrix_bulk_set_sort', 'arguments' => ['iblock_id' => $iblockId, 'items' => $sortItems], 'kind' => 'sort', 'does' => 'order'];
        }

        $orders = 0;
        foreach ($ranked as $e) {
            $orders += $e['units'];
        }
        $notes = [];
        if (count($ranked) < 5) {
            $notes[] = 'few_sales';
        }
        if (array_filter($sortPlan, static fn($p) => $p['manual_sort'])) {
            $notes[] = 'manual_sort';
        }
        if ($aboveTotal) {
            $notes[] = 'unsold_above';
        }
        if (!$scanComplete) {
            $notes[] = 'scan_incomplete';
        }

        return [
            'iblock_id' => $iblockId,
            'section_id' => $sectionId ?: null,
            'days' => $days,
            'by' => $by,
            'new_days' => $newDays,
            'checked_products' => count($elements),
            'scan_complete' => $scanComplete,
            'sold_products' => count($ranked),
            'units_sold' => $orders,
            'sort_plan' => $sortPlan,
            'unsold_above' => $above,
            'unsold_above_total' => $aboveTotal,
            'marks' => $marks,
            'steps' => $steps,
            'notes' => $notes,
        ];
    }

    /** @return array<int, float> element id => goods in stock (its offers summed when it has them) */
    private static function stockOf(int $iblockId, array $ids): array
    {
        $out = [];
        if (!$ids || !Loader::includeModule('catalog')) {
            return $out;
        }
        $offerOf = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (\CCatalogSku::getOffersList($chunk, $iblockId, ['ACTIVE' => 'Y'], ['ID']) ?: [] as $productId => $offers) {
                foreach ($offers as $offer) {
                    $offerOf[(int)$offer['ID']] = (int)$productId;
                }
            }
        }
        foreach (array_chunk(array_merge($ids, array_keys($offerOf)), 500) as $chunk) {
            $res = \Bitrix\Catalog\ProductTable::getList(['select' => ['ID', 'QUANTITY', 'TYPE'], 'filter' => ['@ID' => $chunk]]);
            while ($row = $res->fetch()) {
                $id = (int)$row['ID'];
                if (isset($offerOf[$id])) {
                    $out[$offerOf[$id]] = ($out[$offerOf[$id]] ?? 0) + max(0.0, (float)$row['QUANTITY']);
                } elseif ((int)$row['TYPE'] !== 3) {
                    $out[$id] = ($out[$id] ?? 0) + max(0.0, (float)$row['QUANTITY']);
                }
            }
        }

        return $out;
    }

    // ----- the order of goods: a guarded bulk write ------------------------------------------

    /**
     * Give many elements their own sort value (lower stands first). Preview by default; the
     * plan hash must come back to apply; an element whose order was set by hand (not the default
     * 500) is suspicious and applied only on request; one undo puts all old values back.
     *
     * @param array<int, array{id?: mixed, sort?: mixed}> $items
     */
    public static function bulkSetSort(int $iblockId, array $items, bool $includeSuspicious = false, bool $dryRun = true, ?string $expectedPlan = null): array
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed.');
        }
        if (!IblockService::isIblockAllowed($iblockId)) {
            BulkGuard::refuse('iblock_closed', "Access to infoblock #{$iblockId} is restricted.", ['iblock_id' => $iblockId]);
        }
        $items = array_values($items);
        if (!$items) {
            BulkGuard::refuse('no_selection', 'Name the elements and their sort values.');
        }
        if (count($items) > self::BULK_LIMIT) {
            BulkGuard::refuse('too_many', 'Too many elements in one call.', ['cap' => self::BULK_LIMIT, 'given' => count($items)]);
        }
        $wanted = [];
        $lists = ['to_change' => [], 'unchanged' => [], 'cannot_change' => [], 'suspicious' => []];
        foreach ($items as $raw) {
            $raw = is_array($raw) ? $raw : [];
            $id = is_numeric($raw['id'] ?? null) ? (int)$raw['id'] : 0;
            $sort = $raw['sort'] ?? null;
            if ($id <= 0 || !is_numeric($sort) || (int)$sort != $sort || (int)$sort < 0 || (int)$sort > self::MAX_SORT) {
                BulkGuard::refuse('bad_sort', 'Each item needs an element id and a whole sort value from 0 to ' . self::MAX_SORT . '.', ['cap' => self::MAX_SORT]);
            }
            if (isset($wanted[$id])) {
                BulkGuard::refuse('duplicate_element', "Element #{$id} is named twice.", ['id' => $id]);
            }
            $wanted[$id] = (int)$sort;
        }
        $current = [];
        foreach (array_chunk(array_keys($wanted), 500) as $chunk) {
            $res = CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $chunk], false, false, ['ID', 'NAME', 'SORT']);
            while ($row = $res->Fetch()) {
                $current[(int)$row['ID']] = ['name' => (string)$row['NAME'], 'sort' => (int)$row['SORT']];
            }
        }
        $changes = [];
        foreach ($wanted as $id => $sort) {
            if (!isset($current[$id])) {
                $lists['cannot_change'][] = ['id' => $id, 'reason' => 'not_found'];
                continue;
            }
            $item = ['id' => $id, 'name' => $current[$id]['name'], 'old_sort' => $current[$id]['sort'], 'new_sort' => $sort];
            if ($current[$id]['sort'] === $sort) {
                $lists['unchanged'][] = $item;
                continue;
            }
            $changes[$id] = $item;
            if ($current[$id]['sort'] !== self::DEFAULT_SORT) {
                $lists['suspicious'][] = $item + ['warnings' => ['manual_sort']];
            } else {
                $lists['to_change'][] = $item;
            }
        }
        $apply = $includeSuspicious ? array_merge($lists['to_change'], $lists['suspicious']) : $lists['to_change'];
        usort($apply, static fn($a, $b) => $a['id'] <=> $b['id']);
        $plan = BulkGuard::planHash(array_map(static fn($i) => [$i['id'], $i['old_sort'], $i['new_sort']], $apply));

        $response = BulkGuard::response($dryRun, $lists, $apply, $includeSuspicious, count($wanted), 0);
        $response['iblock_id'] = $iblockId;
        $response['plan_hash'] = $plan;
        if ($dryRun) {
            return $response;
        }

        BulkGuard::checkPlan($expectedPlan, $plan);

        $applied = [];
        $failed = [];
        foreach ($apply as $item) {
            try {
                self::writeSort($item['id'], $item['new_sort']);
                $applied[] = ['id' => $item['id'], 'sort' => $item['old_sort']];
            } catch (\Throwable $e) {
                $failed[] = ['id' => $item['id'], 'name' => $item['name'], 'error' => SecurityService::publicError($e)];
            }
        }
        if ($applied) {
            ElementService::clearIblockTaggedCache($iblockId);
            $response['undo'] = UndoService::make(
                [['action' => 'restore_sort', 'params' => ['iblock_id' => $iblockId, 'items' => $applied]]],
                array_map(static fn($a) => 'element:' . $a['id'], $applied)
            );
        }
        $response['applied'] = count($applied);
        $response['failed'] = $failed;
        $response['message'] = 'Sort order changed for ' . count($applied) . ' of ' . count($apply) . ' elements.';

        return $response;
    }

    private static function writeSort(int $id, int $sort): void
    {
        $el = new CIBlockElement();
        if (!$el->Update($id, ActorService::stamp(['SORT' => $sort]), false, false, false)) {
            throw new SystemException(trim(strip_tags((string)$el->LAST_ERROR)) ?: 'The element was not saved.');
        }
    }

    /** Put old sort values back (used by undo). Items: [{id, sort}], only elements of this infoblock. */
    public static function restoreSort(int $iblockId, array $items): array
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed.');
        }
        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }
        if (count($items) > self::BULK_LIMIT) {
            throw new SystemException('Too many items to restore in one call.');
        }
        $owned = IblockService::elementIdsInIblock($iblockId, array_map(static fn($i) => (int)($i['id'] ?? 0), $items));
        $restored = 0;
        $failed = [];
        foreach ($items as $item) {
            $id = (int)($item['id'] ?? 0);
            $sort = (int)($item['sort'] ?? self::DEFAULT_SORT);
            if (!isset($owned[$id])) {
                $failed[] = ['id' => $id, 'error' => "Not found in infoblock #{$iblockId}."];
                continue;
            }
            try {
                self::writeSort($id, max(0, min(self::MAX_SORT, $sort)));
                $restored++;
            } catch (\Throwable $e) {
                $failed[] = ['id' => $id, 'error' => SecurityService::publicError($e)];
            }
        }
        if ($restored) {
            ElementService::clearIblockTaggedCache($iblockId);
        }

        return ['restored' => $restored, 'failed' => $failed, 'message' => "Sort order restored for {$restored} element(s)."];
    }
}
