<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;
use Regiomedia\AgentGate\Config;
use Regiomedia\AgentGate\ToolError;

/**
 * Аналитика продаж для агента. Только чтение и только итоги.
 *
 * Считает сервер — агент получает цифры, а не тысячи заказов. Персональных
 * данных покупателей здесь нет вовсе: ни имён, ни телефонов, ни адресов, ни почты.
 * Покупатель — номер. Модели агентов работают на серверах за рубежом, и передача
 * им персональных данных была бы трансграничной (152-ФЗ).
 */
final class Sales
{
    /** Больше заказов за период не считаем: защита сервера сайта. */
    private const MAX_ORDERS = 100000;

    public static function available(): bool
    {
        return Loader::includeModule('sale') && Loader::includeModule('catalog') && Loader::includeModule('iblock');
    }

    /** Период из дат агента: по умолчанию последние 30 дней. @return array{0:DateTime, 1:DateTime, 2:int} начало, конец, дней */
    public static function period(string $from, string $to, int $defaultDays = 30): array
    {
        $end = $to !== '' ? strtotime($to . ' 23:59:59') : time();
        $start = $from !== '' ? strtotime($from . ' 00:00:00') : strtotime('-' . ($defaultDays - 1) . ' days 00:00:00', $end);
        if ($end === false || $start === false || $start > $end) {
            throw new ToolError('Период не разобран: даты пишите как 2026-11-01, начало раньше конца.');
        }
        if ($end - $start > 3 * 366 * 86400) {
            throw new ToolError('Период больше трёх лет: возьмите короче.');
        }
        return [DateTime::createFromTimestamp($start), DateTime::createFromTimestamp($end), (int) round(($end - $start) / 86400)];
    }

