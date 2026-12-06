<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;
use Regiomedia\AgentGate\ToolError;

/**
 * Правила работы с корзиной (скидки модуля «Магазин»): только чтение.
 *
 * Условия и действия правила хранятся деревом CLASS_ID / DATA / CHILDREN.
 * Агенту дерево отдаётся словами, с названиями товаров, разделов, групп
 * пользователей и служб доставки. Покупателей здесь нет: ни кто
 * пользовался скидкой, ни кому выдан купон, — только числа.
 */
final class Promo
{
    /** Больше правил разом не отдаём: защита ответа. */
    private const MAX_RULES = 300;

    /** Сколько названий перечислять в одном условии. */
    private const MAX_NAMES = 12;

    public const LOGIC = [
        'Equal' => 'равно',
        'Not' => 'не равно',
        'Great' => 'больше',
        'Less' => 'меньше',
        'EqGr' => 'не меньше',
        'EqLs' => 'не больше',
        'Contain' => 'содержит',
        'NotCont' => 'не содержит',
    ];

    private const COUPON_TYPES = [
        1 => 'на одну позицию корзины',
        2 => 'на один заказ',
        4 => 'многоразовый',
    ];

    private static array $names = [];

    public static function available(): bool
    {
        return Loader::includeModule('sale') && Loader::includeModule('iblock');
    }

    /**
     * Список правил корзины.
     *
     * @param string $status active — действуют сейчас; inactive — выключены или вне срока; all — все
     */
    public static function rules(string $status, string $query): array
    {
        $now = time();
        $usesCoupons = self::couponCounts();
        $rows = Application::getConnection()->query(
            'SELECT ID, NAME, LID, ACTIVE, ACTIVE_FROM, ACTIVE_TO, SORT, PRIORITY, LAST_DISCOUNT, LAST_LEVEL_DISCOUNT, USE_COUPONS, ACTIONS, PRESET_ID, TIMESTAMP_X'
            . ' FROM b_sale_discount WHERE LID IN (' . self::sitesSql() . ') ORDER BY PRIORITY DESC, SORT ASC, ID ASC'
        );
        $list = [];
        $total = 0;
        while ($row = $rows->fetch()) {
            $rule = self::head($row, $now, $usesCoupons);
            if ($query !== '' && mb_stripos($rule['name'], $query) === false) {
                continue;
            }
            if ($status === 'active' && !$rule['works_now']) {
                continue;
            }
            if ($status === 'inactive' && $rule['works_now']) {
                continue;
            }
            $total++;
            if (count($list) >= self::MAX_RULES) {
                continue;
            }
            $rule['action'] = self::actionSummary(self::tree($row['ACTIONS']));
            $list[] = $rule;
        }
        return [
            'rules' => $list,
            'total' => $total,
            'truncated' => $total > count($list),
            'order' => 'Правила применяются по убыванию приоритета, при равном — по сортировке. «Остановить дальнейшее применение» (last_discount) у правила отсекает правила ниже его.',
            'note' => 'Разбор условий, купоны и сколько заказов прошло со скидкой — promo_rule_get. Менять правила агент не может.',
        ];
    }

    /** Правило целиком: условия и действия словами, купоны, заказы со скидкой за период. */
    public static function rule(int $id, DateTime $from, DateTime $to): array
    {
        $connection = Application::getConnection();
        $row = $connection->query('SELECT * FROM b_sale_discount WHERE ID = ' . $id . ' AND LID IN (' . self::sitesSql() . ')')->fetch();
        if (!$row) {
            throw new ToolError('Правила корзины № ' . $id . ' нет на сайтах магазина. Список — promo_rules_list.');
        }
        $rule = self::head($row, time(), self::couponCounts());
        $rule['short_description'] = self::shortDescription((string) ($row['SHORT_DESCRIPTION'] ?? ''));
        $rule['conditions'] = self::describe(self::tree($row['CONDITIONS']), 0, 'cond');
        $rule['actions'] = self::describe(self::tree($row['ACTIONS']), 0, 'act');
        $rule['user_groups'] = self::ruleGroups($id);
        $rule['coupons'] = self::coupons($id);
        $usage = self::usage($from, $to, [$id]);
        $rule['orders_in_period'] = [
            'period' => $from->format('Y-m-d') . ' — ' . $to->format('Y-m-d'),
            'orders' => $usage['rules'][$id]['orders'] ?? 0,
            'revenue' => round($usage['rules'][$id]['revenue'] ?? 0, 2),
            'with_coupon' => $usage['rules'][$id]['with_coupon'] ?? 0,
            'all_orders' => $usage['orders'],
            'note' => 'Заказы, в которых правило сработало; выручка — полная сумма этих заказов. Сколько именно дала скидка, Битрикс по правилам не хранит.',
        ];
        return $rule;
    }

