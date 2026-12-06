<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\ORM\Fields\ExpressionField;
use Bitrix\Main\SystemException;
use Bitrix\Main\Type\DateTime;
use Bitrix\Sale\Internals\BasketTable;
use Bitrix\Sale\Order;

/**
 * Figures of the online store for a period, read only: sales, best and unsold products, carts
 * left without an order, and what visitors searched for and did not find.
 *
 * Sales, products and carts sit behind the same switch as orders (allow_orders); the search
 * phrases are not personal and need only the search module.
 */
class AnalyticsService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_DAYS = 366;
    private const MAX_LIMIT = 50;
    private const CART_MAX_DAYS = 30;

    private static function checkOrders(): void
    {
        if (Option::get(self::MODULE_ID, 'allow_orders', 'N') !== 'Y') {
            throw new SystemException(
                'Access to orders is disabled. The site administrator can enable it in the settings of the yurich.bxmcp module.'
            );
        }
        if (!Loader::includeModule('sale')) {
            throw new SystemException('Module sale (online store) is not installed.');
        }
    }

    /**
     * The period from the params: date_from / date_to as YYYY-MM-DD, by default the last 30 days
     * including today. Returns [from, to, days].
     *
     * @return array{0: DateTime, 1: DateTime, 2: int}
     */
    public static function period(array $params): array
    {
        $today = new \DateTimeImmutable('today');
        $to = self::date($params['date_to'] ?? null, 'date_to') ?? $today;
        $from = self::date($params['date_from'] ?? null, 'date_from') ?? $to->modify('-29 days');
        if ($from > $to) {
            throw new SystemException("'date_from' must not be later than 'date_to'.");
        }
        $days = (int)$from->diff($to)->days + 1;
        if ($days > self::MAX_DAYS) {
            throw new SystemException('The period must not be longer than ' . self::MAX_DAYS . ' days.');
        }

        return [
            new DateTime($from->format('Y-m-d') . ' 00:00:00', 'Y-m-d H:i:s'),
            new DateTime($to->format('Y-m-d') . ' 23:59:59', 'Y-m-d H:i:s'),
            $days,
        ];
    }

    private static function date($value, string $name): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new SystemException("Parameter '{$name}' must be a date in YYYY-MM-DD format.");
        }

        return new \DateTimeImmutable($value);
    }

    private static function limit($value, int $default): int
    {
        return max(1, min(self::MAX_LIMIT, (int)($value ?? $default)));
    }

    private static function money(float $value): float
    {
        return round($value, 2);
    }

    // ----- sales ----------------------------------------------------------------------------

    /**
     * Orders and revenue of a period by day, week or month, with the previous period of the same
     * length for comparison. Canceled orders are counted apart and not in the revenue.
     */
    public static function salesReport(array $params): array
    {
        self::checkOrders();
        [$from, $to, $days] = self::period($params);
        $group = (string)($params['group'] ?? ($days > 62 ? 'month' : ($days > 14 ? 'week' : 'day')));
        if (!in_array($group, ['day', 'week', 'month', 'none'], true)) {
            throw new SystemException("'group' must be one of: day, week, month, none.");
        }

        $now = self::totals($from, $to);
        $prevTo = (clone $from)->add('-1 second');
        $prevFrom = (clone $from)->add('-' . $days . ' days');
        $prev = self::totals($prevFrom, $prevTo);

        $series = [];
        if ($group !== 'none') {
            foreach (self::byDay($from, $to) as $day => $row) {
                $d = new \DateTimeImmutable($day);
                $key = $group === 'day' ? $day : ($group === 'week' ? $d->modify('monday this week')->format('Y-m-d') : $d->format('Y-m'));
                $series[$key] ??= ['period' => $key, 'orders' => 0, 'revenue' => 0.0];
                $series[$key]['orders'] += $row['orders'];
                $series[$key]['revenue'] = self::money($series[$key]['revenue'] + $row['revenue']);
            }
            ksort($series);
        }

        $change = static function (float $now, float $was): ?float {
            return $was > 0 ? round(($now - $was) / $was * 100, 1) : null;
        };

        return [
            'date_from' => $from->format('Y-m-d'),
            'date_to' => $to->format('Y-m-d'),
            'currency' => $now['currency'],
            'orders' => $now['orders'],
            'revenue' => $now['revenue'],
            'average_check' => $now['orders'] > 0 ? self::money($now['revenue'] / $now['orders']) : 0.0,
            'paid_orders' => $now['paid'],
            'paid_revenue' => $now['paid_revenue'],
            'canceled_orders' => $now['canceled'],
            'previous_period' => [
                'date_from' => $prevFrom->format('Y-m-d'),
                'date_to' => $prevTo->format('Y-m-d'),
                'orders' => $prev['orders'],
                'revenue' => $prev['revenue'],
            ],
            'change_percent' => [
                'orders' => $change((float)$now['orders'], (float)$prev['orders']),
                'revenue' => $change($now['revenue'], $prev['revenue']),
            ],
            'group' => $group,
            'series' => array_values($series),
            'by_status' => self::byStatus($from, $to),
            'other_currencies' => $now['other_currencies'],
        ];
    }

    private static function periodFilter(DateTime $from, DateTime $to): array
    {
        return ['>=DATE_INSERT' => $from, '<=DATE_INSERT' => $to];
    }

    private static function totals(DateTime $from, DateTime $to): array
    {
        $byCurrency = [];
        $res = Order::getList([
            'select' => ['CURRENCY', 'CANCELED', 'PAYED', 'CNT', 'SUM_PRICE'],
            'filter' => self::periodFilter($from, $to),
            'runtime' => [
                new ExpressionField('CNT', 'COUNT(%s)', ['ID']),
                new ExpressionField('SUM_PRICE', 'SUM(%s)', ['PRICE']),
            ],
            'group' => ['CURRENCY', 'CANCELED', 'PAYED'],
        ]);
        $canceled = 0;
        while ($row = $res->fetch()) {
            if ($row['CANCELED'] === 'Y') {
                $canceled += (int)$row['CNT'];
                continue;
            }
            $cur = (string)$row['CURRENCY'];
            $byCurrency[$cur] ??= ['orders' => 0, 'revenue' => 0.0, 'paid' => 0, 'paid_revenue' => 0.0];
            $byCurrency[$cur]['orders'] += (int)$row['CNT'];
            $byCurrency[$cur]['revenue'] += (float)$row['SUM_PRICE'];
            if ($row['PAYED'] === 'Y') {
                $byCurrency[$cur]['paid'] += (int)$row['CNT'];
                $byCurrency[$cur]['paid_revenue'] += (float)$row['SUM_PRICE'];
            }
        }
        uasort($byCurrency, static fn($a, $b) => $b['revenue'] <=> $a['revenue']);
        $main = (string)(array_key_first($byCurrency) ?? (Loader::includeModule('currency') ? \Bitrix\Currency\CurrencyManager::getBaseCurrency() : 'RUB'));
        $m = $byCurrency[$main] ?? ['orders' => 0, 'revenue' => 0.0, 'paid' => 0, 'paid_revenue' => 0.0];
        $other = [];
        foreach ($byCurrency as $cur => $row) {
            if ($cur !== $main) {
                $other[] = ['currency' => $cur, 'orders' => $row['orders'], 'revenue' => self::money($row['revenue'])];
            }
        }

        return [
            'currency' => $main,
            'orders' => $m['orders'],
            'revenue' => self::money($m['revenue']),
            'paid' => $m['paid'],
            'paid_revenue' => self::money($m['paid_revenue']),
            'canceled' => $canceled,
            'other_currencies' => $other,
        ];
    }

    /** @return array<string, array{orders: int, revenue: float}> day (Y-m-d) => figures */
    private static function byDay(DateTime $from, DateTime $to): array
    {
        $out = [];
        $res = Order::getList([
            'select' => ['DAY', 'CNT', 'SUM_PRICE'],
            'filter' => self::periodFilter($from, $to) + ['=CANCELED' => 'N'],
            'runtime' => [
                new ExpressionField('DAY', 'DATE(%s)', ['DATE_INSERT']),
                new ExpressionField('CNT', 'COUNT(%s)', ['ID']),
                new ExpressionField('SUM_PRICE', 'SUM(%s)', ['PRICE']),
            ],
            'group' => ['DAY'],
        ]);
        while ($row = $res->fetch()) {
            $day = $row['DAY'] instanceof \Bitrix\Main\Type\Date ? $row['DAY']->format('Y-m-d') : substr((string)$row['DAY'], 0, 10);
            $out[$day] = ['orders' => (int)$row['CNT'], 'revenue' => (float)$row['SUM_PRICE']];
        }

        return $out;
    }

    private static function byStatus(DateTime $from, DateTime $to): array
    {
        $names = OrderService::getStatuses();
        $out = [];
        $res = Order::getList([
            'select' => ['STATUS_ID', 'CNT', 'SUM_PRICE'],
            'filter' => self::periodFilter($from, $to) + ['=CANCELED' => 'N'],
            'runtime' => [
                new ExpressionField('CNT', 'COUNT(%s)', ['ID']),
                new ExpressionField('SUM_PRICE', 'SUM(%s)', ['PRICE']),
            ],
            'group' => ['STATUS_ID'],
        ]);
        while ($row = $res->fetch()) {
            $id = (string)$row['STATUS_ID'];
            $out[] = ['status_id' => $id, 'status_name' => $names[$id] ?? null, 'orders' => (int)$row['CNT'], 'revenue' => self::money((float)$row['SUM_PRICE'])];
        }
        usort($out, static fn($a, $b) => $b['orders'] <=> $a['orders']);

        return $out;
    }

    // ----- products -------------------------------------------------------------------------

    /**
     * Products by revenue or quantity sold in a period (canceled orders left out). With
     * `unsold` = true: active products of the open catalog infoblocks that were not sold at all.
     */
    public static function topProducts(array $params): array
    {
        self::checkOrders();
        [$from, $to] = self::period($params);
        $limit = self::limit($params['limit'] ?? null, 10);
        $by = (string)($params['sort'] ?? 'revenue');
        if (!in_array($by, ['revenue', 'quantity'], true)) {
            throw new SystemException("'sort' must be 'revenue' or 'quantity'.");
        }

        $filter = [
            '>ORDER_ID' => 0,
            '>=ORDER.DATE_INSERT' => $from,
            '<=ORDER.DATE_INSERT' => $to,
            '=ORDER.CANCELED' => 'N',
        ];
        $runtime = [
            new ExpressionField('QTY', 'SUM(%s)', ['QUANTITY']),
            new ExpressionField('REVENUE', 'SUM(%s * %s)', ['PRICE', 'QUANTITY']),
            new ExpressionField('ORDERS', 'COUNT(DISTINCT %s)', ['ORDER_ID']),
            new ExpressionField('ITEM_NAME', 'MAX(%s)', ['NAME']),
        ];

        if (!empty($params['unsold'])) {
            return self::unsold($from, $to, $limit, $filter, $runtime);
        }

        $res = BasketTable::getList([
            'select' => ['PRODUCT_ID', 'ITEM_NAME', 'QTY', 'REVENUE', 'ORDERS'],
            'filter' => $filter,
            'runtime' => $runtime,
            'group' => ['PRODUCT_ID'],
            'order' => [$by === 'revenue' ? 'REVENUE' : 'QTY' => 'DESC'],
            'limit' => $limit,
        ]);
        $items = [];
        while ($row = $res->fetch()) {
            $items[] = [
                'product_id' => (int)$row['PRODUCT_ID'],
                'name' => (string)$row['ITEM_NAME'],
                'quantity' => (float)$row['QTY'],
                'revenue' => self::money((float)$row['REVENUE']),
                'orders' => (int)$row['ORDERS'],
            ];
        }

        return [
            'date_from' => $from->format('Y-m-d'),
            'date_to' => $to->format('Y-m-d'),
            'sort' => $by,
            'products' => $items,
        ];
    }

    private static function unsold(DateTime $from, DateTime $to, int $limit, array $filter, array $runtime): array
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed or enabled.');
        }
        $iblocks = array_values(array_filter(
            array_map('intval', explode(',', (string)Option::get(self::MODULE_ID, 'allowed_iblocks', ''))),
            static fn($id) => $id > 0
        ));
        if (!$iblocks) {
            throw new SystemException('No infoblock is open to the assistant: the site administrator ticks them in the settings of the yurich.bxmcp module.');
        }
        $sold = [];
        $res = BasketTable::getList(['select' => ['PRODUCT_ID'], 'filter' => $filter, 'group' => ['PRODUCT_ID']]);
        while ($row = $res->fetch()) {
            $sold[(int)$row['PRODUCT_ID']] = true;
        }
        // a product with sizes or colours is sold through its offers: one sold offer is a sale of the product
        foreach (self::parentsOf(array_keys($sold)) as $parent) {
            $sold[$parent] = true;
        }

        $items = [];
        $checked = 0;
        $el = \CIBlockElement::GetList(
            ['ID' => 'ASC'],
            ['IBLOCK_ID' => $iblocks, 'ACTIVE' => 'Y'],
            false,
            ['nTopCount' => 5000],
            ['ID', 'IBLOCK_ID', 'NAME', 'DATE_CREATE']
        );
        while ($row = $el->Fetch()) {
            $checked++;
            if (isset($sold[(int)$row['ID']])) {
                continue;
            }
            if (count($items) < $limit) {
                $items[] = ['product_id' => (int)$row['ID'], 'iblock_id' => (int)$row['IBLOCK_ID'], 'name' => (string)$row['NAME'], 'date_create' => (string)$row['DATE_CREATE']];
            }
        }

        return [
            'date_from' => $from->format('Y-m-d'),
            'date_to' => $to->format('Y-m-d'),
            'unsold' => true,
            'checked_products' => $checked,
            'sold_products' => count($sold),
            'products' => $items,
        ];
    }

    // ----- goods with offers (sizes, colours) ------------------------------------------------

    /**
     * The open infoblocks plus those of their offer infoblocks (sizes, colours) the administrator
     * opened too, and the offer infoblocks left closed: offers are seen only when ticked, as everywhere.
     *
     * @return array{0: int[], 1: int[]}
     */
    private static function withOfferIblocks(array $iblocks): array
    {
        $all = $iblocks;
        $closed = [];
        if (Loader::includeModule('catalog')) {
            foreach ($iblocks as $id) {
                $info = \CCatalogSku::GetInfoByProductIBlock($id);
                $offers = is_array($info) ? (int)$info['IBLOCK_ID'] : 0;
                if ($offers > 0 && !in_array($offers, $all, true)) {
                    if (IblockService::isIblockAllowed($offers)) {
                        $all[] = $offers;
                    } else {
                        $closed[] = $offers;
                    }
                }
            }
        }

        return [array_values(array_unique($all)), array_values(array_unique($closed))];
    }

    /** @return array<int, int> offer id => its product id, for the ids that are offers */
    private static function parentsOf(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($id) => $id > 0)));
        if (!$ids || !Loader::includeModule('catalog')) {
            return [];
        }
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $list = \CCatalogSku::getProductList($chunk);
            if (is_array($list)) {
                foreach ($list as $offerId => $row) {
                    $out[(int)$offerId] = (int)$row['ID'];
                }
            }
        }

        return $out;
    }

    /**
     * Names of elements of open infoblocks; an element of a closed infoblock is left out, so its
     * caller keeps the name the order line has.
     *
     * @return array<int, string> element id => name
     */
    private static function namesOf(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($id) => $id > 0)));
        $out = [];
        if ($ids && Loader::includeModule('iblock')) {
            $res = \CIBlockElement::GetList([], ['=ID' => $ids], false, false, ['ID', 'IBLOCK_ID', 'NAME']);
            while ($row = $res->Fetch()) {
                if (IblockService::isIblockAllowed((int)$row['IBLOCK_ID'])) {
                    $out[(int)$row['ID']] = (string)$row['NAME'];
                }
            }
        }

        return $out;
    }

    /** "Jacket — XL, blue" unless the offer name already says which product it is. */
    private static function offerName(string $offer, string $product): string
    {
        if ($product === '' || mb_stripos($offer, $product) !== false) {
            return $offer;
        }

        return $product . ' — ' . $offer;
    }

    // ----- carts ----------------------------------------------------------------------------

    /**
     * Carts with goods but no order, last changed between `older_than_hours` (default 3) and
     * `days` (default 7, up to 30) ago, the biggest first. Contacts follow the masking setting.
     */
    public static function abandonedCarts(array $params): array
    {
        self::checkOrders();
        $hours = max(1, min(24 * self::CART_MAX_DAYS, (int)($params['older_than_hours'] ?? 3)));
        $days = max(1, min(self::CART_MAX_DAYS, (int)($params['days'] ?? 7)));
        $limit = self::limit($params['limit'] ?? null, 20);

        $filter = [
            '=ORDER_ID' => null,
            '=DELAY' => 'N',
            '=CAN_BUY' => 'Y',
            '>=DATE_UPDATE' => (new DateTime())->add('-' . $days . ' days'),
            '<=DATE_UPDATE' => (new DateTime())->add('-' . $hours . ' hours'),
        ];
        $res = BasketTable::getList([
            'select' => ['FUSER_ID', 'ITEMS', 'TOTAL', 'LAST_CHANGE'],
            'filter' => $filter,
            'runtime' => [
                new ExpressionField('ITEMS', 'COUNT(%s)', ['ID']),
                new ExpressionField('TOTAL', 'SUM(%s * %s)', ['PRICE', 'QUANTITY']),
                new ExpressionField('LAST_CHANGE', 'MAX(%s)', ['DATE_UPDATE']),
            ],
            'group' => ['FUSER_ID'],
            'order' => ['TOTAL' => 'DESC'],
            'limit' => $limit,
        ]);
        $carts = [];
        while ($row = $res->fetch()) {
            $carts[(int)$row['FUSER_ID']] = [
                'items' => (int)$row['ITEMS'],
                'total' => self::money((float)$row['TOTAL']),
                'last_change' => $row['LAST_CHANGE'] instanceof DateTime ? $row['LAST_CHANGE']->format('Y-m-d H:i:s') : (string)$row['LAST_CHANGE'],
            ];
        }

        $summary = BasketTable::getList([
            'select' => ['CARTS', 'TOTAL'],
            'filter' => $filter,
            'runtime' => [
                new ExpressionField('CARTS', 'COUNT(DISTINCT %s)', ['FUSER_ID']),
                new ExpressionField('TOTAL', 'SUM(%s * %s)', ['PRICE', 'QUANTITY']),
            ],
        ])->fetch() ?: [];

        $users = [];
        if ($carts) {
            $fr = \Bitrix\Sale\Internals\FuserTable::getList([
                'select' => ['ID', 'USER_ID'],
                'filter' => ['@ID' => array_keys($carts)],
            ]);
            while ($row = $fr->fetch()) {
                $users[(int)$row['ID']] = (int)$row['USER_ID'];
            }
            $names = CustomerService::people(array_values(array_filter($users)));
            $goods = [];
            $gr = BasketTable::getList([
                'select' => ['FUSER_ID', 'PRODUCT_ID', 'NAME', 'QUANTITY', 'PRICE'],
                'filter' => $filter + ['@FUSER_ID' => array_keys($carts)],
                'order' => ['PRICE' => 'DESC'],
                'limit' => 500,
            ]);
            while ($row = $gr->fetch()) {
                $f = (int)$row['FUSER_ID'];
                if (count($goods[$f] ?? []) < 5) {
                    $goods[$f][] = ['product_id' => (int)$row['PRODUCT_ID'], 'name' => (string)$row['NAME'], 'quantity' => (float)$row['QUANTITY'], 'price' => self::money((float)$row['PRICE'])];
                }
            }
            foreach ($carts as $fuserId => &$cart) {
                $userId = $users[$fuserId] ?? 0;
                $cart['customer'] = $userId > 0 ? ($names[$userId] ?? null) : null;
                $cart['goods'] = $goods[$fuserId] ?? [];
            }
            unset($cart);
        }

        return [
            'older_than_hours' => $hours,
            'days' => $days,
            'carts_total' => (int)($summary['CARTS'] ?? 0),
            'sum_total' => self::money((float)($summary['TOTAL'] ?? 0)),
            'carts' => array_values($carts),
            'contacts_masked' => CustomerService::maskContacts(),
        ];
    }

    // ----- search ---------------------------------------------------------------------------

    /**
     * Search phrases of the site search that found nothing in a period, the most frequent first.
     * Needs the search module and its phrase statistics.
     */
    public static function searchMisses(array $params): array
    {
        if (!Loader::includeModule('search')) {
            throw new SystemException('Module search is not installed: there is no statistics of search phrases.');
        }
        [$from, $to] = self::period($params);
        $limit = self::limit($params['limit'] ?? null, 20);
        $conn = Application::getConnection();
        if (!$conn->isTableExists('b_search_phrase')) {
            throw new SystemException('The search module keeps no phrase statistics on this site.');
        }
        $h = $conn->getSqlHelper();
        $where = 'TIMESTAMP_X >= ' . $h->convertToDbDateTime($from) . ' AND TIMESTAMP_X <= ' . $h->convertToDbDateTime($to)
            . " AND PHRASE IS NOT NULL AND PHRASE <> ''";

        $all = $conn->query('SELECT COUNT(*) AS CNT, SUM(CASE WHEN RESULT_COUNT = 0 THEN 1 ELSE 0 END) AS MISSES FROM b_search_phrase WHERE ' . $where)->fetch() ?: [];
        $res = $conn->query(
            'SELECT PHRASE, COUNT(*) AS CNT, MAX(TIMESTAMP_X) AS LAST_AT FROM b_search_phrase WHERE ' . $where
            . ' AND RESULT_COUNT = 0 GROUP BY PHRASE ORDER BY CNT DESC, LAST_AT DESC LIMIT ' . $limit
        );
        $phrases = [];
        while ($row = $res->fetch()) {
            $phrases[] = [
                'phrase' => mb_substr((string)$row['PHRASE'], 0, 200),
                'searches' => (int)$row['CNT'],
                'last' => $row['LAST_AT'] instanceof DateTime ? $row['LAST_AT']->format('Y-m-d H:i:s') : (string)$row['LAST_AT'],
            ];
        }

        return [
            'date_from' => $from->format('Y-m-d'),
            'date_to' => $to->format('Y-m-d'),
            'searches' => (int)($all['CNT'] ?? 0),
            'searches_without_results' => (int)($all['MISSES'] ?? 0),
            'phrases' => $phrases,
            'note' => (int)($all['CNT'] ?? 0) === 0
                ? 'No search phrases were recorded in this period. The statistics is switched on in the settings of the search module.'
                : null,
        ];
    }

    // ----- stock forecast -------------------------------------------------------------------

    /**
     * What runs out soon and how much to order: the speed of sales over `days` (default 30) gives
     * the days of stock left; goods that last less than `horizon` days (default 14) come first
     * with a suggested order for the horizon. Plus dead stock: goods in stock with no sale for
     * `dead_days` (default 90), which tie up money.
     */
    public static function stockForecast(array $params): array
    {
        self::checkOrders();
        if (!Loader::includeModule('catalog') || !Loader::includeModule('iblock')) {
            throw new SystemException('Module catalog (trade catalog) is not installed.');
        }
        $days = max(7, min(180, (int)($params['days'] ?? 30)));
        $horizon = max(1, min(120, (int)($params['horizon'] ?? 14)));
        $deadDays = max(30, min(365, (int)($params['dead_days'] ?? 90)));
        $limit = self::limit($params['limit'] ?? null, 30);
        $iblocks = array_values(array_filter(array_map('intval', explode(',', (string)Option::get(self::MODULE_ID, 'allowed_iblocks', ''))), static fn($id) => $id > 0));
        if (!$iblocks) {
            throw new SystemException('No infoblock is open to the assistant: the site administrator ticks them in the settings of the yurich.bxmcp module.');
        }

        $sold = self::soldSince((new DateTime())->add('-' . $days . ' days'));
        $soldLong = self::soldSince((new DateTime())->add('-' . $deadDays . ' days'));

        // stock of the goods that sold, and of everything in stock for the dead-stock part
        [$open, $closedOffers] = self::withOfferIblocks($iblocks);
        $stock = [];
        $res = \Bitrix\Catalog\ProductTable::getList([
            'select' => ['ID', 'QUANTITY', 'TYPE', 'IBLOCK_ID' => 'IBLOCK_ELEMENT.IBLOCK_ID', 'NAME' => 'IBLOCK_ELEMENT.NAME', 'ACTIVE' => 'IBLOCK_ELEMENT.ACTIVE'],
            // offers (sizes, colours) live in their own infoblock and carry the stock and the sales
            'filter' => ['@IBLOCK_ELEMENT.IBLOCK_ID' => $open, '@TYPE' => [1, 4]],
            'limit' => 20000,
        ]);
        while ($row = $res->fetch()) {
            $stock[(int)$row['ID']] = ['name' => (string)$row['NAME'], 'quantity' => (float)$row['QUANTITY'], 'active' => $row['ACTIVE'] === 'Y', 'iblock_id' => (int)$row['IBLOCK_ID']];
        }

        $running = [];
        foreach ($sold as $pid => $qty) {
            if (!isset($stock[$pid]) || !$stock[$pid]['active']) {
                continue;
            }
            $perDay = $qty / $days;
            $left = $stock[$pid]['quantity'];
            $daysLeft = $perDay > 0 ? $left / $perDay : null;
            if ($daysLeft !== null && $daysLeft <= $horizon) {
                $running[] = [
                    'product_id' => $pid,
                    'iblock_id' => $stock[$pid]['iblock_id'],
                    'name' => $stock[$pid]['name'],
                    'in_stock' => $left,
                    'sold_per_day' => round($perDay, 2),
                    'days_left' => round($daysLeft, 1),
                    'order_for_horizon' => max(0, (int)ceil($perDay * $horizon - $left)),
                ];
            }
        }
        usort($running, static fn($a, $b) => $a['days_left'] <=> $b['days_left']);
        $runningTotal = count($running);

        $dead = [];
        $frozen = 0;
        foreach ($stock as $pid => $s) {
            if ($s['quantity'] > 0 && $s['active'] && !isset($soldLong[$pid])) {
                $frozen++;
                if (count($dead) < $limit) {
                    $dead[] = ['product_id' => $pid, 'iblock_id' => $s['iblock_id'], 'name' => $s['name'], 'in_stock' => $s['quantity']];
                }
            }
        }
        usort($dead, static fn($a, $b) => $b['in_stock'] <=> $a['in_stock']);
        $running = array_slice($running, 0, $limit);
        self::nameOffers($running);
        self::nameOffers($dead);

        return [
            'history_days' => $days,
            'horizon_days' => $horizon,
            'running_out' => $running,
            'running_out_total' => $runningTotal,
            'dead_stock_days' => $deadDays,
            'dead_stock' => $dead,
            'dead_stock_total' => $frozen,
            'note' => 'The forecast assumes sales go on at the speed of the last ' . $days . ' days; seasons and promotions change it.'
                . ($closedOffers ? ' Goods with sizes or colours are not in it: their offers infoblock #' . implode(', #', $closedOffers)
                    . ' is not open to the assistant (the administrator ticks it in the settings of the yurich.bxmcp module).' : ''),
            'offer_iblocks_closed' => $closedOffers,
        ];
    }

    /** Rows that are offers get their product's name in front ("Jacket — XL") and `product_parent_id`. */
    private static function nameOffers(array &$rows): void
    {
        $parents = self::parentsOf(array_column($rows, 'product_id'));
        if (!$parents) {
            return;
        }
        $names = self::namesOf(array_values($parents));
        foreach ($rows as &$row) {
            $parent = $parents[$row['product_id']] ?? 0;
            // a product of a closed infoblock is not named: the offer keeps its own name
            if ($parent > 0 && isset($names[$parent])) {
                $row['product_parent_id'] = $parent;
                $row['name'] = self::offerName($row['name'], $names[$parent] ?? '');
            }
        }
        unset($row);
    }

    /** @return array<int, float> product id => quantity sold in orders since the date (cancelled left out) */
    private static function soldSince(DateTime $since): array
    {
        $out = [];
        $res = BasketTable::getList([
            'select' => ['PRODUCT_ID', 'QTY'],
            'filter' => ['>ORDER_ID' => 0, '>=ORDER.DATE_INSERT' => $since, '=ORDER.CANCELED' => 'N'],
            'runtime' => [new ExpressionField('QTY', 'SUM(%s)', ['QUANTITY'])],
            'group' => ['PRODUCT_ID'],
        ]);
        while ($row = $res->fetch()) {
            $out[(int)$row['PRODUCT_ID']] = (float)$row['QTY'];
        }

        return $out;
    }

    // ----- bought together ------------------------------------------------------------------

    /**
     * What buyers take together with a product, from real orders of the last `days` (default 180):
     * each companion with the share of the product's orders it appears in.
     */
    public static function boughtTogether(array $params): array
    {
        self::checkOrders();
        $product = ProductResolver::resolve((int)($params['iblock_id'] ?? 0), $params['product'] ?? '');
        $days = max(30, min(730, (int)($params['days'] ?? 180)));
        $limit = self::limit($params['limit'] ?? null, 10);
        $since = (new DateTime())->add('-' . $days . ' days');

        // a product with sizes or colours is bought as one of its offers: look for all of them
        $own = [$product['id']];
        if (Loader::includeModule('catalog')) {
            $offers = \CCatalogSku::getOffersList([$product['id']], (int)($params['iblock_id'] ?? 0), [], ['ID']);
            foreach ($offers[$product['id']] ?? [] as $offer) {
                $own[] = (int)$offer['ID'];
            }
        }

        $orders = [];
        $res = BasketTable::getList([
            'select' => ['ORDER_ID'],
            'filter' => ['@PRODUCT_ID' => $own, '>ORDER_ID' => 0, '>=ORDER.DATE_INSERT' => $since, '=ORDER.CANCELED' => 'N'],
            'group' => ['ORDER_ID'],
            'limit' => 5000,
        ]);
        while ($row = $res->fetch()) {
            $orders[] = (int)$row['ORDER_ID'];
        }
        $together = [];
        if ($orders) {
            // every other line of those orders; offers of one product are counted as that product
            $lines = [];
            $res = BasketTable::getList([
                'select' => ['ORDER_ID', 'PRODUCT_ID', 'NAME'],
                'filter' => ['@ORDER_ID' => $orders, '!@PRODUCT_ID' => $own],
                'limit' => 50000,
            ]);
            while ($row = $res->fetch()) {
                $lines[] = $row;
            }
            $parents = self::parentsOf(array_column($lines, 'PRODUCT_ID'));
            $names = self::namesOf(array_values($parents));
            // asked about one size: other sizes of the same product are not its companions
            $self = self::parentsOf([$product['id']])[$product['id']] ?? $product['id'];
            $byProduct = [];
            foreach ($lines as $row) {
                $pid = (int)$row['PRODUCT_ID'];
                $key = $parents[$pid] ?? $pid;
                if ($key === $self) {
                    continue;
                }
                $byProduct[$key]['orders'][(int)$row['ORDER_ID']] = true;
                $byProduct[$key]['name'] ??= isset($parents[$pid]) ? ($names[$key] ?? (string)$row['NAME']) : (string)$row['NAME'];
            }
            foreach ($byProduct as $pid => $info) {
                $together[] = [
                    'product_id' => $pid,
                    'name' => $info['name'],
                    'orders_together' => count($info['orders']),
                    'share' => round(count($info['orders']) / count($orders), 3),
                ];
            }
            usort($together, static fn($a, $b) => $b['orders_together'] <=> $a['orders_together']);
            $together = array_slice($together, 0, $limit);
        }

        return [
            'product_id' => $product['id'],
            'product_name' => $product['name'],
            'days' => $days,
            'orders_with_product' => count($orders),
            'bought_together' => $together,
            'note' => count($orders) < 10 ? 'Fewer than 10 orders: the list is a hint, not a pattern yet.' : null,
        ];
    }

    // ----- did a discount pay off -------------------------------------------------------------

    /** Below this many orders in a period the comparison is reported as a hint only. */
    private const FEW_ORDERS = 10;
    private const MAX_EFFECT_PRODUCTS = 50;

    /**
     * Did a discount pay off: for a cart rule (`discount_id`) or a set of products (`product_ids`
     * of `iblock_id`) and the period of the discount, units, revenue and orders of the goods it
     * touched against the period of the same length just before (and, with `compare_year`, the same
     * dates a year earlier), the average selling price, the shop as a whole for context, and for a
     * rule: orders it applied to, money it gave away, orders with its coupons. Read only.
     */
    public static function discountEffect(array $params): array
    {
        self::checkOrders();
        $discountId = (int)($params['discount_id'] ?? 0);
        $productIds = array_values(array_unique(array_filter(array_map('intval', (array)($params['product_ids'] ?? [])), static fn($id) => $id > 0)));
        if (($discountId > 0) === (bool)$productIds) {
            throw new SystemException("Name either a discount ('discount_id') or products ('product_ids' with 'iblock_id'), one of the two.");
        }
        $discount = null;
        if ($discountId > 0) {
            if (Option::get(self::MODULE_ID, 'allow_discounts', 'N') !== 'Y') {
                throw new SystemException('Discounts and coupons are disabled. The site administrator can enable them in the settings of the yurich.bxmcp module.');
            }
            $discount = \Bitrix\Sale\Internals\DiscountTable::getList([
                'select' => ['ID', 'NAME', 'ACTIVE', 'USE_COUPONS', 'ACTIVE_FROM', 'ACTIVE_TO', 'XML_ID'],
                'filter' => ['=ID' => $discountId],
            ])->fetch();
            if (!$discount) {
                throw new SystemException("Discount #{$discountId} not found.");
            }
        } elseif (count($productIds) > self::MAX_EFFECT_PRODUCTS) {
            throw new SystemException("'product_ids': no more than " . self::MAX_EFFECT_PRODUCTS . ' at once.');
        }

        // the period: as asked, else the dates of the rule (an open end stops today)
        $period = ['date_from' => $params['date_from'] ?? null, 'date_to' => $params['date_to'] ?? null];
        $periodFrom = 'asked';
        if ($discount && empty($period['date_from'])) {
            if ($discount['ACTIVE_FROM'] instanceof \Bitrix\Main\Type\Date) {
                $period['date_from'] = $discount['ACTIVE_FROM']->format('Y-m-d');
                $periodFrom = 'discount_dates';
            } else {
                throw new SystemException("The discount has no start date: name the period of the promotion ('date_from', and 'date_to' if it is over).");
            }
        }
        if ($discount && empty($params['date_to']) && $discount['ACTIVE_TO'] instanceof \Bitrix\Main\Type\Date) {
            $end = $discount['ACTIVE_TO']->format('Y-m-d');
            $period['date_to'] = $end < date('Y-m-d') ? $end : null;
        }
        if (!$discount && empty($period['date_from'])) {
            throw new SystemException("Name the period of the promotion: 'date_from' (and 'date_to' if it is over).");
        }
        if (!empty($period['date_to']) && (string)$period['date_to'] > date('Y-m-d')) {
            $period['date_to'] = null; // the future has no orders yet
        }
        [$from, $to, $days] = self::period($period);

        $prevTo = (clone $from)->add('-1 second');
        $prevFrom = (clone $from)->add('-' . $days . ' days');
        $yearFrom = (clone $from)->add('-1 year');
        $yearTo = (clone $to)->add('-1 year');

        // the goods: those named (with their sizes and colours), or those the rule was applied to
        $extra = [];
        $scope = [];
        if ($discount) {
            [$scope, $extra] = self::ruleUsage($discountId, $from, $to);
        } else {
            $iblockId = (int)($params['iblock_id'] ?? 0);
            if (!IblockService::isIblockAllowed($iblockId)) {
                throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
            }
            $owned = IblockService::elementIdsInIblock($iblockId, $productIds);
            $absent = array_values(array_diff($productIds, array_keys($owned)));
            if ($absent) {
                throw new SystemException('Products #' . implode(', #', $absent) . " not found in infoblock #{$iblockId}.");
            }
            $scope = array_keys($owned);
            if (Loader::includeModule('catalog')) {
                foreach (\CCatalogSku::getOffersList($scope, $iblockId, [], ['ID']) ?: [] as $offers) {
                    foreach ($offers as $offer) {
                        $scope[] = (int)$offer['ID'];
                    }
                }
            }
        }

        $during = self::goodsFigures($scope, $from, $to);
        $before = self::goodsFigures($scope, $prevFrom, $prevTo);
        $year = !empty($params['compare_year']) ? self::goodsFigures($scope, $yearFrom, $yearTo) : null;
        $shopNow = self::totals($from, $to);
        $shopBefore = self::totals($prevFrom, $prevTo);

        $change = static fn(float $now, float $was): ?float => $was > 0 ? round(($now - $was) / $was * 100, 1) : null;
        $compare = static function (array $now, array $was) use ($change): array {
            return [
                'units' => $change($now['units'], $was['units']),
                'revenue' => $change($now['revenue'], $was['revenue']),
                'orders' => $change((float)$now['orders'], (float)$was['orders']),
                'average_price' => $change($now['average_price'], $was['average_price']),
            ];
        };

        // per product, the biggest revenue first
        $byProduct = [];
        foreach ([['during', $during], ['before', $before]] as [$key, $figures]) {
            foreach ($figures['by_product'] as $pid => $row) {
                $byProduct[$pid] ??= ['product_id' => $pid, 'name' => $row['name'], 'during' => ['units' => 0.0, 'revenue' => 0.0], 'before' => ['units' => 0.0, 'revenue' => 0.0]];
                $byProduct[$pid][$key] = ['units' => $row['units'], 'revenue' => self::money($row['revenue'])];
            }
        }
        usort($byProduct, static fn($a, $b) => $b['during']['revenue'] <=> $a['during']['revenue']);
        $productsTotal = count($byProduct);
        $byProduct = array_slice($byProduct, 0, 20);

        $notes = ['correlation'];
        if ($during['orders'] < self::FEW_ORDERS || $before['orders'] < self::FEW_ORDERS) {
            $notes[] = 'few_orders';
        }
        if ($discount && !$scope) {
            $notes[] = 'never_applied';
        }
        if ($to->getTimestamp() >= (new DateTime())->add('-1 day')->getTimestamp()) {
            $notes[] = 'still_running';
        }
        if ($during['other_currencies']) {
            $notes[] = 'other_currencies';
        }
        unset($during['by_product'], $before['by_product'], $during['other_currencies'], $before['other_currencies']);
        if ($year !== null) {
            unset($year['by_product'], $year['other_currencies']);
        }

        $out = [
            'subject' => $discount ? 'discount' : 'products',
            'period' => ['date_from' => $from->format('Y-m-d'), 'date_to' => $to->format('Y-m-d'), 'days' => $days, 'taken_from' => $periodFrom],
            'previous_period' => ['date_from' => $prevFrom->format('Y-m-d'), 'date_to' => $prevTo->format('Y-m-d')],
            'currency' => $shopNow['currency'],
            'during' => $during,
            'before' => $before,
            'change_percent' => $compare($during, $before),
            'shop' => [
                'during' => ['orders' => $shopNow['orders'], 'revenue' => $shopNow['revenue']],
                'before' => ['orders' => $shopBefore['orders'], 'revenue' => $shopBefore['revenue']],
                'change_percent' => [
                    'orders' => $change((float)$shopNow['orders'], (float)$shopBefore['orders']),
                    'revenue' => $change($shopNow['revenue'], $shopBefore['revenue']),
                ],
            ],
            'products' => $byProduct,
            'products_total' => $productsTotal,
            'notes' => $notes,
        ];
        if ($year !== null) {
            $out['year_before'] = ['date_from' => $yearFrom->format('Y-m-d'), 'date_to' => $yearTo->format('Y-m-d')] + $year;
            $out['change_percent_year'] = $compare($during, $year);
        }
        if ($discount) {
            $out['discount'] = [
                'discount_id' => (int)$discount['ID'],
                'name' => (string)$discount['NAME'],
                'active' => $discount['ACTIVE'] === 'Y',
                'needs_coupon' => $discount['USE_COUPONS'] === 'Y',
                'made_by_assistant' => str_starts_with((string)($discount['XML_ID'] ?? ''), 'bxmcp_'),
            ];
            $out += $extra;
            $out['orders_with_discount_share'] = $shopNow['orders'] > 0 ? round($extra['orders_with_discount'] / $shopNow['orders'], 3) : null;
        }

        return $out;
    }

    /**
     * Where a cart rule was applied in the period (orders not canceled): the products of those lines,
     * and the figures of the rule itself.
     *
     * @return array{0: int[], 1: array<string, mixed>}
     */
    private static function ruleUsage(int $discountId, DateTime $from, DateTime $to): array
    {
        $orderDiscounts = [];
        $res = \Bitrix\Sale\Internals\OrderDiscountTable::getList(['select' => ['ID'], 'filter' => ['=DISCOUNT_ID' => $discountId, '=MODULE_ID' => 'sale']]);
        while ($row = $res->fetch()) {
            $orderDiscounts[] = (int)$row['ID'];
        }
        $orders = [];
        $withCoupon = [];
        $basketIds = [];
        $coupons = [];
        if ($orderDiscounts) {
            $res = \Bitrix\Sale\Internals\OrderRulesTable::getList([
                'select' => ['ORDER_ID', 'ENTITY_TYPE', 'ENTITY_ID', 'COUPON_ID'],
                'filter' => ['@ORDER_DISCOUNT_ID' => $orderDiscounts, '=APPLY' => 'Y'],
                'limit' => 50000,
            ]);
            $rules = [];
            while ($row = $res->fetch()) {
                $rules[] = $row;
            }
            $ids = array_values(array_unique(array_map(static fn($r) => (int)$r['ORDER_ID'], $rules)));
            $inPeriod = [];
            foreach (array_chunk($ids, 500) as $chunk) {
                $q = Order::getList([
                    'select' => ['ID'],
                    'filter' => ['@ID' => $chunk, '=CANCELED' => 'N'] + self::periodFilter($from, $to),
                ]);
                while ($o = $q->fetch()) {
                    $inPeriod[(int)$o['ID']] = true;
                }
            }
            foreach ($rules as $r) {
                $oid = (int)$r['ORDER_ID'];
                if (!isset($inPeriod[$oid])) {
                    continue;
                }
                $orders[$oid] = true;
                if ((int)$r['COUPON_ID'] > 0) {
                    $withCoupon[$oid] = true;
                }
                if ((int)$r['ENTITY_TYPE'] === 1 && (int)$r['ENTITY_ID'] > 0) { // a line of the cart
                    $basketIds[(int)$r['ENTITY_ID']] = true;
                }
            }
            if ($withCoupon) {
                $q = \Bitrix\Sale\Internals\OrderCouponsTable::getList([
                    'select' => ['ORDER_ID', 'COUPON'],
                    'filter' => ['@ORDER_DISCOUNT_ID' => $orderDiscounts, '@ORDER_ID' => array_keys($withCoupon)],
                ]);
                while ($c = $q->fetch()) {
                    $code = (string)$c['COUPON'];
                    $coupons[$code][(int)$c['ORDER_ID']] = true;
                }
            }
        }
        $products = [];
        $given = 0.0;
        foreach (array_chunk(array_keys($basketIds), 500) as $chunk) {
            $q = BasketTable::getList(['select' => ['PRODUCT_ID', 'PRICE', 'BASE_PRICE', 'QUANTITY'], 'filter' => ['@ID' => $chunk]]);
            while ($b = $q->fetch()) {
                $products[(int)$b['PRODUCT_ID']] = true;
                $given += max(0.0, ((float)$b['BASE_PRICE'] - (float)$b['PRICE'])) * (float)$b['QUANTITY'];
            }
        }
        $byCoupon = [];
        foreach ($coupons as $code => $list) {
            $byCoupon[] = ['coupon' => $code, 'orders' => count($list)];
        }
        usort($byCoupon, static fn($a, $b) => $b['orders'] <=> $a['orders']);

        return [array_keys($products), [
            'orders_with_discount' => count($orders),
            'orders_with_coupon' => count($withCoupon),
            'coupons' => array_slice($byCoupon, 0, 10),
            'discount_given' => self::money($given),
        ]];
    }

    /**
     * Units, revenue, orders and the average selling price of the goods in a period (canceled orders
     * left out), in the main currency, with a row per product.
     */
    private static function goodsFigures(array $productIds, DateTime $from, DateTime $to): array
    {
        $out = ['units' => 0.0, 'revenue' => 0.0, 'orders' => 0, 'average_price' => 0.0, 'by_product' => [], 'other_currencies' => []];
        if (!$productIds) {
            return $out;
        }
        $parents = self::parentsOf($productIds);
        $orders = [];
        $byCurrency = [];
        $lines = [];
        foreach (array_chunk($productIds, 500) as $chunk) {
            $res = BasketTable::getList([
                'select' => ['ORDER_ID', 'PRODUCT_ID', 'NAME', 'PRICE', 'QUANTITY', 'CURRENCY'],
                'filter' => ['@PRODUCT_ID' => $chunk, '>ORDER_ID' => 0, '>=ORDER.DATE_INSERT' => $from, '<=ORDER.DATE_INSERT' => $to, '=ORDER.CANCELED' => 'N'],
                'limit' => 50000,
            ]);
            while ($row = $res->fetch()) {
                $lines[] = $row;
                $byCurrency[(string)$row['CURRENCY']] = ($byCurrency[(string)$row['CURRENCY']] ?? 0) + (float)$row['PRICE'] * (float)$row['QUANTITY'];
            }
        }
        arsort($byCurrency);
        $main = (string)(array_key_first($byCurrency) ?? '');
        foreach ($lines as $row) {
            if ((string)$row['CURRENCY'] !== $main) {
                $out['other_currencies'][(string)$row['CURRENCY']] = true;
                continue;
            }
            $qty = (float)$row['QUANTITY'];
            $sum = (float)$row['PRICE'] * $qty;
            $out['units'] += $qty;
            $out['revenue'] += $sum;
            $orders[(int)$row['ORDER_ID']] = true;
            $pid = $parents[(int)$row['PRODUCT_ID']] ?? (int)$row['PRODUCT_ID'];
            $out['by_product'][$pid] ??= ['name' => (string)$row['NAME'], 'units' => 0.0, 'revenue' => 0.0];
            $out['by_product'][$pid]['units'] += $qty;
            $out['by_product'][$pid]['revenue'] += $sum;
        }
        $out['orders'] = count($orders);
        $out['average_price'] = $out['units'] > 0 ? self::money($out['revenue'] / $out['units']) : 0.0;
        $out['revenue'] = self::money($out['revenue']);
        $out['other_currencies'] = array_keys($out['other_currencies']);
        if ($parents) {
            $names = self::namesOf(array_values($parents));
            foreach ($out['by_product'] as $pid => &$row) {
                if (isset($names[$pid])) {
                    $row['name'] = $names[$pid];
                }
            }
            unset($row);
        }

        return $out;
    }
}