    /** Итоги продаж: заказы, выручка, средний чек, отмены, оплаты — и по шагам периода. */
    public static function summary(DateTime $from, DateTime $to, string $step): array
    {
        $orders = self::orders($from, $to);
        $series = [];
        $totals = ['orders' => 0, 'canceled' => 0, 'paid' => 0, 'revenue' => 0.0, 'revenue_paid' => 0.0];
        $byStatus = [];
        $byPay = [];
        $byDelivery = [];
        $notCounted = [];
        foreach ($orders as $id => $order) {
            if ($order['SKIP']) {
                // проверочные и прочие статусы, которые владелец не считает продажей
                $notCounted[$order['STATUS_ID']] = ($notCounted[$order['STATUS_ID']] ?? 0) + 1;
                unset($orders[$id]);
                continue;
            }
            $key = self::bucket($order['DATE'], $step);
            $series[$key] ??= ['period' => $key, 'orders' => 0, 'canceled' => 0, 'revenue' => 0.0];
            $series[$key]['orders']++;
            $totals['orders']++;
            $byStatus[$order['STATUS_ID']] = ($byStatus[$order['STATUS_ID']] ?? 0) + 1;
            if ($order['CANCELED']) {
                $series[$key]['canceled']++;
                $totals['canceled']++;
                continue;
            }
            $series[$key]['revenue'] += $order['PRICE'];
            $totals['revenue'] += $order['PRICE'];
            if ($order['PAYED']) {
                $totals['paid']++;
                $totals['revenue_paid'] += $order['PRICE'];
            }
        }
        foreach (self::orderParts(array_keys(array_filter($orders, static fn($o) => !$o['CANCELED']))) as $part) {
            if ($part['kind'] === 'pay') {
                $byPay[$part['name']] = ($byPay[$part['name']] ?? 0) + 1;
            } else {
                $byDelivery[$part['name']] = ($byDelivery[$part['name']] ?? 0) + 1;
            }
        }
        $statusNames = self::statusNames();
        arsort($byPay);
        arsort($byDelivery);
        $alive = $totals['orders'] - $totals['canceled'];
        $counted = array_keys(array_filter($orders, static fn($o) => !$o['CANCELED']));
        $split = self::paidSplit($counted);
        $bySegment = [];
        $segmentOf = self::segmentOf(array_values(array_unique(array_map(static fn($o) => $o['USER_ID'], array_intersect_key($orders, array_flip($counted))))));
        if (ShopConfig::segments()) {
            foreach ($counted as $id) {
                $label = $segmentOf[$orders[$id]['USER_ID']] ?? 'прочие покупатели';
                $bySegment[$label] ??= ['segment' => $label, 'orders' => 0, 'revenue' => 0.0];
                $bySegment[$label]['orders']++;
                $bySegment[$label]['revenue'] += $orders[$id]['PRICE'];
            }
            foreach ($bySegment as &$segment) {
                $segment['revenue'] = round($segment['revenue'], 2);
                $segment['average_check'] = round($segment['revenue'] / max(1, $segment['orders']), 2);
            }
            unset($segment);
        }
        ksort($series);
        return [
            'period' => ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')],
            'currency' => self::currency(),
            'orders' => $totals['orders'],
            'canceled' => $totals['canceled'],
            'paid' => $totals['paid'],
            'revenue' => round($totals['revenue'], 2),
            'revenue_paid' => round($totals['revenue_paid'], 2),
            'paid_money' => round($split['money'], 2),
            'paid_from_inner_account' => round($split['inner'], 2),
            'not_counted' => array_map(static fn($id, $count) => ['status' => $statusNames[$id] ?? $id, 'orders' => $count], array_keys($notCounted), $notCounted),
            'by_segment' => array_values($bySegment),
            'average_check' => $alive > 0 ? round($totals['revenue'] / $alive, 2) : 0,
            'by_status' => array_map(static fn($id, $count) => ['status' => $statusNames[$id] ?? $id, 'orders' => $count], array_keys($byStatus), $byStatus),
            'by_payment' => $byPay,
            'by_delivery' => $byDelivery,
            'series' => array_values(array_map(static fn($row) => $row + ['revenue' => round($row['revenue'], 2)], $series)),
            'sites' => ShopConfig::sites(),
            'note' => 'Выручка — сумма неотменённых заказов с доставкой, как в заказе. Отменённые и статусы из not_counted в выручку не входят. paid_from_inner_account — оплачено с внутреннего счёта покупателя (бонусы, баллы, предоплата на счёт): это не новые деньги, отделяйте их от paid_money.',
        ];
    }