    /** Проверка правил: что, скорее всего, ошибка или забыто. */
    public static function audit(int $days): array
    {
        $now = time();
        $counts = self::couponCounts();
        $rows = Application::getConnection()->query(
            'SELECT ID, NAME, LID, ACTIVE, ACTIVE_FROM, ACTIVE_TO, SORT, PRIORITY, LAST_DISCOUNT, LAST_LEVEL_DISCOUNT, USE_COUPONS, ACTIONS, PRESET_ID, TIMESTAMP_X'
            . ' FROM b_sale_discount WHERE LID IN (' . self::sitesSql() . ') ORDER BY PRIORITY DESC, SORT ASC, ID ASC'
        );
        $heads = [];
        while ($row = $rows->fetch()) {
            $heads[(int) $row['ID']] = self::head($row, $now, $counts) + ['action' => self::actionSummary(self::tree($row['ACTIONS']))];
        }
        $to = new DateTime();
        $from = DateTime::createFromTimestamp($now - $days * 86400);
        $usage = self::usage($from, $to, array_keys($heads));

        $found = ['expired_but_on' => [], 'not_started' => [], 'working_unused' => [], 'coupons_missing' => [], 'stacking' => []];
        $short = static fn(array $r): array => ['id' => $r['id'], 'name' => $r['name'], 'priority' => $r['priority'], 'sort' => $r['sort'], 'active_to' => $r['active_to'], 'action' => $r['action']];
        $byPriority = [];
        foreach ($heads as $id => $r) {
            if ($r['active'] && $r['active_to'] !== '' && strtotime($r['active_to']) < $now) {
                $found['expired_but_on'][] = $short($r);
            }
            if ($r['active'] && $r['active_from'] !== '' && strtotime($r['active_from']) > $now) {
                $found['not_started'][] = $short($r) + ['active_from' => $r['active_from']];
            }
            if ($r['works_now'] && empty($usage['rules'][$id]['orders']) && (!$r['uses_coupons'] || $r['coupons']['active'] > 0)) {
                $found['working_unused'][] = $short($r);
            }
            if ($r['works_now'] && $r['uses_coupons'] && $r['coupons']['active'] === 0) {
                $found['coupons_missing'][] = $short($r);
            }
            if ($r['works_now'] && !$r['uses_coupons']) {
                $byPriority[$r['priority']][] = $r;
            }
        }
        foreach ($byPriority as $priority => $group) {
            $open = array_values(array_filter($group, static fn($r) => !$r['last_discount']));
            if (count($open) > 1) {
                $found['stacking'][] = ['priority' => $priority, 'rules' => array_map($short, $open)];
            }
        }
        $top = [];
        foreach ($usage['rules'] as $id => $u) {
            if (isset($heads[$id])) {
                $top[] = ['id' => $id, 'name' => $heads[$id]['name'], 'orders' => $u['orders'], 'share_of_orders' => $usage['orders'] ? round($u['orders'] / $usage['orders'] * 100, 1) : 0, 'revenue' => round($u['revenue'], 2)];
            }
        }
        usort($top, static fn($a, $b) => $b['orders'] <=> $a['orders']);
        // недавно истёкшие — сверху: их чаще всего забыли продлить
        usort($found['expired_but_on'], static fn($a, $b) => strcmp($b['active_to'], $a['active_to']));
        // длинные списки режем: агенту хватит примеров и числа, остальное — promo_rules_list
        $cut = static fn(array $rules): array => ['count' => count($rules), 'rules' => array_slice($rules, 0, 25), 'more' => max(0, count($rules) - 25)];
        return [
            'period_days' => $days,
            'rules_total' => count($heads),
            'working_now' => count(array_filter($heads, static fn($r) => $r['works_now'])),
            'orders_in_period' => $usage['orders'],
            'orders_with_any_rule' => $usage['with_any'],
            'most_used' => array_slice($top, 0, 15),
            'findings' => [
                'expired_but_on' => ['what' => 'Включены, но срок вышел: на сайте не действуют, в списке мешают. Выключить или продлить.', ] + $cut($found['expired_but_on']),
                'not_started' => ['what' => 'Включены, срок ещё не начался. Проверьте даты.', ] + $cut($found['not_started']),
                'working_unused' => ['what' => 'Действуют сейчас, но за ' . $days . ' дней ни в одном заказе не сработали: условия не выполняются или правило перекрыто другим.', ] + $cut($found['working_unused']),
                'coupons_missing' => ['what' => 'Работают только по купону, а активных купонов нет: скидку получить нельзя.', ] + $cut($found['coupons_missing']),
                'stacking' => ['what' => 'Несколько правил без купона на одном приоритете и без «остановить дальнейшее применение»: если условия совпадут, скидки сложатся. Проверьте, что так задумано.', 'groups' => $found['stacking']],
            ],
            'note' => 'Подробно о правиле — promo_rule_get. Менять правила агент не может: предложите человеку, что поправить в админке («Магазин» → «Маркетинг» → «Правила работы с корзиной»).',
        ];
    }

