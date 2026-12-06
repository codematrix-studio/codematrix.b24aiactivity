<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use Bitrix\Main\Type\DateTime;
use Bitrix\Sale\Internals\DiscountCouponTable;
use Bitrix\Sale\Internals\DiscountTable;

/**
 * Cart discounts and coupons of the online store (module sale).
 *
 * Closed by default (option allow_discounts). What the assistant may do:
 *   - read the discounts and their coupons;
 *   - create a SIMPLE discount: a percent or an amount off, for the whole cart, for sections or
 *     for products, optionally from an order total and for a period;
 *   - create coupons for a discount;
 *   - switch a discount or coupons on and off.
 * Nothing is deleted (switched off instead), and rules made by a person in the administrative
 * part are never rewritten: only their activity and period can change.
 *
 * Every change is a preview unless dry_run=false, and returns an undo block.
 */
class DiscountService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const XML_PREFIX = 'bxmcp_';
    private const MAX_PAGE = 50;
    private const MAX_SCOPE = 20;
    private const MAX_COUPONS = 100;
    private const MAX_PERCENT = 99;
    /** A fixed amount off is never bigger than this, whatever the prices (in the site's currency). */
    private const MAX_AMOUNT = 1000000;
    private const COUPON_TYPES = [
        'order' => DiscountCouponTable::TYPE_ONE_ORDER,
        'item' => DiscountCouponTable::TYPE_BASKET_ROW,
        'multi' => DiscountCouponTable::TYPE_MULTI_ORDER,
    ];
    private const COUPON_TYPE_NAMES = [
        'order' => 'works once, for one order',
        'item' => 'works once, for one item of one order',
        'multi' => 'works many times',
    ];

    private static function gate(): void
    {
        if (Option::get(self::MODULE_ID, 'allow_discounts', 'N') !== 'Y') {
            throw new SystemException(
                'Discounts and coupons are disabled. The site administrator can enable them in the settings of the yurich.bxmcp module.'
            );
        }
        if (!Loader::includeModule('sale')) {
            throw new SystemException('Module sale (online store) is not installed.');
        }
    }

    private static function isDryRun(array $params): bool
    {
        return !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
    }

    private static function date($value): ?string
    {
        if ($value instanceof \Bitrix\Main\Type\Date) {
            return $value->format('Y-m-d H:i');
        }
        return null;
    }

    /** 'YYYY-MM-DD' (or with HH:MM) from the assistant => DateTime of the site; null clears. */
    private static function parseDate($value, string $name, bool $endOfDay): ?DateTime
    {
        if ($value === null || $value === '') {
            return null;
        }
        $value = trim((string)(is_scalar($value) ? $value : ''));
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?$/', $value, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new SystemException("'{$name}' must be a date like 2026-12-31 or 2026-12-31 18:00.");
        }
        $time = isset($m[4]) ? "{$m[4]}:{$m[5]}:00" : ($endOfDay ? '23:59:59' : '00:00:00');

        return new DateTime("{$m[1]}-{$m[2]}-{$m[3]} {$time}", 'Y-m-d H:i:s');
    }

    private static function text($value, string $name, int $max, bool $required): string
    {
        $value = is_scalar($value) && !is_bool($value) ? trim((string)$value) : '';
        if ($value === '' && $required) {
            throw new SystemException("'{$name}' is required.");
        }
        if (mb_strlen($value) > $max) {
            throw new SystemException("'{$name}' is longer than {$max} characters.");
        }
        if (preg_match('/[<>]/', $value) || preg_match('/[\x00-\x1F]/', $value)) {
            throw new SystemException("'{$name}': plain text only.");
        }
        return $value;
    }

    private static function siteId(array $params): string
    {
        $siteId = trim((string)($params['site_lid'] ?? ''));
        if ($siteId !== '') {
            if (!\CSite::GetByID($siteId)->Fetch()) {
                throw new SystemException("Site '{$siteId}' not found.");
            }
            return $siteId;
        }
        return (string)\CSite::GetDefSite();
    }

    private static function load(int $id): array
    {
        $row = $id > 0 ? DiscountTable::getList([
            'select' => ['ID', 'NAME', 'ACTIVE', 'LID', 'CURRENCY', 'PRIORITY', 'SORT', 'LAST_DISCOUNT', 'USE_COUPONS',
                'ACTIVE_FROM', 'ACTIVE_TO', 'XML_ID', 'CONDITIONS_LIST', 'ACTIONS_LIST'],
            'filter' => ['=ID' => $id],
        ])->fetch() : null;
        if (!$row) {
            throw new SystemException("Discount #{$id} not found.");
        }
        return $row;
    }

    private static function ownedByAssistant(array $row): bool
    {
        return str_starts_with((string)($row['XML_ID'] ?? ''), self::XML_PREFIX);
    }

    /** What the rule does, in words, when it is one of the simple shapes; otherwise said so. */
    private static function summary(array $row): string
    {
        $act = $row['ACTIONS_LIST']['CHILDREN'][0] ?? null;
        if (!is_array($act) || ($act['CLASS_ID'] ?? '') !== 'ActSaleBsktGrp' || count($row['ACTIONS_LIST']['CHILDREN']) !== 1) {
            return 'a rule made in the administrative part (its conditions are not shown here)';
        }
        $data = $act['DATA'] ?? [];
        $value = (float)($data['Value'] ?? 0);
        $unit = (string)($data['Unit'] ?? '');
        $kind = ($data['Type'] ?? '') === 'Discount' ? 'off' : 'extra charge';
        $what = $unit === 'Perc' ? "{$value}% {$kind}" : ("{$value} {$row['CURRENCY']} {$kind}" . ($unit === 'CurAll' ? ' the whole cart' : ' each item'));
        $sections = [];
        $products = [];
        $other = false;
        foreach ((array)($act['CHILDREN'] ?? []) as $child) {
            $v = $child['DATA']['value'] ?? null;
            if (($child['CLASS_ID'] ?? '') === 'CondIBSection') {
                $sections = array_merge($sections, (array)$v);
            } elseif (($child['CLASS_ID'] ?? '') === 'CondIBElement') {
                $products = array_merge($products, (array)$v);
            } else {
                $other = true;
            }
        }
        if ($sections) {
            $what .= ' for sections ' . implode(', ', $sections);
        }
        if ($products) {
            $what .= ' for products ' . implode(', ', $products);
        }
        if (!$sections && !$products && !$other) {
            $what .= ' for every product';
        }
        foreach ((array)($row['CONDITIONS_LIST']['CHILDREN'] ?? []) as $cond) {
            if (($cond['CLASS_ID'] ?? '') === 'CondBsktAmtGroup' && empty($cond['CHILDREN'])) {
                $what .= ', when the cart is ' . (float)($cond['DATA']['Value'] ?? 0) . " {$row['CURRENCY']} or more";
            } else {
                $other = true;
            }
        }

        return $what . ($other ? ' (plus conditions set in the administrative part)' : '');
    }

    private static function describe(array $row, ?int $coupons = null): array
    {
        $out = [
            'discount_id' => (int)$row['ID'],
            'name' => (string)$row['NAME'],
            'active' => $row['ACTIVE'] === 'Y',
            'active_from' => self::date($row['ACTIVE_FROM']),
            'active_to' => self::date($row['ACTIVE_TO']),
            'site_lid' => (string)$row['LID'],
            'priority' => (int)$row['PRIORITY'],
            'stops_other_discounts' => $row['LAST_DISCOUNT'] === 'Y',
            'needs_coupon' => $row['USE_COUPONS'] === 'Y',
            'made_by_assistant' => self::ownedByAssistant($row),
            'what' => self::summary($row),
        ];
        if ($coupons !== null) {
            $out['coupons'] = $coupons;
        }
        return $out;
    }

    // ---------------------------------------------------------------- reading

    public static function listDiscounts(array $params): array
    {
        self::gate();
        $limit = max(1, min(self::MAX_PAGE, (int)($params['limit'] ?? 20)));
        $page = max(1, (int)($params['page'] ?? 1));
        $filter = [];
        if (isset($params['active'])) {
            $filter['=ACTIVE'] = $params['active'] ? 'Y' : 'N';
        }
        $total = (int)DiscountTable::getCount($filter);
        $rows = DiscountTable::getList([
            'select' => ['ID', 'NAME', 'ACTIVE', 'LID', 'CURRENCY', 'PRIORITY', 'SORT', 'LAST_DISCOUNT', 'USE_COUPONS',
                'ACTIVE_FROM', 'ACTIVE_TO', 'XML_ID', 'CONDITIONS_LIST', 'ACTIONS_LIST'],
            'filter' => $filter,
            'order' => ['PRIORITY' => 'DESC', 'SORT' => 'ASC', 'ID' => 'ASC'],
            'limit' => $limit,
            'offset' => ($page - 1) * $limit,
        ])->fetchAll();

        $out = [];
        foreach ($rows as $row) {
            $out[] = self::describe($row, (int)DiscountCouponTable::getCount(['=DISCOUNT_ID' => (int)$row['ID']]));
        }

        return [
            'discounts' => $out,
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int)ceil($total / $limit)),
            'order_note' => 'Discounts apply from the highest priority down; one marked stops_other_discounts ends the chain.',
        ];
    }

    private static function describeCoupon(array $c): array
    {
        $type = array_search((int)$c['TYPE'], self::COUPON_TYPES, true);
        return [
            'coupon_id' => (int)$c['ID'],
            'code' => (string)$c['COUPON'],
            'active' => $c['ACTIVE'] === 'Y',
            'type' => $type === false ? 'other' : $type,
            'used' => (int)$c['USE_COUNT'],
            'max_use' => (int)$c['MAX_USE'],
            'active_from' => self::date($c['ACTIVE_FROM']),
            'active_to' => self::date($c['ACTIVE_TO']),
            'description' => (string)($c['DESCRIPTION'] ?? ''),
        ];
    }

    public static function getDiscount(array $params): array
    {
        self::gate();
        $row = self::load((int)($params['discount_id'] ?? 0));
        $id = (int)$row['ID'];
        $limit = max(1, min(self::MAX_PAGE, (int)($params['coupons_limit'] ?? 50)));
        $total = (int)DiscountCouponTable::getCount(['=DISCOUNT_ID' => $id]);
        $coupons = DiscountCouponTable::getList([
            'select' => ['ID', 'COUPON', 'ACTIVE', 'TYPE', 'USE_COUNT', 'MAX_USE', 'ACTIVE_FROM', 'ACTIVE_TO', 'DESCRIPTION'],
            'filter' => ['=DISCOUNT_ID' => $id],
            'order' => ['ID' => 'DESC'],
            'limit' => $limit,
        ])->fetchAll();

        return self::describe($row, $total) + [
            'coupon_list' => array_map([self::class, 'describeCoupon'], $coupons),
            'coupon_types' => self::COUPON_TYPE_NAMES,
        ];
    }

    // --------------------------------------------------------------- creating

    /** @return int[] ids that exist and sit in infoblocks open for the assistant */
    private static function scopeIds($ids, string $name, bool $sections): array
    {
        if ($ids === null || $ids === []) {
            return [];
        }
        if (!is_array($ids) || array_values($ids) !== $ids) {
            throw new SystemException("'{$name}' must be a list of ids.");
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (count($ids) > self::MAX_SCOPE) {
            throw new SystemException("'{$name}': no more than " . self::MAX_SCOPE . ' at once.');
        }
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('The iblock module is not installed.');
        }
        foreach ($ids as $id) {
            $row = $sections
                ? \CIBlockSection::GetList([], ['ID' => $id, 'CHECK_PERMISSIONS' => 'N'], false, ['ID', 'IBLOCK_ID'])->Fetch()
                : \CIBlockElement::GetList([], ['ID' => $id, 'CHECK_PERMISSIONS' => 'N'], false, ['nTopCount' => 1], ['ID', 'IBLOCK_ID'])->Fetch();
            if (!$row || !IblockService::isIblockAllowed((int)$row['IBLOCK_ID'])) {
                throw new SystemException(($sections ? 'Section' : 'Product') . " #{$id} not found in the infoblocks open for the assistant.");
            }
        }
        return $ids;
    }

    /** Products of the listed sections looked at for the lowest price, at most. */
    private const MAX_SECTION_PRODUCTS = 5000;

    /**
     * The items a discount for these products or sections applies to: the products (those of the
     * sections with subsections) and their offers from open infoblocks. Null when there are too many
     * products to look at.
     *
     * @param int[] $products
     * @param int[] $sections
     * @return array{products:int[], all:int[]}|null
     */
    private static function scopeItems(array $products, array $sections): ?array
    {
        if (!Loader::includeModule('catalog') || !Loader::includeModule('iblock')) {
            return null;
        }
        $ids = $products;
        if ($sections) {
            $res = \CIBlockElement::GetList(
                [],
                ['SECTION_ID' => $sections, 'INCLUDE_SUBSECTIONS' => 'Y', 'CHECK_PERMISSIONS' => 'N'],
                false,
                ['nTopCount' => self::MAX_SECTION_PRODUCTS + 1],
                ['ID']
            );
            while ($row = $res->Fetch()) {
                $ids[] = (int)$row['ID'];
            }
            if (count($ids) > self::MAX_SECTION_PRODUCTS) {
                return null;
            }
        }
        // a discount on a product applies to its offers too: a listed offer brings its product along, so a
        // discount on the product and another on the offer are seen as covering the same item
        foreach ($products as $id) {
            $parent = \CCatalogSku::GetProductInfo((int)$id);
            if (is_array($parent) && (int)($parent['ID'] ?? 0) > 0) {
                $ids[] = (int)$parent['ID'];
            }
        }
        $ids = array_values(array_unique($ids));
        $all = $ids;
        foreach (array_chunk($ids, 500) as $chunk) {
            $offers = \CCatalogSku::getOffersList($chunk, 0, [], ['ID', 'IBLOCK_ID']);
            foreach (is_array($offers) ? $offers : [] as $list) {
                foreach ((array)$list as $offerId => $offer) {
                    // offers of a closed infoblock are not looked at
                    if (IblockService::isIblockAllowed((int)($offer['IBLOCK_ID'] ?? 0))) {
                        $all[] = (int)$offerId;
                    }
                }
            }
        }

        return ['products' => $ids, 'all' => array_values(array_unique($all))];
    }

    /**
     * The lowest price above 0 among the items, in the discount's currency. Only the prices buyers
     * see count: the price type the owner marked as the purchase one is never looked at, so the
     * answer says nothing about it. Prices in another currency are converted (module currency) or,
     * without it, refused. 0 when no price is found. $items null: every item of the catalogue.
     *
     * @param int[]|null $items
     */
    private static function lowestPrice(?array $items, string $currency): float
    {
        if ($items === [] || !Loader::includeModule('catalog')) {
            return 0.0;
        }
        $purchaseType = PriceGuard::purchaseTypeId();
        $lowest = 0.0;
        foreach ($items === null ? [null] : array_chunk($items, 500) as $chunk) {
            $filter = ['>PRICE' => 0];
            if ($chunk !== null) {
                $filter['@PRODUCT_ID'] = $chunk;
            }
            if ($purchaseType > 0) {
                $filter['!=CATALOG_GROUP_ID'] = $purchaseType;
            }
            $res = \Bitrix\Catalog\PriceTable::getList([
                'select' => ['CURRENCY', 'MIN_PRICE'],
                'filter' => $filter,
                'runtime' => [new \Bitrix\Main\ORM\Fields\ExpressionField('MIN_PRICE', 'MIN(%s)', 'PRICE')],
                'group' => ['CURRENCY'],
            ]);
            while ($row = $res->fetch()) {
                $price = (float)$row['MIN_PRICE'];
                $cur = (string)$row['CURRENCY'];
                if ($cur !== $currency) {
                    if (!Loader::includeModule('currency')) {
                        throw new SystemException(
                            "Some of the listed items have prices in {$cur}, the discount is in {$currency}, and the currency module is not installed to compare them. "
                            . 'Make a percent discount instead. Nothing was created.'
                        );
                    }
                    $price = (float)\CCurrencyRates::ConvertCurrency($price, $cur, $currency);
                }
                if ($price > 0 && ($lowest <= 0 || $price < $lowest)) {
                    $lowest = $price;
                }
            }
        }

        return $lowest;
    }

    /** An amount in one currency in another; refused when the currency module is not there to convert. */
    private static function toCurrency(float $amount, string $from, string $to): float
    {
        if ($from === '' || $from === $to || $amount == 0.0) {
            return $amount;
        }
        if (!Loader::includeModule('currency')) {
            throw new SystemException(
                "A discount in {$from} works on the same items, the check is in {$to}, and the currency module is not installed to compare them. Nothing was changed."
            );
        }
        return (float)\CCurrencyRates::ConvertCurrency($amount, $from, $to);
    }

    /**
     * What a discount takes off: the percents and fixed amounts of its basket actions, and the items
     * they are for. A condition this check does not read means every item (to be safe).
     *
     * @return array{perc: float, fixed: float, products: int[], sections: int[], every: bool}
     */
    private static function effect(array $row): array
    {
        $out = ['perc' => 0.0, 'fixed' => 0.0, 'products' => [], 'sections' => [], 'every' => false];
        foreach ((array)($row['ACTIONS_LIST']['CHILDREN'] ?? []) as $act) {
            if (($act['CLASS_ID'] ?? '') !== 'ActSaleBsktGrp' || ($act['DATA']['Type'] ?? '') !== 'Discount') {
                continue;
            }
            $value = max(0.0, (float)($act['DATA']['Value'] ?? 0));
            if (($act['DATA']['Unit'] ?? '') === 'Perc') {
                $out['perc'] += $value;
            } else {
                $out['fixed'] += $value;
            }
            $children = (array)($act['CHILDREN'] ?? []);
            if (!$children) {
                $out['every'] = true;
            }
            foreach ($children as $child) {
                $class = (string)($child['CLASS_ID'] ?? '');
                $values = array_map('intval', (array)($child['DATA']['value'] ?? []));
                if ((string)($child['DATA']['logic'] ?? 'Equal') !== 'Equal' || !in_array($class, ['CondIBElement', 'CondIBSection'], true)) {
                    $out['every'] = true;
                } elseif ($class === 'CondIBElement') {
                    $out['products'] = array_merge($out['products'], $values);
                } else {
                    $out['sections'] = array_merge($out['sections'], $values);
                }
            }
        }
        $out['products'] = array_values(array_unique(array_filter($out['products'])));
        $out['sections'] = array_values(array_unique(array_filter($out['sections'])));

        return $out;
    }

    /**
     * Every active discount of the site (not over yet, whenever it starts, with or without a coupon)
     * whose basket action takes money off the given items: a rule for every product, for one of these
     * products or offers, for a section one of the products is in, or with conditions this check does
     * not read (counted as covering, to be safe). All of them are read, page by page. $items null:
     * every item. Returns what they take off together, fixed amounts in $currency.
     *
     * @param array{products:int[], all:int[]}|null $items
     * @return array{perc: float, fixed: float, found: array<int, string>}
     */
    private static function stackedDiscounts(string $siteId, ?array $items, int $excludeId, string $currency): array
    {
        $now = new DateTime();
        $out = ['perc' => 0.0, 'fixed' => 0.0, 'found' => []];
        $lastId = 0;
        do {
            $rows = DiscountTable::getList([
                'select' => ['ID', 'NAME', 'CURRENCY', 'ACTIONS_LIST'],
                'filter' => [
                    '=ACTIVE' => 'Y',
                    '=LID' => $siteId,
                    '>ID' => $lastId,
                    ['LOGIC' => 'OR', ['=ACTIVE_TO' => null], ['>=ACTIVE_TO' => $now]],
                ],
                'order' => ['ID' => 'ASC'],
                'limit' => 500,
            ])->fetchAll();
            foreach ($rows as $row) {
                $lastId = (int)$row['ID'];
                if ($lastId === $excludeId) {
                    continue;
                }
                foreach ((array)($row['ACTIONS_LIST']['CHILDREN'] ?? []) as $act) {
                    if (($act['CLASS_ID'] ?? '') !== 'ActSaleBsktGrp' || ($act['DATA']['Type'] ?? '') !== 'Discount') {
                        continue;
                    }
                    if (!self::actionCovers((array)($act['CHILDREN'] ?? []), $items)) {
                        continue;
                    }
                    $value = max(0.0, (float)($act['DATA']['Value'] ?? 0));
                    if (($act['DATA']['Unit'] ?? '') === 'Perc') {
                        $out['perc'] += $value;
                    } else {
                        $out['fixed'] += self::toCurrency($value, (string)$row['CURRENCY'], $currency);
                    }
                    $out['found'][$lastId] = (string)$row['NAME'];
                }
            }
        } while (count($rows) === 500);

        return $out;
    }

    /**
     * Two discounts on one item add up. Refused when this one ($perc percent and $fixed off each
     * item) together with every other active discount on the same items would take more than
     * MAX_PERCENT of the lowest price buyers see among them. Percents are counted on the full price
     * and amounts are added, the worst case.
     *
     * @param array{products:int[], all:int[]}|null $items
     */
    private static function assertNoStacking(string $siteId, string $currency, ?array $items, float $perc, float $fixed, int $excludeId, string $outcome): void
    {
        if ($perc <= 0 && $fixed <= 0) {
            return;
        }
        $others = self::stackedDiscounts($siteId, $items, $excludeId, $currency);
        if (!$others['found']) {
            return;
        }
        $totalPerc = $perc + $others['perc'];
        $totalFixed = $fixed + $others['fixed'];
        $what = [];
        if ($others['perc'] > 0) {
            $what[] = round($others['perc'], 2) . '%';
        }
        if ($others['fixed'] > 0) {
            $what[] = round($others['fixed'], 2) . " {$currency} fixed-amount";
        }
        $head = 'The same items already have active discount(s): ' . self::describeCovering($others['found'])
            . ' (' . (implode(' and ', $what) ?: 'nothing') . ' off in total). ';
        if ($totalFixed <= 0) {
            if ($totalPerc > self::MAX_PERCENT) {
                throw new SystemException(
                    $head . 'Together with this one they take ' . round($totalPerc, 2) . '% off, more than ' . self::MAX_PERCENT
                    . '%: an item could become free, so it is not done through the assistant. Switch a discount off first or make this one smaller. ' . $outcome
                );
            }
            return;
        }
        $lowest = self::lowestPrice($items === null ? null : $items['all'], $currency);
        if ($lowest <= 0) {
            throw new SystemException(
                $head . 'No prices were found for the items to check what they take off together, so it is not done through the assistant. '
                . 'Switch a discount off first. ' . $outcome
            );
        }
        $total = round($lowest * $totalPerc / 100 + $totalFixed, 2);
        if ($total > round($lowest * self::MAX_PERCENT / 100, 2)) {
            throw new SystemException(
                $head . "Together with this one they could take {$total} {$currency} off an item that costs {$lowest} {$currency}, more than "
                . self::MAX_PERCENT . '% of its price: it would become free, so it is not done through the assistant. '
                . 'Switch a discount off first or make this one smaller. ' . $outcome
            );
        }
    }

    /** @param array{products:int[], all:int[]}|null $items */
    private static function actionCovers(array $children, ?array $items): bool
    {
        if (!$children || $items === null) {
            return true;
        }
        $sections = [];
        foreach ($children as $child) {
            $class = (string)($child['CLASS_ID'] ?? '');
            $logic = (string)($child['DATA']['logic'] ?? 'Equal');
            $values = array_map('intval', (array)($child['DATA']['value'] ?? []));
            if ($logic !== 'Equal' || !in_array($class, ['CondIBElement', 'CondIBSection'], true)) {
                return true; // a condition this check does not read
            }
            if ($class === 'CondIBElement' && array_intersect($values, $items['all'])) {
                return true;
            }
            if ($class === 'CondIBSection') {
                $sections = array_merge($sections, $values);
            }
        }
        if ($sections && $items['products']) {
            $res = \CIBlockElement::GetList(
                [],
                ['ID' => $items['products'], 'SECTION_ID' => array_values(array_unique($sections)), 'INCLUDE_SUBSECTIONS' => 'Y', 'CHECK_PERMISSIONS' => 'N'],
                false,
                ['nTopCount' => 1],
                ['ID']
            );
            if ($res->Fetch()) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int, string> $found */
    private static function describeCovering(array $found): string
    {
        $out = [];
        foreach ($found as $id => $name) {
            $out[] = "#{$id} «{$name}»";
        }
        return implode(', ', $out);
    }

    private static function couponCode($value): string
    {
        $code = trim((string)(is_scalar($value) ? $value : ''));
        if (!preg_match('/^[A-Za-z0-9_\-]{4,32}$/', $code)) {
            throw new SystemException("Coupon code '{$code}': 4 to 32 Latin letters, digits, - and _.");
        }
        if (DiscountCouponTable::getList(['select' => ['ID'], 'filter' => ['=COUPON' => $code], 'limit' => 1])->fetch()) {
            throw new SystemException("Coupon '{$code}' already exists.");
        }
        return $code;
    }

    private static function couponFields(array $params): array
    {
        $type = strtolower(trim((string)($params['coupon_type'] ?? 'multi')));
        if (!isset(self::COUPON_TYPES[$type])) {
            throw new SystemException("'coupon_type' is one of: " . implode(', ', array_keys(self::COUPON_TYPES)) . '.');
        }
        $maxUse = (int)($params['max_use'] ?? 0);
        if ($maxUse < 0 || $maxUse > 1000000) {
            throw new SystemException("'max_use' is 0 (no limit) or a positive number.");
        }
        if ($maxUse > 0 && $type !== 'multi') {
            throw new SystemException("'max_use' is for coupon_type 'multi' only: the other types work once.");
        }
        $from = self::parseDate($params['coupon_active_from'] ?? null, 'coupon_active_from', false);
        $to = self::parseDate($params['coupon_active_to'] ?? null, 'coupon_active_to', true);
        if ($from && $to && $from->getTimestamp() > $to->getTimestamp()) {
            throw new SystemException("'coupon_active_from' is later than 'coupon_active_to'.");
        }

        return [
            'type' => $type,
            'fields' => [
                'TYPE' => self::COUPON_TYPES[$type],
                'MAX_USE' => $type === 'multi' ? $maxUse : 0,
                'ACTIVE' => 'Y',
                'ACTIVE_FROM' => $from,
                'ACTIVE_TO' => $to,
                'DESCRIPTION' => self::text($params['coupon_description'] ?? '', 'coupon_description', 255, false) ?: 'Создан ИИ-ассистентом через модуль bxmcp.',
            ],
            'plan' => [
                'type' => $type,
                'type_means' => self::COUPON_TYPE_NAMES[$type],
                'max_use' => $type === 'multi' ? ($maxUse ?: 'no limit') : 1,
                'active_from' => $from ? $from->format('Y-m-d H:i') : null,
                'active_to' => $to ? $to->format('Y-m-d H:i') : null,
            ],
        ];
    }

    private static function addCoupon(int $discountId, string $code, array $fields): int
    {
        $r = DiscountCouponTable::add(['DISCOUNT_ID' => $discountId, 'COUPON' => $code] + $fields);
        if (!$r->isSuccess()) {
            throw new SystemException("Coupon '{$code}' was not created: " . implode('; ', $r->getErrorMessages()));
        }
        return (int)$r->getId();
    }

    /**
     * A simple cart discount: `kind` percent or amount, `value`, optionally for `section_ids` or
     * `product_ids`, from `min_order_sum`, for a period, and optionally only with a coupon.
     */
    public static function createDiscount(array $params): array
    {
        self::gate();
        $name = self::text($params['name'] ?? '', 'name', 255, true);
        $kind = strtolower(trim((string)($params['kind'] ?? '')));
        if (!in_array($kind, ['percent', 'amount'], true)) {
            throw new SystemException("'kind' is 'percent' or 'amount'.");
        }
        if (!is_numeric($params['value'] ?? null) || is_bool($params['value'])) {
            throw new SystemException("'value' must be a number.");
        }
        $value = round((float)$params['value'], 2);
        if ($value <= 0) {
            throw new SystemException("'value' must be greater than 0.");
        }
        if ($kind === 'percent' && $value > self::MAX_PERCENT) {
            throw new SystemException('A percent discount is at most ' . self::MAX_PERCENT . '%.');
        }
        $siteId = self::siteId($params);
        $currency = (string)\Bitrix\Sale\Internals\SiteCurrencyTable::getSiteCurrency($siteId);
        if ($currency === '') {
            $currency = (string)\Bitrix\Currency\CurrencyManager::getBaseCurrency();
        }

        $sections = self::scopeIds($params['section_ids'] ?? null, 'section_ids', true);
        $products = self::scopeIds($params['product_ids'] ?? null, 'product_ids', false);
        if ($sections && $products) {
            throw new SystemException("Give 'section_ids' or 'product_ids', not both: make two discounts instead.");
        }
        $minSum = 0.0;
        if (isset($params['min_order_sum']) && $params['min_order_sum'] !== null) {
            if (!is_numeric($params['min_order_sum']) || (float)$params['min_order_sum'] < 0) {
                throw new SystemException("'min_order_sum' must be a number, 0 or more.");
            }
            $minSum = round((float)$params['min_order_sum'], 2);
        }
        if ($kind === 'amount') {
            // a fixed amount off the whole cart makes any cheaper cart free: a fixed amount is taken off
            // each listed item only, and never reaches 99% of the cheapest of them (no price is named)
            if (!$sections && !$products) {
                throw new SystemException(
                    'A fixed amount off the whole cart is not created through the assistant: it would make any cheaper cart free. '
                    . "Give 'product_ids' or 'section_ids' (the amount comes off each of those items), or make a percent discount. Nothing was created."
                );
            }
            $items = self::scopeItems($products, $sections);
            $lowest = $items === null ? 0.0 : self::lowestPrice($items['all'], $currency);
            if ($lowest <= 0) {
                throw new SystemException(
                    'No prices were found for the listed items (or there are too many of them to check): a fixed amount off them cannot be checked. '
                    . 'Make a percent discount instead. Nothing was created.'
                );
            }
            if ($value > min(round($lowest * self::MAX_PERCENT / 100, 2), (float)self::MAX_AMOUNT)) {
                throw new SystemException(
                    'This fixed discount reaches ' . self::MAX_PERCENT . '% of the price of the cheapest listed item: it would make it free. '
                    . 'Make the amount smaller or make a percent discount. Nothing was created.'
                );
            }
        } else {
            $items = ($sections || $products) ? self::scopeItems($products, $sections) : null;
        }
        // two discounts on one item add up: together they never reach MAX_PERCENT of its price
        self::assertNoStacking($siteId, $currency, $items, $kind === 'percent' ? $value : 0.0, $kind === 'amount' ? $value : 0.0, 0, 'Nothing was created.');
        $from = self::parseDate($params['active_from'] ?? null, 'active_from', false);
        $to = self::parseDate($params['active_to'] ?? null, 'active_to', true);
        if ($from && $to && $from->getTimestamp() > $to->getTimestamp()) {
            throw new SystemException("'active_from' is later than 'active_to'.");
        }
        if ($to && $to->getTimestamp() < time()) {
            throw new SystemException("'active_to' is in the past: the discount would never work.");
        }
        $priority = max(1, min(1000, (int)($params['priority'] ?? 1)));
        $stops = ($params['stops_other_discounts'] ?? false) === true;

        $coupon = null;
        if (isset($params['coupon_code']) && trim((string)$params['coupon_code']) !== '') {
            $coupon = ['code' => self::couponCode($params['coupon_code'])] + self::couponFields($params);
        }

        $scope = [];
        foreach ($sections as $id) {
            $scope[] = ['CLASS_ID' => 'CondIBSection', 'DATA' => ['logic' => 'Equal', 'value' => $id]];
        }
        foreach ($products as $id) {
            $scope[] = ['CLASS_ID' => 'CondIBElement', 'DATA' => ['logic' => 'Equal', 'value' => $id]];
        }
        $actions = [
            'CLASS_ID' => 'CondGroup',
            'DATA' => ['All' => 'AND'],
            'CHILDREN' => [[
                'CLASS_ID' => 'ActSaleBsktGrp',
                'DATA' => [
                    'Type' => 'Discount',
                    'Value' => $value,
                    'Unit' => $kind === 'percent' ? 'Perc' : 'CurEach',
                    'Max' => 0,
                    'All' => count($scope) > 1 ? 'OR' : 'AND',
                    'True' => 'True',
                ],
                'CHILDREN' => $scope,
            ]],
        ];
        $conditions = ['CLASS_ID' => 'CondGroup', 'DATA' => ['All' => 'AND', 'True' => 'True'], 'CHILDREN' => []];
        if ($minSum > 0) {
            $conditions['CHILDREN'][] = [
                'CLASS_ID' => 'CondBsktAmtGroup',
                'DATA' => ['logic' => 'EqGr', 'Value' => $minSum, 'All' => 'AND'],
                'CHILDREN' => [],
            ];
        }

        $warnings = [];
        if ($kind === 'percent' && $value >= 50) {
            $warnings[] = "A discount of {$value}% is large: check that this is what was meant.";
        }
        if ($kind === 'amount') {
            $warnings[] = "{$value} {$currency} comes off each listed item in the cart: check that this is what was meant.";
        }
        $others = (int)DiscountTable::getCount(['=ACTIVE' => 'Y', '=LID' => $siteId]);
        if ($others > 0) {
            $warnings[] = "The site already has {$others} active discount(s): they apply by priority, and one that stops the others can keep this one from working (see bitrix_list_discounts).";
        }
        if (!$coupon) {
            $warnings[] = 'Without a coupon the discount works for every buyer as soon as it is created' . ($from ? ' and the period starts' : '') . '.';
        }

        $plan = [
            'name' => $name,
            'what' => ($kind === 'percent' ? "{$value}% off" : "{$value} {$currency} off each item")
                . ($sections ? ' for sections ' . implode(', ', $sections) : '')
                . ($products ? ' for products ' . implode(', ', $products) : '')
                . (!$sections && !$products ? ' for every product' : '')
                . ($minSum > 0 ? ", when the cart is {$minSum} {$currency} or more" : ''),
            'site_lid' => $siteId,
            'active_from' => $from ? $from->format('Y-m-d H:i') : null,
            'active_to' => $to ? $to->format('Y-m-d H:i') : null,
            'priority' => $priority,
            'stops_other_discounts' => $stops,
            'for' => 'every buyer' . ($coupon ? ' who enters the coupon' : ''),
        ];
        if ($coupon) {
            $plan['coupon'] = ['code' => $coupon['code']] + $coupon['plan'];
        }
        if (self::isDryRun($params)) {
            return ['dry_run' => true, 'will_create' => $plan, 'warnings' => $warnings];
        }

        $id = (int)\CSaleDiscount::Add([
            'LID' => $siteId,
            'NAME' => $name,
            'CURRENCY' => $currency,
            'ACTIVE' => 'Y',
            'ACTIVE_FROM' => $from ? $from->toString() : '',
            'ACTIVE_TO' => $to ? $to->toString() : '',
            'SORT' => 100,
            'PRIORITY' => $priority,
            'LAST_DISCOUNT' => $stops ? 'Y' : 'N',
            'LAST_LEVEL_DISCOUNT' => 'N',
            'XML_ID' => self::XML_PREFIX . bin2hex(random_bytes(6)),
            'CONDITIONS' => $conditions,
            'ACTIONS' => $actions,
            'USER_GROUPS' => [2],
        ]);
        if ($id <= 0) {
            global $APPLICATION;
            $ex = $APPLICATION->GetException();
            throw new SystemException('Bitrix did not create the discount: ' . ($ex ? strip_tags($ex->GetString()) : 'unknown error'));
        }
        $couponId = null;
        if ($coupon) {
            $couponId = self::addCoupon($id, $coupon['code'], $coupon['fields']);
        }

        return [
            'dry_run' => false,
            'message' => "Discount #{$id} «{$name}» created" . ($coupon ? " with coupon {$coupon['code']}" : ''),
            'discount' => self::describe(self::load($id), $coupon ? 1 : 0),
            'coupon' => $coupon ? ['coupon_id' => $couponId, 'code' => $coupon['code']] : null,
            'warnings' => $warnings,
            // Taking it back switches the discount off: it stays in the list
            'undo' => UndoService::make(
                [['action' => 'set_discount_active', 'params' => ['discount_id' => $id, 'active' => false, 'dry_run' => false]]],
                ["discount:{$id}"]
            ),
        ];
    }

    /** Switch a discount on or off and, when given, change its period. Works for any discount. */
    public static function setDiscountActive(array $params): array
    {
        self::gate();
        $row = self::load((int)($params['discount_id'] ?? 0));
        $id = (int)$row['ID'];

        $fields = [];
        $changes = [];
        $restore = ['discount_id' => $id];
        if (array_key_exists('active', $params) && $params['active'] !== null) {
            if (!is_bool($params['active'])) {
                throw new SystemException("'active' must be true or false.");
            }
            if (($row['ACTIVE'] === 'Y') !== $params['active']) {
                $fields['ACTIVE'] = $params['active'] ? 'Y' : 'N';
                $changes[] = ['what' => 'active', 'was' => $row['ACTIVE'] === 'Y', 'will' => $params['active']];
                $restore['active'] = $row['ACTIVE'] === 'Y';
            }
        }
        $parsed = [];
        foreach (['active_from' => ['ACTIVE_FROM', false], 'active_to' => ['ACTIVE_TO', true]] as $key => [$field, $end]) {
            if (!array_key_exists($key, $params)) {
                continue;
            }
            $new = self::parseDate($params[$key], $key, $end);
            $was = self::date($row[$field]);
            $will = $new ? $new->format('Y-m-d H:i') : null;
            if ($was !== $will) {
                $fields[$field] = $new ? $new->toString() : '';
                $parsed[$field] = $new;
                $changes[] = ['what' => $key, 'was' => $was, 'will' => $will];
                $restore[$key] = $was ?? '';
            }
        }
        $result = ['discount' => ['discount_id' => $id, 'name' => (string)$row['NAME'], 'what' => self::summary($row)], 'changes' => $changes];
        if (!$changes) {
            return $result + ['dry_run' => self::isDryRun($params), 'message' => 'Nothing to change.'];
        }
        // a discount that starts to work again (switched on, or its period moved) is checked against
        // the other discounts on its items like a new one: switching one off, making another and
        // switching the first back on would stack them
        $activeAfter = ($fields['ACTIVE'] ?? $row['ACTIVE']) === 'Y';
        $toAfter = array_key_exists('ACTIVE_TO', $parsed) ? $parsed['ACTIVE_TO'] : $row['ACTIVE_TO'];
        $toStamp = $toAfter instanceof \Bitrix\Main\Type\Date ? $toAfter->getTimestamp() : null;
        if ($activeAfter && ($toStamp === null || $toStamp >= time())) {
            $effect = self::effect($row);
            $currency = (string)$row['CURRENCY'];
            if ($currency === '') {
                $currency = (string)\Bitrix\Currency\CurrencyManager::getBaseCurrency();
            }
            $items = $effect['every'] ? null : self::scopeItems($effect['products'], $effect['sections']);
            self::assertNoStacking((string)$row['LID'], $currency, $items, $effect['perc'], $effect['fixed'], $id, 'Nothing was changed.');
        }
        $warnings = [];
        if (($fields['ACTIVE'] ?? '') === 'Y') {
            $warnings[] = 'The discount starts to work for buyers at once' . ($row['USE_COUPONS'] === 'Y' ? ' (with a coupon)' : '') . '.';
        }
        if (self::isDryRun($params)) {
            return $result + ['dry_run' => true, 'warnings' => $warnings];
        }
        if (!\CSaleDiscount::Update($id, $fields)) {
            global $APPLICATION;
            $ex = $APPLICATION->GetException();
            throw new SystemException('Bitrix did not save the discount: ' . ($ex ? strip_tags($ex->GetString()) : 'unknown error'));
        }

        return $result + [
            'dry_run' => false,
            'message' => "Discount #{$id} «{$row['NAME']}» changed: " . implode(', ', array_column($changes, 'what')),
            'warnings' => $warnings,
            'undo' => UndoService::make(
                [['action' => 'set_discount_active', 'params' => $restore + ['dry_run' => false]]],
                ["discount:{$id}"]
            ),
        ];
    }

    /**
     * Coupons for a discount: `codes` (own codes) or `count` generated ones.
     * The first coupon of a discount makes it work only with a coupon: said in the preview.
     */
    public static function createCoupons(array $params): array
    {
        self::gate();
        $row = self::load((int)($params['discount_id'] ?? 0));
        $id = (int)$row['ID'];
        $spec = self::couponFields($params);

        $codes = [];
        if (!empty($params['codes'])) {
            if (!is_array($params['codes']) || array_values($params['codes']) !== $params['codes']) {
                throw new SystemException("'codes' must be a list of coupon codes.");
            }
            if (count($params['codes']) > self::MAX_COUPONS) {
                throw new SystemException('No more than ' . self::MAX_COUPONS . ' coupons at once.');
            }
            foreach ($params['codes'] as $code) {
                $code = self::couponCode($code);
                if (in_array($code, $codes, true)) {
                    throw new SystemException("Coupon '{$code}' is given twice.");
                }
                $codes[] = $code;
            }
            $count = count($codes);
        } else {
            $count = (int)($params['count'] ?? 0);
            if ($count < 1 || $count > self::MAX_COUPONS) {
                throw new SystemException("Give 'codes' or 'count' from 1 to " . self::MAX_COUPONS . '.');
            }
        }

        $warnings = [];
        if ($row['USE_COUPONS'] !== 'Y') {
            $warnings[] = 'This discount works for every buyer now. With its first coupon it will work ONLY for buyers who enter a coupon.';
        }
        if ($row['ACTIVE'] !== 'Y') {
            $warnings[] = 'The discount is switched off: the coupons will not work until it is switched on.';
        }
        $result = [
            'discount' => ['discount_id' => $id, 'name' => (string)$row['NAME'], 'what' => self::summary($row)],
            'count' => $count,
            'coupon' => $spec['plan'],
            'warnings' => $warnings,
        ];
        if (self::isDryRun($params)) {
            return $result + ['dry_run' => true, 'codes' => $codes ?: 'will be generated'];
        }

        $created = [];
        for ($i = 0; $i < $count; $i++) {
            $code = $codes[$i] ?? (string)DiscountCouponTable::generateCoupon(true);
            $created[] = ['coupon_id' => self::addCoupon($id, $code, $spec['fields']), 'code' => $code];
        }

        return $result + [
            'dry_run' => false,
            'message' => count($created) . " coupon(s) created for discount #{$id}",
            'coupons' => $created,
            // Taking it back switches these coupons off (a discount that got its first coupon stays coupon-only)
            'undo' => UndoService::make(
                [['action' => 'set_coupons_active', 'params' => ['coupon_ids' => array_column($created, 'coupon_id'), 'active' => false, 'dry_run' => false]]],
                array_map(static fn($c) => "coupon:{$c['coupon_id']}", $created)
            ),
        ];
    }

    /** Switch coupons on or off, by `coupon_ids` or `codes`. */
    public static function setCouponsActive(array $params): array
    {
        self::gate();
        if (!array_key_exists('active', $params) || !is_bool($params['active'])) {
            throw new SystemException("'active' must be true or false.");
        }
        $filter = [];
        if (!empty($params['coupon_ids']) && is_array($params['coupon_ids'])) {
            $filter['@ID'] = array_values(array_unique(array_map('intval', $params['coupon_ids'])));
        } elseif (!empty($params['codes']) && is_array($params['codes'])) {
            $filter['@COUPON'] = array_values(array_unique(array_map('strval', $params['codes'])));
        } else {
            throw new SystemException("Give 'coupon_ids' or 'codes'.");
        }
        $asked = count(reset($filter));
        if ($asked > self::MAX_COUPONS) {
            throw new SystemException('No more than ' . self::MAX_COUPONS . ' coupons at once.');
        }
        $rows = DiscountCouponTable::getList(['select' => ['ID', 'COUPON', 'ACTIVE', 'DISCOUNT_ID'], 'filter' => $filter])->fetchAll();
        if (count($rows) !== $asked) {
            throw new SystemException('Some of the coupons were not found: ' . count($rows) . " of {$asked} exist. Nothing is changed.");
        }
        $want = $params['active'] ? 'Y' : 'N';
        $toChange = array_values(array_filter($rows, static fn($r) => $r['ACTIVE'] !== $want));
        $result = [
            'active_after' => $params['active'],
            'to_change' => array_map(static fn($r) => ['coupon_id' => (int)$r['ID'], 'code' => (string)$r['COUPON'], 'discount_id' => (int)$r['DISCOUNT_ID']], $toChange),
            'already_so' => count($rows) - count($toChange),
        ];
        if (!$toChange) {
            return $result + ['dry_run' => self::isDryRun($params), 'message' => 'Nothing to change.'];
        }
        if (self::isDryRun($params)) {
            return $result + ['dry_run' => true];
        }
        foreach ($toChange as $r) {
            $u = DiscountCouponTable::update((int)$r['ID'], ['ACTIVE' => $want]);
            if (!$u->isSuccess()) {
                throw new SystemException("Coupon {$r['COUPON']} was not changed: " . implode('; ', $u->getErrorMessages()));
            }
        }

        return $result + [
            'dry_run' => false,
            'message' => count($toChange) . ' coupon(s) switched ' . ($params['active'] ? 'on' : 'off'),
            'undo' => UndoService::make(
                [['action' => 'set_coupons_active', 'params' => ['coupon_ids' => array_map(static fn($r) => (int)$r['ID'], $toChange), 'active' => !$params['active'], 'dry_run' => false]]],
                array_map(static fn($r) => "coupon:{$r['ID']}", $toChange)
            ),
        ];
    }
}