    /**
     * Товары за период: топ, падающие (сравнение с предыдущим равным периодом),
     * мёртвый склад (есть остаток, продаж нет), кончились (продаются, остатка нет).
     */
    public static function products(DateTime $from, DateTime $to, int $days, string $mode, string $sort, int $limit, array $iblocks): array
    {
        $now = self::productSales($from, $to);
        $names = [];
        $result = ['period' => ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')], 'mode' => $mode, 'currency' => self::currency()];
        switch ($mode) {
            case 'falling':
                $prevTo = DateTime::createFromTimestamp($from->getTimestamp() - 1);
                $prevFrom = DateTime::createFromTimestamp($from->getTimestamp() - $days * 86400);
                $before = self::productSales($prevFrom, $prevTo);
                $rows = [];
                foreach ($before as $id => $was) {
                    $is = $now[$id] ?? ['qty' => 0, 'revenue' => 0.0, 'orders' => 0];
                    if ($was['revenue'] > 0 && $is['revenue'] < $was['revenue']) {
                        $rows[$id] = ['revenue_before' => round($was['revenue'], 2), 'revenue_now' => round($is['revenue'], 2), 'qty_before' => $was['qty'], 'qty_now' => $is['qty'], 'change_percent' => round(($is['revenue'] - $was['revenue']) / $was['revenue'] * 100, 1)];
                    }
                }
                uasort($rows, static fn($a, $b) => ($a['revenue_now'] - $a['revenue_before']) <=> ($b['revenue_now'] - $b['revenue_before']));
                $result['previous_period'] = ['from' => $prevFrom->format('Y-m-d'), 'to' => $prevTo->format('Y-m-d')];
                break;
            case 'dead':
                $rows = [];
                $stocked = self::stockedProducts($iblocks, 2000);
                foreach ($stocked as $id => $quantity) {
                    if (!isset($now[$id])) {
                        $rows[$id] = ['stock' => $quantity];
                    }
                }
                arsort($rows);
                $result['checked_products'] = count($stocked);
                break;
            case 'out_of_stock':
                $rows = [];
                $state = self::availability(array_keys($now));
                $stock = Catalog::quantities(array_map(static fn($s) => ['type' => $s['type'], 'quantity' => $s['quantity']], $state));
                foreach ($now as $id => $sold) {
                    if (isset($stock[$id]) && $stock[$id] <= 0) {
                        $rows[$id] = ['qty_sold' => $sold['qty'], 'revenue' => round($sold['revenue'], 2), 'stock' => $stock[$id], 'can_buy' => $state[$id]['available']];
                    }
                }
                uasort($rows, static fn($a, $b) => $b['revenue'] <=> $a['revenue']);
                break;
            default:
                $rows = [];
                foreach ($now as $id => $sold) {
                    $rows[$id] = ['qty' => $sold['qty'], 'revenue' => round($sold['revenue'], 2), 'orders' => $sold['orders']];
                }
                $key = $sort === 'qty' ? 'qty' : 'revenue';
                uasort($rows, static fn($a, $b) => $b[$key] <=> $a[$key]);
        }
        $rows = array_slice($rows, 0, $limit, true);
        $names = self::names(array_keys($rows));
        $items = [];
        foreach ($rows as $id => $row) {
            $items[] = ['product_id' => $id, 'name' => $names[$id] ?? '№ ' . $id] + $row;
        }
        $result['items'] = $items;
        $result['note'] = 'Предложения сведены к своим товарам. Отменённые заказы не считаются.';
        return $result;
    }

    /** Воронка: заказы по статусам и брошенные корзины — суммы и товары, без покупателей. */
    public static function funnel(DateTime $from, DateTime $to): array
    {
        $orders = self::orders($from, $to);
        $statusNames = self::statusNames();
        $byStatus = [];
        foreach ($orders as $order) {
            $name = $order['CANCELED'] ? 'отменён' : ($statusNames[$order['STATUS_ID']] ?? $order['STATUS_ID']) . ($order['SKIP'] ? ' (не считается продажей)' : '');
            $byStatus[$name] = ($byStatus[$name] ?? 0) + 1;
        }
        // брошенные корзины: позиции без заказа, не трогались больше суток
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $cut = min($to->getTimestamp(), time() - 86400);
        $where = 'ORDER_ID IS NULL AND LID IN (' . self::sitesSql() . ') AND DATE_UPDATE BETWEEN ' . $helper->convertToDbDateTime($from) . ' AND ' . $helper->convertToDbDateTime(DateTime::createFromTimestamp($cut)) . " AND CAN_BUY = 'Y' AND DELAY = 'N'";
        $carts = $connection->query('SELECT COUNT(DISTINCT FUSER_ID) AS CARTS, SUM(PRICE * QUANTITY) AS SUM_PRICE, COUNT(*) AS LINES_COUNT FROM b_sale_basket WHERE ' . $where)->fetch();
        $lines = $connection->query('SELECT PRODUCT_ID, FUSER_ID, PRICE * QUANTITY AS SUM_PRICE FROM b_sale_basket WHERE ' . $where . ' LIMIT 50000')->fetchAll();
        $parents = Catalog::parents(array_values(array_unique(array_map(static fn($l) => (int) $l['PRODUCT_ID'], $lines))));
        $grouped = [];
        foreach ($lines as $line) {
            $id = $parents[(int) $line['PRODUCT_ID']] ?? (int) $line['PRODUCT_ID'];
            $grouped[$id] ??= ['carts' => [], 'sum' => 0.0];
            $grouped[$id]['carts'][(int) $line['FUSER_ID']] = true;
            $grouped[$id]['sum'] += (float) $line['SUM_PRICE'];
        }
        uasort($grouped, static fn($a, $b) => [count($b['carts']), $b['sum']] <=> [count($a['carts']), $a['sum']]);
        $grouped = array_slice($grouped, 0, 10, true);
        $names = self::names(array_keys($grouped));
        $top = [];
        foreach ($grouped as $id => $row) {
            $top[] = ['product_id' => $id, 'name' => $names[$id] ?? '№ ' . $id, 'carts' => count($row['carts']), 'sum' => round($row['sum'], 2)];
        }
        arsort($byStatus);
        return [
            'period' => ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')],
            'currency' => self::currency(),
            'orders_by_status' => $byStatus,
            'abandoned_carts' => [
                'carts' => (int) ($carts['CARTS'] ?? 0),
                'sum' => round((float) ($carts['SUM_PRICE'] ?? 0), 2),
                'lines' => (int) ($carts['LINES_COUNT'] ?? 0),
                'top_products' => $top,
                'note' => 'Корзина без заказа, не менявшаяся больше суток. Кто её бросил, шлюз не сообщает.',
            ],
        ];
    }

    /** Покупатели без имён: новые и вернувшиеся, доля повторных, распределение по числу заказов. */
    public static function customers(DateTime $from, DateTime $to): array
    {
        $orders = array_filter(self::orders($from, $to), static fn($o) => !$o['CANCELED'] && !$o['SKIP']);
        $users = [];
        foreach ($orders as $order) {
            $users[$order['USER_ID']] = ($users[$order['USER_ID']] ?? 0) + 1;
        }
        $returning = 0;
        $lifetime = ['1' => 0, '2' => 0, '3-5' => 0, '6+' => 0];
        if ($users) {
            $connection = Application::getConnection();
            $helper = $connection->getSqlHelper();
            foreach (array_chunk(array_keys($users), 500) as $chunk) {
                $ids = implode(',', array_map('intval', $chunk));
                $rows = $connection->query('SELECT USER_ID, COUNT(*) AS ALL_ORDERS, SUM(DATE_INSERT < ' . $helper->convertToDbDateTime($from) . ') AS BEFORE_ORDERS FROM b_sale_order o WHERE ' . self::countedSql('o') . ' AND USER_ID IN (' . $ids . ') GROUP BY USER_ID');
                while ($row = $rows->fetch()) {
                    if ((int) $row['BEFORE_ORDERS'] > 0) {
                        $returning++;
                    }
                    $n = (int) $row['ALL_ORDERS'];
                    $lifetime[$n === 1 ? '1' : ($n === 2 ? '2' : ($n <= 5 ? '3-5' : '6+'))]++;
                }
            }
        }
        $total = count($users);
        $repeatInPeriod = count(array_filter($users, static fn($n) => $n > 1));
        return [
            'period' => ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')],
            'customers' => $total,
            'new' => $total - $returning,
            'returning' => $returning,
            'returning_share_percent' => $total > 0 ? round($returning / $total * 100, 1) : 0,
            'ordered_more_than_once_in_period' => $repeatInPeriod,
            'customers_by_lifetime_orders' => $lifetime,
            'note' => 'Покупатель — учётная запись сайта; заказы без входа могут быть одной записью на многих. Имён и контактов шлюз не отдаёт.',
        ];
    }

    /** Заказ по номеру: состав, суммы, статус, оплата, доставка. Контакты и адрес скрыты. */
    public static function order(string $number): array
    {
        $number = trim($number);
        $filter = ctype_digit($number) ? ['LOGIC' => 'OR', '=ID' => (int) $number, '=ACCOUNT_NUMBER' => $number] : ['=ACCOUNT_NUMBER' => $number];
        $row = \Bitrix\Sale\Internals\OrderTable::getList(['select' => ['ID', 'ACCOUNT_NUMBER', 'LID', 'DATE_INSERT', 'STATUS_ID', 'CANCELED', 'PAYED', 'PRICE', 'PRICE_DELIVERY', 'DISCOUNT_VALUE', 'CURRENCY', 'USER_ID'], 'filter' => [$filter, '@LID' => ShopConfig::sites()]])->fetch();
        if (!$row) {
            throw new ToolError('Заказа «' . $number . '» на этом сайте нет.');
        }
        $id = (int) $row['ID'];
        $items = [];
        foreach (\Bitrix\Sale\Internals\BasketTable::getList(['select' => ['PRODUCT_ID', 'NAME', 'PRICE', 'QUANTITY', 'DISCOUNT_PRICE'], 'filter' => ['=ORDER_ID' => $id]])->fetchAll() as $item) {
            $items[] = ['product_id' => (int) $item['PRODUCT_ID'], 'name' => (string) $item['NAME'], 'price' => (float) $item['PRICE'], 'quantity' => (float) $item['QUANTITY'], 'discount' => (float) $item['DISCOUNT_PRICE']];
        }
        $pay = [];
        $delivery = [];
        foreach (self::orderParts([$id]) as $part) {
            if ($part['kind'] === 'pay') {
                $pay[] = $part['name'];
            } else {
                $delivery[] = $part['name'];
            }
        }
        return [
            'order' => (string) $row['ACCOUNT_NUMBER'],
            'date' => $row['DATE_INSERT']->format('Y-m-d H:i'),
            'status' => self::statusNames()[$row['STATUS_ID']] ?? $row['STATUS_ID'],
            'canceled' => $row['CANCELED'] === 'Y',
            'paid' => $row['PAYED'] === 'Y',
            'sum' => (float) $row['PRICE'],
            'delivery_price' => (float) $row['PRICE_DELIVERY'],
            'discount' => (float) $row['DISCOUNT_VALUE'],
            'currency' => (string) $row['CURRENCY'],
            'customer' => 'покупатель № ' . (int) $row['USER_ID'],
            'payment' => array_values(array_unique($pay)),
            'delivery' => array_values(array_unique($delivery)),
            'items' => $items,
            'note' => 'Имя, телефон, почта, адрес и комментарии покупателя скрыты: шлюз не отдаёт персональные данные.',
        ];
    }

    /** Маржа по товарам или брендам — по суточным итогам модуля «Прибыль», если он стоит. */
    public static function margin(DateTime $from, DateTime $to, string $by, int $limit): array
    {
        $connection = Application::getConnection();
        if (!\Bitrix\Main\ModuleManager::isModuleInstalled('regiomedia.profit') || !$connection->isTableExists('op_pf_day')) {
            throw new ToolError('Маржа считается модулем «Прибыль», а он на сайте не установлен. Без него у шлюза нет закупочных цен по продажам.');
        }
        $helper = $connection->getSqlHelper();
        $group = $by === 'brand' ? 'BRAND' : 'PARENT_ID';
        $rows = $connection->query(
            'SELECT ' . $group . ' AS G, SUM(REVENUE) AS REVENUE, SUM(COST) AS COST, SUM(PROFIT) AS PROFIT, SUM(NO_COST_REVENUE) AS NO_COST, SUM(QTY) AS QTY FROM op_pf_day'
            . ' WHERE SITE_ID IN (' . self::sitesSql() . ') AND DAY BETWEEN ' . $helper->convertToDbDate($from) . ' AND ' . $helper->convertToDbDate($to)
            . ' GROUP BY ' . $group . ' ORDER BY PROFIT DESC'
        )->fetchAll();
        $total = ['revenue' => 0.0, 'cost' => 0.0, 'profit' => 0.0, 'no_cost_revenue' => 0.0];
        $items = [];
        foreach ($rows as $row) {
            $revenue = (float) $row['REVENUE'];
            foreach (['revenue' => 'REVENUE', 'cost' => 'COST', 'profit' => 'PROFIT', 'no_cost_revenue' => 'NO_COST'] as $k => $f) {
                $total[$k] += (float) $row[$f];
            }
            $items[] = ['key' => $row['G'], 'qty' => (float) $row['QTY'], 'revenue' => round($revenue, 2), 'profit' => round((float) $row['PROFIT'], 2), 'margin_percent' => $revenue > 0 ? round((float) $row['PROFIT'] / $revenue * 100, 1) : null, 'revenue_without_cost' => round((float) $row['NO_COST'], 2)];
        }
        if ($by !== 'brand') {
            $names = self::names(array_map('intval', array_column($items, 'key')));
            foreach ($items as &$item) {
                $item = ['product_id' => (int) $item['key'], 'name' => $names[(int) $item['key']] ?? '№ ' . $item['key']] + array_diff_key($item, ['key' => 0]);
            }
            unset($item);
        } else {
            foreach ($items as &$item) {
                $item = ['brand' => $item['key'] !== '' ? $item['key'] : 'без бренда'] + array_diff_key($item, ['key' => 0]);
            }
            unset($item);
        }
        $worst = $items;
        usort($worst, static fn($a, $b) => ($a['margin_percent'] ?? 999) <=> ($b['margin_percent'] ?? 999));
        return [
            'period' => ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')],
            'by' => $by === 'brand' ? 'бренды' : 'товары',
            'currency' => self::currency(),
            'revenue' => round($total['revenue'], 2),
            'profit' => round($total['profit'], 2),
            'margin_percent' => $total['revenue'] > 0 ? round($total['profit'] / $total['revenue'] * 100, 1) : null,
            'revenue_without_cost' => round($total['no_cost_revenue'], 2),
            'top_by_profit' => array_slice($items, 0, $limit),
            'lowest_margin' => array_slice($worst, 0, min(10, $limit)),
            'note' => 'Прибыль — после закупки, эквайринга, доставки, упаковки и налога, как настроено в модуле «Прибыль». revenue_without_cost — выручка товаров без закупочной цены: по ним прибыль не посчитана.',
        ];
    }

    // ---------- данные ----------

    /** Условие «заказ считается продажей»: сайты аналитики, не отменён, статус не из пропускаемых. */
    private static function countedSql(string $alias): string
    {
        $helper = Application::getConnection()->getSqlHelper();
        $sql = "{$alias}.CANCELED = 'N' AND {$alias}.LID IN (" . self::sitesSql() . ')';
        $skip = ShopConfig::skipStatuses();
        if ($skip) {
            $sql .= " AND {$alias}.STATUS_ID NOT IN ('" . implode("','", array_map([$helper, 'forSql'], $skip)) . "')";
        }
        return $sql;
    }

    private static function sitesSql(): string
    {
        $helper = Application::getConnection()->getSqlHelper();
        return "'" . implode("','", array_map([$helper, 'forSql'], ShopConfig::sites())) . "'";
    }

    /** Оплаты заказов: деньгами и с внутреннего счёта (бонусы, баллы). @return array{money:float, inner:float} */
    private static function paidSplit(array $orderIds): array
    {
        $inner = (int) \Bitrix\Sale\PaySystem\Manager::getInnerPaySystemId();
        $split = ['money' => 0.0, 'inner' => 0.0];
        foreach (array_chunk($orderIds, 1000) as $chunk) {
            foreach (\Bitrix\Sale\Internals\PaymentTable::getList(['select' => ['SUM', 'PAY_SYSTEM_ID'], 'filter' => ['@ORDER_ID' => $chunk, '=PAID' => 'Y']])->fetchAll() as $row) {
                $split[(int) $row['PAY_SYSTEM_ID'] === $inner && $inner > 0 ? 'inner' : 'money'] += (float) $row['SUM'];
            }
        }
        return $split;
    }

    /** Сегменты покупателей по группам: покупатель => подпись сегмента. @return array<int, string> */
    private static function segmentOf(array $userIds): array
    {
        $segments = ShopConfig::segments();
        $result = [];
        if (!$segments || !$userIds) {
            return $result;
        }
        $connection = Application::getConnection();
        foreach (array_chunk($userIds, 1000) as $chunk) {
            $rows = $connection->query('SELECT USER_ID, GROUP_ID FROM b_user_group WHERE GROUP_ID IN (' . implode(',', array_map('intval', array_keys($segments))) . ') AND USER_ID IN (' . implode(',', array_map('intval', $chunk)) . ')');
            while ($row = $rows->fetch()) {
                $result[(int) $row['USER_ID']] ??= $segments[(int) $row['GROUP_ID']];
            }
        }
        return $result;
    }

    /** Заказы сайта за период: только суммы и статусы. @return array<int, array> */
    private static function orders(DateTime $from, DateTime $to): array
    {
        $skip = ShopConfig::skipStatuses();
        $orders = [];
        $rows = \Bitrix\Sale\Internals\OrderTable::getList([
            'select' => ['ID', 'DATE_INSERT', 'STATUS_ID', 'CANCELED', 'PAYED', 'PRICE', 'USER_ID'],
            'filter' => ['@LID' => ShopConfig::sites(), '>=DATE_INSERT' => $from, '<=DATE_INSERT' => $to],
            'limit' => self::MAX_ORDERS + 1,
        ]);
        while ($row = $rows->fetch()) {
            $orders[(int) $row['ID']] = ['DATE' => $row['DATE_INSERT']->getTimestamp(), 'STATUS_ID' => (string) $row['STATUS_ID'], 'CANCELED' => $row['CANCELED'] === 'Y', 'SKIP' => in_array((string) $row['STATUS_ID'], $skip, true), 'PAYED' => $row['PAYED'] === 'Y', 'PRICE' => (float) $row['PRICE'], 'USER_ID' => (int) $row['USER_ID']];
        }
        if (count($orders) > self::MAX_ORDERS) {
            throw new ToolError('За период больше ' . self::MAX_ORDERS . ' заказов: возьмите период короче.');
        }
        return $orders;
    }

    /** Продажи по товарам (предложения сведены к товару) за период. @return array<int, array{qty:float, revenue:float, orders:int}> */
    private static function productSales(DateTime $from, DateTime $to): array
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $rows = $connection->query(
            'SELECT b.PRODUCT_ID, SUM(b.QUANTITY) AS QTY, SUM(b.PRICE * b.QUANTITY) AS REVENUE, COUNT(DISTINCT b.ORDER_ID) AS ORDERS'
            . ' FROM b_sale_basket b INNER JOIN b_sale_order o ON o.ID = b.ORDER_ID'
            . ' WHERE ' . self::countedSql('o')
            . ' AND o.DATE_INSERT BETWEEN ' . $helper->convertToDbDateTime($from) . ' AND ' . $helper->convertToDbDateTime($to)
            . ' GROUP BY b.PRODUCT_ID'
        );
        $raw = [];
        while ($row = $rows->fetch()) {
            $raw[(int) $row['PRODUCT_ID']] = ['qty' => (float) $row['QTY'], 'revenue' => (float) $row['REVENUE'], 'orders' => (int) $row['ORDERS']];
        }
        $parents = Catalog::parents(array_keys($raw));
        $result = [];
        foreach ($raw as $id => $sold) {
            $parent = $parents[$id] ?? $id;
            $result[$parent] ??= ['qty' => 0.0, 'revenue' => 0.0, 'orders' => 0];
            $result[$parent]['qty'] += $sold['qty'];
            $result[$parent]['revenue'] += $sold['revenue'];
            $result[$parent]['orders'] += $sold['orders'];
        }
        return $result;
    }