    /** Шапка правила для списков. */
    private static function head(array $row, int $now, array $coupons): array
    {
        $from = self::date($row['ACTIVE_FROM']);
        $to = self::date($row['ACTIVE_TO']);
        $active = $row['ACTIVE'] === 'Y';
        $inTime = ($from === '' || strtotime($from) <= $now) && ($to === '' || strtotime($to) >= $now);
        $id = (int) $row['ID'];
        $usesCoupons = $row['USE_COUPONS'] === 'Y';
        return [
            'id' => $id,
            'name' => (string) $row['NAME'],
            'site' => (string) $row['LID'],
            'active' => $active,
            'active_from' => $from,
            'active_to' => $to,
            'works_now' => $active && $inTime,
            'priority' => (int) $row['PRIORITY'],
            'sort' => (int) $row['SORT'],
            'last_discount' => $row['LAST_DISCOUNT'] === 'Y',
            'last_level_discount' => ($row['LAST_LEVEL_DISCOUNT'] ?? 'N') === 'Y',
            'uses_coupons' => $usesCoupons,
            'coupons' => $usesCoupons ? ($coupons[$id] ?? ['total' => 0, 'active' => 0]) : ['total' => 0, 'active' => 0],
            'preset' => self::preset((string) ($row['PRESET_ID'] ?? '')),
            'changed' => self::date($row['TIMESTAMP_X']),
        ];
    }

    private static function date($value): string
    {
        if ($value instanceof \Bitrix\Main\Type\Date) {
            return $value->format('Y-m-d H:i:s');
        }
        $value = trim((string) $value);
        if ($value === '' || strpos($value, '0000-00-00') === 0) {
            return '';
        }
        $ts = strtotime($value);
        return $ts ? date('Y-m-d H:i:s', $ts) : '';
    }

    /** Мастер, которым создано правило: короткое имя класса. */
    private static function preset(string $preset): string
    {
        if ($preset === '') {
            return '';
        }
        $parts = explode('\\', $preset);
        return (string) end($parts);
    }

    private static function shortDescription(string $raw): array
    {
        $data = $raw !== '' ? @unserialize($raw, ['allowed_classes' => false]) : null;
        return is_array($data) ? $data : [];
    }