    /** Активные товары с остатком больше нуля. @return array<int, float> */
    private static function stockedProducts(array $iblocks, int $max): array
    {
        $iblocks = Catalog::productIblocks($iblocks);
        if (!$iblocks) {
            return [];
        }
        $products = [];
        $simple = [\Bitrix\Catalog\ProductTable::TYPE_PRODUCT, \Bitrix\Catalog\ProductTable::TYPE_SET];
        $filter = ['IBLOCK_ID' => $iblocks, 'ACTIVE' => 'Y', 'CHECK_PERMISSIONS' => 'N', ['LOGIC' => 'OR', ['TYPE' => $simple, '>QUANTITY' => 0], ['TYPE' => \Bitrix\Catalog\ProductTable::TYPE_SKU]]] + ShopConfig::visibleFilter();
        $rows = \CIBlockElement::GetList(['ID' => 'ASC'], $filter, false, ['nTopCount' => $max], ['ID', 'IBLOCK_ID', 'QUANTITY', 'TYPE']);
        while ($row = $rows->Fetch()) {
            $products[(int) $row['ID']] = ['type' => (int) $row['TYPE'], 'quantity' => (float) $row['QUANTITY']];
        }
        // на складе — только то, что там есть (у товаров с предложениями — сумма по предложениям)
        return array_filter(Catalog::quantities($products), static fn(float $q) => $q > 0);
    }

    /** @return array<int, array{available:bool, quantity:float}> */
    private static function availability(array $ids): array
    {
        $state = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (\Bitrix\Catalog\ProductTable::getList(['select' => ['ID', 'AVAILABLE', 'QUANTITY', 'TYPE'], 'filter' => ['@ID' => $chunk]])->fetchAll() as $row) {
                $state[(int) $row['ID']] = ['available' => $row['AVAILABLE'] === 'Y', 'quantity' => (float) $row['QUANTITY'], 'type' => (int) $row['TYPE']];
            }
        }
        return $state;
    }

    /** Оплаты и доставки заказов: названия систем. */
    private static function orderParts(array $orderIds): array
    {
        $parts = [];
        foreach (array_chunk($orderIds, 1000) as $chunk) {
            foreach (\Bitrix\Sale\Internals\PaymentTable::getList(['select' => ['ORDER_ID', 'PAY_SYSTEM_NAME'], 'filter' => ['@ORDER_ID' => $chunk]])->fetchAll() as $row) {
                $parts[] = ['kind' => 'pay', 'name' => (string) $row['PAY_SYSTEM_NAME']];
            }
            foreach (\Bitrix\Sale\Internals\ShipmentTable::getList(['select' => ['ORDER_ID', 'DELIVERY_NAME'], 'filter' => ['@ORDER_ID' => $chunk, '=SYSTEM' => 'N']])->fetchAll() as $row) {
                $parts[] = ['kind' => 'delivery', 'name' => (string) $row['DELIVERY_NAME']];
            }
        }
        return $parts;
    }

    /** @return array<string, string> */
    private static function statusNames(): array
    {
        $names = [];
        foreach (\Bitrix\Sale\Internals\StatusLangTable::getList(['select' => ['STATUS_ID', 'NAME'], 'filter' => ['=LID' => 'ru']])->fetchAll() as $row) {
            $names[(string) $row['STATUS_ID']] = (string) $row['NAME'];
        }
        return $names;
    }

    /** @return array<int, string> */
    private static function names(array $ids): array
    {
        $names = [];
        foreach (array_chunk(array_filter($ids), 500) as $chunk) {
            foreach (\Bitrix\Iblock\ElementTable::getList(['select' => ['ID', 'NAME'], 'filter' => ['@ID' => $chunk]])->fetchAll() as $row) {
                $names[(int) $row['ID']] = (string) $row['NAME'];
            }
        }
        return $names;
    }

    private static function currency(): string
    {
        return (string) (\Bitrix\Sale\Internals\SiteCurrencyTable::getSiteCurrency(Config::siteId()) ?: 'RUB');
    }

    private static function bucket(int $time, string $step): string
    {
        switch ($step) {
            case 'day':
                return date('Y-m-d', $time);
            case 'week':
                return date('o-\WW', $time);
            default:
                return date('Y-m', $time);
        }
    }
}