    private static function tree($raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        $raw = (string) $raw;
        if ($raw === '') {
            return [];
        }
        $data = @unserialize($raw, ['allowed_classes' => false]);
        return is_array($data) ? $data : [];
    }

    /** @return array<int, array{total:int, active:int}> */
    private static function couponCounts(): array
    {
        $result = [];
        $rows = Application::getConnection()->query(
            "SELECT DISCOUNT_ID, COUNT(*) AS N, SUM(ACTIVE = 'Y' AND (ACTIVE_TO IS NULL OR ACTIVE_TO > NOW()) AND (MAX_USE = 0 OR USE_COUNT < MAX_USE) AND NOT (TYPE IN (1, 2) AND USE_COUNT > 0)) AS A"
            . ' FROM b_sale_discount_coupon GROUP BY DISCOUNT_ID'
        );
        while ($row = $rows->fetch()) {
            $result[(int) $row['DISCOUNT_ID']] = ['total' => (int) $row['N'], 'active' => (int) $row['A']];
        }
        return $result;
    }

    /** Купоны правила: сколько каких, коды — только у многоразовых общих купонов. */
    private static function coupons(int $id): array
    {
        $connection = Application::getConnection();
        $rows = $connection->query(
            "SELECT TYPE, COUNT(*) AS N, SUM(ACTIVE = 'Y') AS ON_, SUM(USE_COUNT > 0) AS USED, SUM(USER_ID > 0) AS PERSONAL"
            . ' FROM b_sale_discount_coupon WHERE DISCOUNT_ID = ' . $id . ' GROUP BY TYPE'
        );
        $byType = [];
        while ($row = $rows->fetch()) {
            $byType[] = [
                'type' => self::COUPON_TYPES[(int) $row['TYPE']] ?? ('вид ' . (int) $row['TYPE']),
                'total' => (int) $row['N'],
                'switched_on' => (int) $row['ON_'],
                'used_at_least_once' => (int) $row['USED'],
                'personal' => (int) $row['PERSONAL'],
            ];
        }
        $codes = [];
        $rows = $connection->query(
            "SELECT COUPON, ACTIVE, ACTIVE_FROM, ACTIVE_TO, MAX_USE, USE_COUNT FROM b_sale_discount_coupon WHERE DISCOUNT_ID = " . $id
            . " AND TYPE = 4 AND (USER_ID IS NULL OR USER_ID = 0) ORDER BY ACTIVE DESC, USE_COUNT DESC LIMIT 10"
        );
        while ($row = $rows->fetch()) {
            $codes[] = [
                'code' => (string) $row['COUPON'],
                'on' => $row['ACTIVE'] === 'Y',
                'active_to' => self::date($row['ACTIVE_TO']),
                'max_use' => (int) $row['MAX_USE'],
                'used' => (int) $row['USE_COUNT'],
            ];
        }
        return [
            'by_type' => $byType,
            'public_codes' => $codes,
            'note' => 'Коды показаны только у многоразовых купонов, не привязанных к покупателю (промокоды для всех). Одноразовые и личные купоны — только числом.',
        ];
    }

    /** Группы пользователей, для которых задано правило (вкладка «Группы пользователей»). */
    private static function ruleGroups(int $id): array
    {
        $ids = [];
        try {
            $rows = Application::getConnection()->query('SELECT GROUP_ID FROM b_sale_discount_group WHERE DISCOUNT_ID = ' . $id);
            while ($row = $rows->fetch()) {
                $ids[] = (int) $row['GROUP_ID'];
            }
        } catch (\Throwable $e) {
            return [];
        }
        $names = self::names('group', $ids);
        return array_map(static fn(int $g) => $names[$g] ?? ('группа ' . $g), $ids);
    }

    /**
     * Заказы за период, в которых сработали правила.
     *
     * @param int[] $ids правила
     * @return array{orders:int, with_any:int, rules: array<int, array{orders:int, revenue:float, with_coupon:int}>}
     */
    private static function usage(DateTime $from, DateTime $to, array $ids): array
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $period = 'o.DATE_INSERT BETWEEN ' . $helper->convertToDbDateTime($from) . ' AND ' . $helper->convertToDbDateTime($to);
        $where = "o.CANCELED = 'N' AND o.LID IN (" . self::sitesSql() . ')';
        $skip = ShopConfig::skipStatuses();
        if ($skip) {
            $where .= " AND o.STATUS_ID NOT IN ('" . implode("','", array_map([$helper, 'forSql'], $skip)) . "')";
        }
        $orders = (int) ($connection->query('SELECT COUNT(*) AS N FROM b_sale_order o WHERE ' . $where . ' AND ' . $period)->fetch()['N'] ?? 0);
        $result = ['orders' => $orders, 'with_any' => 0, 'rules' => []];
        if (!$ids || $orders === 0) {
            return $result;
        }
        $ids = array_map('intval', $ids);
        $rows = $connection->query(
            'SELECT od.DISCOUNT_ID AS DID, o.ID AS OID, o.PRICE AS PRICE, MAX(r.COUPON_ID > 0) AS WITH_COUPON'
            . ' FROM b_sale_order o'
            . ' INNER JOIN b_sale_order_rules r ON r.ORDER_ID = o.ID'
            . ' INNER JOIN b_sale_order_discount od ON od.ID = r.ORDER_DISCOUNT_ID'
            . " WHERE {$where} AND {$period} AND r.APPLY = 'Y' AND od.MODULE_ID = 'sale' AND od.DISCOUNT_ID IN (" . implode(',', $ids) . ')'
            . ' GROUP BY od.DISCOUNT_ID, o.ID, o.PRICE'
        );
        $any = [];
        while ($row = $rows->fetch()) {
            $id = (int) $row['DID'];
            $result['rules'][$id] ??= ['orders' => 0, 'revenue' => 0.0, 'with_coupon' => 0];
            $result['rules'][$id]['orders']++;
            $result['rules'][$id]['revenue'] += (float) $row['PRICE'];
            $result['rules'][$id]['with_coupon'] += (int) $row['WITH_COUPON'];
            $any[(int) $row['OID']] = true;
        }
        $result['with_any'] = count($any);
        return $result;
    }

    private static function sitesSql(): string
    {
        $helper = Application::getConnection()->getSqlHelper();
        return "'" . implode("','", array_map([$helper, 'forSql'], ShopConfig::sites())) . "'";
    }

    /** Действие правила одной строкой для списка. */
    private static function actionSummary(array $tree): string
    {
        $parts = [];
        foreach (($tree['CHILDREN'] ?? []) as $node) {
            $class = (string) ($node['CLASS_ID'] ?? '');
            $data = (array) ($node['DATA'] ?? []);
            switch ($class) {
                case 'ActSaleBsktGrp':
                    $parts[] = self::amount($data) . (empty($node['CHILDREN']) ? ' на все товары' : ' на часть товаров');
                    break;
                case 'ActSaleDelivery':
                    $parts[] = self::amount($data) . ' на доставку';
                    break;
                case 'GiftCondGroup':
                    $parts[] = 'подарок';
                    break;
                default:
                    $parts[] = $class;
            }
        }
        return $parts ? implode('; ', $parts) : 'действие не задано';
    }

    /** «скидка 10%», «наценка 100 руб. на каждый товар», «цена 990 руб.». */
    private static function amount(array $data): string
    {
        $value = (float) ($data['Value'] ?? 0);
        $unit = (string) ($data['Unit'] ?? 'Perc');
        $kind = ['Discount' => 'скидка', 'Extra' => 'наценка', 'Closeout' => 'цена'][(string) ($data['Type'] ?? 'Discount')] ?? (string) ($data['Type'] ?? '');
        $sum = $unit === 'Perc' ? self::num($value) . '%' : self::num($value) . ' руб.' . ($unit === 'CurAll' ? ' на все подходящие товары вместе' : ($unit === 'CurEach' || $unit === 'Cur' ? ' на каждый товар' : ''));
        $max = (float) ($data['Max'] ?? 0);
        return $kind . ' ' . $sum . ($max > 0 ? ', не больше ' . self::num($max) . ' руб.' : '');
    }

    private static function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    // скидку описываем словами, как её прочёл бы менеджер магазина, а не как её хранит ядро
    /**
     * Дерево условий или действий словами: список строк с отступом по вложенности.
     *
     * @return string[]
     */
    private static function describe(array $node, int $depth, string $mode): array
    {
        if (!$node) {
            return [];
        }
        $pad = str_repeat('  ', $depth);
        $class = (string) ($node['CLASS_ID'] ?? '');
        $data = (array) ($node['DATA'] ?? []);
        $children = (array) ($node['CHILDREN'] ?? []);
        $lines = [];
        $sub = static function (string $head) use (&$lines, $children, $depth, $mode, $pad): void {
            $lines[] = $pad . $head;
            foreach ($children as $child) {
                array_push($lines, ...self::describe((array) $child, $depth + 1, $mode));
            }
        };
        $join = self::groupJoin($data);
        switch ($class) {
            case 'CondGroup':
                if (!$children) {
                    $lines[] = $pad . ($mode === 'cond' ? 'Без условий: правило действует на любую корзину.' : 'Действие не задано.');
                    return $lines;
                }
                if ($mode === 'act') {
                    foreach ($children as $child) {
                        array_push($lines, ...self::describe((array) $child, $depth, $mode));
                    }
                    return $lines;
                }
                $sub($join . ':');
                return $lines;
            case 'CondBsktProductGroup':
                $sub((($data['Found'] ?? 'Found') === 'Found' ? 'В корзине есть товар, у которого ' : 'В корзине нет товара, у которого ') . mb_strtolower($join) . ':');
                return $lines;
            case 'CondBsktAmtGroup':
            case 'CondBsktAmtBaseGroup':
            case 'CondBsktCntGroup':
            case 'CondBsktRowGroup':
                $what = ['CondBsktAmtGroup' => 'Сумма товаров', 'CondBsktAmtBaseGroup' => 'Сумма товаров по базовой цене', 'CondBsktCntGroup' => 'Количество товаров', 'CondBsktRowGroup' => 'Число позиций'][$class];
                $head = $what . ' ' . self::logic($data) . ' ' . self::num((float) ($data['Value'] ?? $data['value'] ?? 0));
                $sub($head . ($children ? ', считая товары, у которых ' . mb_strtolower($join) . ':' : ''));
                return $lines;
            case 'CondCumulativeGroup':
                $sub('Накопленная сумма оплаченных заказов покупателя ' . self::logic($data) . ' ' . self::num((float) ($data['Value'] ?? $data['value'] ?? 0)) . ($children ? ', при этом:' : ''));
                return $lines;
            case 'ActSaleBsktGrp':
                $sub(self::cap(self::amount($data)) . ($children ? ' на товары, у которых ' . mb_strtolower($join) . ':' : ' на все товары корзины'));
                return $lines;
            case 'ActSaleSubGrp':
                $sub(self::cap($join) . ':');
                return $lines;
            case 'ActSaleDelivery':
                $lines[] = $pad . self::cap(self::amount($data)) . ' на доставку';
                return $lines;
            case 'GiftCondGroup':
                $sub('Подарок:');
                return $lines;
            case 'GifterCondIBElement':
            case 'GifterCondIBSection':
                $kind = $class === 'GifterCondIBElement' ? 'element' : 'section';
                $how = ($data['Type'] ?? 'all') === 'all' ? 'все из списка' : 'один на выбор';
                $lines[] = $pad . 'В подарок (' . $how . '): ' . self::listNames($kind, (array) ($data['Value'] ?? []));
                return $lines;
        }
        $lines[] = $pad . self::leaf($class, $data);
        foreach ($children as $child) {
            array_push($lines, ...self::describe((array) $child, $depth + 1, $mode));
        }
        return $lines;
    }

    private static function cap(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    private static function groupJoin(array $data): string
    {
        $all = ($data['All'] ?? 'AND') === 'AND';
        $true = ($data['True'] ?? 'True') === 'True';
        if ($all) {
            return $true ? 'Выполняются все условия' : 'Не выполняется ни одно из условий';
        }
        return $true ? 'Выполняется хотя бы одно условие' : 'Не выполняется хотя бы одно условие';
    }

    private static function logic(array $data): string
    {
        $logic = (string) ($data['logic'] ?? 'Equal');
        return self::LOGIC[$logic] ?? $logic;
    }

    /** Простое условие словами. */
    private static function leaf(string $class, array $data): string
    {
        $values = $data['value'] ?? $data['Value'] ?? '';
        $list = is_array($values) ? $values : [$values];
        $logic = self::logic($data);
        // для списков: «Товар: «А», «Б»» или «Товар — не «А»»
        $in = (($data['logic'] ?? 'Equal') === 'Not') ? ' — кроме ' : ': ';
        switch ($class) {
            case 'BX:CondMainUserGroupId':
                return 'Группа покупателя' . $in . self::listNames('group', $list);
            case 'CondIBElement':
            case 'CondBsktFldProduct':
                return 'Товар' . $in . self::listNames('element', $list);
            case 'CondIBSection':
                return 'Раздел каталога' . $in . self::listNames('section', $list);
            case 'CondIBIBlock':
                return 'Инфоблок' . $in . self::listNames('iblock', $list);
            case 'CondSaleDelivery':
                return 'Служба доставки' . $in . self::listNames('delivery', $list);
            case 'CondSalePaySystem':
                return 'Способ оплаты' . $in . self::listNames('pay', $list);
            case 'CondCatalogPriceType':
                return 'Тип цены' . $in . self::listNames('price', $list);
            case 'CondSaleOrderSumm':
                return 'Сумма заказа ' . $logic . ' ' . self::num((float) reset($list));
            case 'CondBsktFldQuantity':
                return 'Количество этого товара в корзине ' . $logic . ' ' . self::num((float) reset($list));
            case 'CondBsktFldSumm':
                return 'Сумма по этой позиции ' . $logic . ' ' . self::num((float) reset($list));
            case 'CondBsktFldPrice':
                return 'Цена товара ' . $logic . ' ' . self::num((float) reset($list));
        }
        if (preg_match('/^CondIBProp:(\d+):(\d+)$/', $class, $m)) {
            [$name, $value] = self::property((int) $m[2], $list);
            return 'Свойство «' . $name . '»' . (in_array($data['logic'] ?? 'Equal', ['Equal', 'Not'], true) ? $in : ' ' . $logic . ' ') . $value;
        }
        return $class . ' ' . $logic . ' ' . implode(', ', array_map('strval', $list)) . ' (вид условия шлюзу не знаком, показан как есть)';
    }

    /** Название свойства и значения словами. @return array{0:string, 1:string} */
    private static function property(int $propertyId, array $values): array
    {
        static $props = [];
        if (!isset($props[$propertyId])) {
            $props[$propertyId] = \Bitrix\Iblock\PropertyTable::getList(['select' => ['ID', 'NAME', 'PROPERTY_TYPE', 'LINK_IBLOCK_ID'], 'filter' => ['=ID' => $propertyId]])->fetch() ?: ['NAME' => 'свойство ' . $propertyId, 'PROPERTY_TYPE' => 'S'];
        }
        $prop = $props[$propertyId];
        switch ($prop['PROPERTY_TYPE']) {
            case 'L':
                $text = self::listNames('enum', $values);
                break;
            case 'E':
                $text = self::listNames('element', $values);
                break;
            case 'G':
                $text = self::listNames('section', $values);
                break;
            default:
                $text = implode(', ', array_map(static fn($v) => '«' . $v . '»', $values));
        }
        return [(string) $prop['NAME'], $text];
    }

    /** «Название (№ 12), Название (№ 15) и ещё 40». */
    private static function listNames(string $kind, array $ids): string
    {
        $ids = array_values(array_filter(array_map('strval', $ids), static fn($v) => $v !== ''));
        if (!$ids) {
            return '(не задано)';
        }
        $names = self::names($kind, array_slice($ids, 0, self::MAX_NAMES));
        $out = [];
        foreach (array_slice($ids, 0, self::MAX_NAMES) as $id) {
            $out[] = isset($names[$id]) ? '«' . $names[$id] . '» (№ ' . $id . ')' : '№ ' . $id;
        }
        $more = count($ids) - self::MAX_NAMES;
        return implode(', ', $out) . ($more > 0 ? ' и ещё ' . $more : '');
    }

    /** Названия по номерам. @return array<string|int, string> */
    private static function names(string $kind, array $ids): array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));
        $need = array_values(array_filter($ids, static fn($id) => !array_key_exists($kind . ':' . $id, self::$names)));
        if ($need) {
            foreach ($need as $id) {
                self::$names[$kind . ':' . $id] = null;
            }
            try {
                foreach (self::fetchNames($kind, $need) as $id => $name) {
                    self::$names[$kind . ':' . $id] = $name;
                }
            } catch (\Throwable $e) {
                // нет модуля или таблицы: останутся номера
            }
        }
        $result = [];
        foreach ($ids as $id) {
            if (self::$names[$kind . ':' . $id] !== null) {
                $result[$id] = self::$names[$kind . ':' . $id];
            }
        }
        return $result;
    }

    /** @return array<string, string> */
    private static function fetchNames(string $kind, array $ids): array
    {
        $numeric = array_values(array_filter(array_map('intval', $ids)));
        $result = [];
        $collect = static function ($rows) use (&$result): void {
            foreach ($rows as $row) {
                $result[(string) $row['ID']] = (string) $row['NAME'];
            }
        };
        switch ($kind) {
            case 'group':
                $collect(\Bitrix\Main\GroupTable::getList(['select' => ['ID', 'NAME'], 'filter' => ['@ID' => $numeric]])->fetchAll());
                break;
            case 'element':
                $collect(\Bitrix\Iblock\ElementTable::getList(['select' => ['ID', 'NAME'], 'filter' => ['@ID' => $numeric]])->fetchAll());
                break;
            case 'section':
                $collect(\Bitrix\Iblock\SectionTable::getList(['select' => ['ID', 'NAME'], 'filter' => ['@ID' => $numeric]])->fetchAll());
                break;
            case 'iblock':
                $collect(\Bitrix\Iblock\IblockTable::getList(['select' => ['ID', 'NAME'], 'filter' => ['@ID' => $numeric]])->fetchAll());
                break;
            case 'enum':
                foreach (\Bitrix\Iblock\PropertyEnumerationTable::getList(['select' => ['ID', 'VALUE'], 'filter' => ['@ID' => $numeric]])->fetchAll() as $row) {
                    $result[(string) $row['ID']] = (string) $row['VALUE'];
                }
                break;
            case 'delivery':
                $collect(\Bitrix\Sale\Delivery\Services\Table::getList(['select' => ['ID', 'NAME'], 'filter' => ['@ID' => $numeric]])->fetchAll());
                break;
            case 'pay':
                $collect(\Bitrix\Sale\Internals\PaySystemActionTable::getList(['select' => ['ID', 'NAME'], 'filter' => ['@ID' => $numeric]])->fetchAll());
                break;
            case 'price':
                if (Loader::includeModule('catalog')) {
                    foreach (Catalog::priceTypes() as $id => $type) {
                        if (in_array($id, $numeric, true)) {
                            $result[(string) $id] = (string) ($type['name'] ?? $type['code']);
                        }
                    }
                }
                break;
        }
        return $result;
    }

    /** Для описания условий бонусной программы: названия по номерам. */
    public static function namesFor(string $kind, array $ids): string
    {
        return self::listNames($kind, $ids);
    }
}
