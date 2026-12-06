<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\Type\DateTime;

/**
 * Бонусная программа модуля Logictim («Бонусная система», logictim.balls): только чтение.
 *
 * Правила (профили) — таблица logictim_balls_profiles, условия — дерево
 * controlId / values / children. Остатки — поле пользователя UF_LOGICTIM_BONUS
 * или внутренний счёт магазина, по настройке модуля. История — инфоблок
 * logictim_bonus_operations. Агент получает только итоги: ни одного
 * покупателя, ни одного его остатка, ни подписей операций (в них бывают имена).
 * Код модуля Logictim шлюз не вызывает — только читает его таблицы.
 */
final class Bonus
{
    private const MODULE = 'logictim.balls';
    private const OPERATIONS_IBLOCK = 'logictim_bonus_operations';

    private const TYPES = [
        'order' => 'начисление за заказ',
        'pay_bonus' => 'оплата заказа бонусами',
        'order_referal' => 'начисление за заказ реферала',
        'registration' => 'начисление за регистрацию',
        'birthday' => 'начисление на день рождения',
        'review' => 'начисление за отзыв',
        'subscribe' => 'начисление за подписку',
        'repost' => 'начисление за репост',
        'link' => 'начисление за переход по ссылке',
    ];

    private const PERIODS = ['H' => 'ч.', 'D' => 'дн.', 'W' => 'нед.', 'M' => 'мес.', 'Y' => 'г.'];

    public static function available(): bool
    {
        return ModuleManager::isModuleInstalled(self::MODULE)
            && Application::getConnection()->isTableExists('logictim_balls_profiles');
    }

    /** Правила бонусной программы словами. */
    public static function rules(): array
    {
        $now = time();
        $rows = Application::getConnection()->query('SELECT * FROM logictim_balls_profiles ORDER BY sort ASC, id ASC');
        $list = [];
        while ($row = $rows->fetch()) {
            $type = (string) $row['type'];
            $from = self::date((string) ($row['active_from'] ?? ''));
            $to = self::date((string) ($row['active_to'] ?? ''));
            $active = ($row['active'] ?? '') === 'Y';
            $inTime = ($from === '' || strtotime($from) <= $now) && ($to === '' || strtotime($to) >= $now);
            $rule = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'type' => $type,
                'type_text' => self::TYPES[$type] ?? $type,
                'active' => $active,
                'active_from' => $from,
                'active_to' => $to,
                'works_now' => $active && $inTime,
                'sort' => (int) $row['sort'],
                'changed' => (string) ($row['change_time'] ?? ''),
            ];
            if ($active && $to !== '' && strtotime($to) < $now) {
                $rule['warning'] = 'Включено, но срок вышел.';
            }
            $after = self::period($row['active_after_period'] ?? '', $row['active_after_type'] ?? '');
            $expire = self::period($row['deactive_after_period'] ?? '', $row['deactive_after_type'] ?? '');
            if ($type !== 'pay_bonus') {
                $rule['bonuses_become_active'] = $after === '' || (int) $row['active_after_period'] === 0 ? 'сразу' : 'через ' . $after;
                $rule['bonuses_burn'] = $expire === '' || (int) $row['deactive_after_period'] === 0 ? 'не сгорают' : 'через ' . $expire . ' после начисления';
            }
            $rule['who_and_where'] = self::describe(self::tree($row['profile_conditions'] ?? ''), 0, $type);
            $rule['what'] = self::describe(self::tree($row['conditions'] ?? ''), 0, $type);
            $other = self::tree($row['other_conditions'] ?? '');
            if ($type === 'pay_bonus' && $other) {
                $rule['payment_limits'] = self::paymentLimits($other);
            }
            $list[] = $rule;
        }
        return [
            'rules' => $list,
            'balance_kept_in' => self::bill() === 'field' ? 'бонусный счёт модуля Logictim (поле пользователя)' : 'внутренний счёт покупателя в магазине',
            'note' => 'Остатки и движение бонусов — bonus_summary. Менять правила агент не может: предложите человеку, что поправить в админке («Магазин» → «Бонусная система» → «Профили»).',
        ];
    }

    /** Итоги: сколько бонусов на руках, сколько начислено и списано за период, сколько скоро сгорит. */
    public static function summary(DateTime $from, DateTime $to): array
    {
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $result = [
            'period' => $from->format('Y-m-d') . ' — ' . $to->format('Y-m-d'),
            'balances' => self::balances(),
        ];
        $iblock = self::operationsIblock();
        if (!$iblock) {
            $result['operations'] = 'Истории операций Logictim на сайте нет.';
            return $result;
        }
        $props = self::props((int) $iblock['ID']);
        $join = self::joins((int) $iblock['ID'], (string) $iblock['VERSION'], $props, ['OPERATION_TYPE', 'OPERATION_SUM', 'ORDER_ID']);
        $type = $join['expr']['OPERATION_TYPE'];
        $sum = $join['expr']['OPERATION_SUM'];
        $order = $join['expr']['ORDER_ID'];
        $rows = $connection->query(
            "SELECT {$type} AS T, COUNT(*) AS N, SUM({$sum}) AS S, COUNT(DISTINCT {$order}) AS ORDERS"
            . ' FROM b_iblock_element e ' . $join['sql']
            . ' WHERE e.IBLOCK_ID = ' . (int) $iblock['ID']
            . ' AND e.DATE_CREATE BETWEEN ' . $helper->convertToDbDateTime($from) . ' AND ' . $helper->convertToDbDateTime($to)
            . " GROUP BY {$type}"
        );
        $enum = self::enums((int) ($props['OPERATION_TYPE']['ID'] ?? 0));
        $ops = [];
        $added = 0.0;
        $spent = 0.0;
        while ($row = $rows->fetch()) {
            $code = $enum[(int) $row['T']]['XML_ID'] ?? (string) $row['T'];
            $amount = round((float) $row['S'], 2);
            $ops[] = [
                'type' => $code,
                'what' => $enum[(int) $row['T']]['VALUE'] ?? 'без типа',
                'operations' => (int) $row['N'],
                'bonuses' => $amount,
                'orders' => in_array($code, ['ADD_FROM_ORDER', 'MINUS_FROM_ORDER', 'BACK_FROM_CANCEL', 'MINUS_FROM_ORDER_CANCEL', 'ADD_FROM_REFERAL'], true) ? (int) $row['ORDERS'] : null,
            ];
            if (strpos($code, 'ADD_') === 0) {
                $added += $amount;
            } elseif (in_array($code, ['MINUS_FROM_ORDER', 'EXIT_BONUS'], true)) {
                $spent += $amount;
            }
        }
        usort($ops, static fn($a, $b) => $b['operations'] <=> $a['operations']);
        $result['operations'] = $ops;
        $result['totals'] = [
            'added_by_rules' => round($added, 2),
            'spent_on_orders_and_payouts' => round($spent, 2),
            'note' => 'Начислено по правилам — операции ADD_…; ручные правки баланса (USER_BALLANCE_CHANGE) и сгорание (DEACIVATE_FROM_DATE) показаны отдельно в operations.',
        ];
        $result['burn_soon'] = self::burnSoon((int) $iblock['ID'], (string) $iblock['VERSION'], $props);
        $result['note'] = 'Только итоги: отдельные покупатели, их остатки и подписи операций не показываются.';
        return $result;
    }

    /** Где модуль держит остаток: своё поле пользователя или внутренний счёт магазина. */
    private static function bill(): string
    {
        return Option::get(self::MODULE, 'BONUS_BILL', '1') === '1' ? 'field' : 'account';
    }

    private static function balances(): array
    {
        $connection = Application::getConnection();
        $buckets = "SUM(B > 0 AND B <= 100) AS B100, SUM(B > 100 AND B <= 500) AS B500, SUM(B > 500 AND B <= 1000) AS B1000, SUM(B > 1000 AND B <= 5000) AS B5000, SUM(B > 5000) AS BMORE";
        try {
            if (self::bill() === 'field') {
                $sql = "SELECT COUNT(*) AS HOLDERS, SUM(B) AS TOTAL, {$buckets} FROM (SELECT UF_LOGICTIM_BONUS AS B FROM b_uts_user WHERE UF_LOGICTIM_BONUS > 0) x";
            } else {
                $currency = $connection->getSqlHelper()->forSql(Option::get(self::MODULE, 'BONUS_CURRENCY', 'RUB'));
                $sql = "SELECT COUNT(*) AS HOLDERS, SUM(B) AS TOTAL, {$buckets} FROM (SELECT CURRENT_BUDGET AS B FROM b_sale_user_account WHERE CURRENCY = '{$currency}' AND CURRENT_BUDGET > 0) x";
            }
            $row = $connection->query($sql)->fetch();
        } catch (\Throwable $e) {
            return ['error' => 'Остатки прочитать не удалось.'];
        }
        $holders = (int) $row['HOLDERS'];
        return [
            'customers_with_bonuses' => $holders,
            'bonuses_total' => round((float) $row['TOTAL'], 2),
            'average' => $holders ? round((float) $row['TOTAL'] / $holders, 2) : 0,
            'customers_by_balance' => [
                'до 100' => (int) $row['B100'],
                '101–500' => (int) $row['B500'],
                '501–1000' => (int) $row['B1000'],
                '1001–5000' => (int) $row['B5000'],
                'больше 5000' => (int) $row['BMORE'],
            ],
        ];
    }

    /** Сколько активных бонусов сгорит в ближайшие 30 дней. */
    private static function burnSoon(int $iblockId, string $version, array $props): array
    {
        if (!isset($props['LIVE_DATE'], $props['LIVE_STATUS'], $props['BALLANCE'])) {
            return [];
        }
        $join = self::joins($iblockId, $version, $props, ['LIVE_DATE', 'LIVE_STATUS', 'BALLANCE']);
        $activeId = 0;
        foreach (self::enums((int) $props['LIVE_STATUS']['ID']) as $id => $item) {
            if ($item['XML_ID'] === 'ACTIVE') {
                $activeId = $id;
            }
        }
        if (!$activeId) {
            return [];
        }
        $now = date('Y-m-d H:i:s');
        $soon = date('Y-m-d H:i:s', time() + 30 * 86400);
        $e = $join['expr'];
        $row = Application::getConnection()->query(
            "SELECT COUNT(*) AS N, SUM({$e['BALLANCE']}) AS S FROM b_iblock_element e " . $join['sql']
            . ' WHERE e.IBLOCK_ID = ' . $iblockId . " AND {$e['LIVE_STATUS']} = {$activeId} AND {$e['BALLANCE']} > 0"
            . " AND {$e['LIVE_DATE']} >= '{$now}' AND {$e['LIVE_DATE']} < '{$soon}'"
        )->fetch();
        return [
            'within_days' => 30,
            'accruals' => (int) $row['N'],
            'bonuses' => round((float) $row['S'], 2),
            'note' => 'Начисления, у которых срок жизни кончается в ближайшие 30 дней, и сколько в них осталось.',
        ];
    }

    private static function operationsIblock(): ?array
    {
        $row = \Bitrix\Iblock\IblockTable::getList(['select' => ['ID', 'VERSION'], 'filter' => ['=CODE' => self::OPERATIONS_IBLOCK]])->fetch();
        return $row ?: null;
    }

    /** @return array<string, array{ID:int, PROPERTY_TYPE:string}> */
    private static function props(int $iblockId): array
    {
        $result = [];
        foreach (\Bitrix\Iblock\PropertyTable::getList(['select' => ['ID', 'CODE', 'PROPERTY_TYPE'], 'filter' => ['=IBLOCK_ID' => $iblockId]])->fetchAll() as $row) {
            $result[(string) $row['CODE']] = ['ID' => (int) $row['ID'], 'PROPERTY_TYPE' => (string) $row['PROPERTY_TYPE']];
        }
        return $result;
    }

    /** @return array<int, array{XML_ID:string, VALUE:string}> */
    private static function enums(int $propertyId): array
    {
        $result = [];
        if ($propertyId > 0) {
            foreach (\Bitrix\Iblock\PropertyEnumerationTable::getList(['select' => ['ID', 'XML_ID', 'VALUE'], 'filter' => ['=PROPERTY_ID' => $propertyId]])->fetchAll() as $row) {
                $result[(int) $row['ID']] = ['XML_ID' => (string) $row['XML_ID'], 'VALUE' => (string) $row['VALUE']];
            }
        }
        return $result;
    }

    /**
     * Присоединение свойств инфоблока к b_iblock_element e: свойства в общей таблице или в отдельной.
     *
     * @return array{sql:string, expr:array<string, string>}
     */
    private static function joins(int $iblockId, string $version, array $props, array $codes): array
    {
        $sql = '';
        $expr = [];
        if ($version === '2') {
            $sql = ' LEFT JOIN b_iblock_element_prop_s' . $iblockId . ' ps ON ps.IBLOCK_ELEMENT_ID = e.ID';
            foreach ($codes as $code) {
                $expr[$code] = isset($props[$code]) ? 'ps.PROPERTY_' . $props[$code]['ID'] : 'NULL';
            }
            return ['sql' => $sql, 'expr' => $expr];
        }
        foreach ($codes as $i => $code) {
            if (!isset($props[$code])) {
                $expr[$code] = 'NULL';
                continue;
            }
            $alias = 'p' . $i;
            $sql .= ' LEFT JOIN b_iblock_element_property ' . $alias . ' ON ' . $alias . '.IBLOCK_ELEMENT_ID = e.ID AND ' . $alias . '.IBLOCK_PROPERTY_ID = ' . $props[$code]['ID'];
            $type = $props[$code]['PROPERTY_TYPE'];
            $expr[$code] = $alias . '.' . ($type === 'L' ? 'VALUE_ENUM' : ($type === 'N' ? 'VALUE_NUM' : 'VALUE'));
        }
        return ['sql' => $sql, 'expr' => $expr];
    }

    private static function tree($raw): array
    {
        $raw = (string) $raw;
        if ($raw === '' || $raw === 'N;') {
            return [];
        }
        $data = @unserialize($raw, ['allowed_classes' => false]);
        if (!is_array($data)) {
            $data = json_decode($raw, true);
        }
        return is_array($data) ? $data : [];
    }

    private static function date(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $ts = strtotime($value);
        return $ts ? date('Y-m-d H:i:s', $ts) : '';
    }

    private static function period($count, $unit): string
    {
        $count = (int) $count;
        $unit = (string) $unit;
        return $count > 0 ? $count . ' ' . (self::PERIODS[$unit] ?? $unit) : '';
    }

    /** Ограничения оплаты бонусами словами. */
    private static function paymentLimits(array $o): array
    {
        $amount = static fn($value, $type): string => (float) $value . ((string) $type === 'percent' ? '% суммы' : ' бонусов');
        $limits = [];
        if ((float) ($o['MAX_PAYMENT_BONUS'] ?? 0) > 0) {
            $limits[] = 'Бонусами можно оплатить не больше ' . $amount($o['MAX_PAYMENT_BONUS'], $o['MAX_PAYMENT_TYPE'] ?? '') . (($o['MAX_PAYMENT_INCLUDE_SHIPPING'] ?? 'N') === 'Y' ? ' с учётом доставки' : ' без учёта доставки');
        }
        if ((float) ($o['MIN_PAYMENT_BONUS'] ?? 0) > 0) {
            $limits[] = 'Списать можно не меньше ' . $amount($o['MIN_PAYMENT_BONUS'], $o['MIN_PAYMENT_TYPE'] ?? '');
        }
        if ((float) ($o['MIN_PRODUCT_PRICE'] ?? 0) > 0) {
            $limits[] = 'Только для товаров дороже ' . (float) $o['MIN_PRODUCT_PRICE'];
        }
        return $limits ?: ['Ограничений на сумму оплаты бонусами нет'];
    }

    /** Дерево условий Logictim словами. @return string[] */
    private static function describe(array $node, int $depth, string $type): array
    {
        if (!$node) {
            return [];
        }
        $pad = str_repeat('  ', $depth);
        $id = (string) ($node['controlId'] ?? '');
        $v = (array) ($node['values'] ?? []);
        $children = (array) ($node['children'] ?? []);
        $lines = [];
        $join = (($v['All'] ?? 'AND') === 'AND' ? 'выполняются все условия' : 'выполняется хотя бы одно условие');
        $head = null;
        switch ($id) {
            case 'CondGroup':
                if (!$children) {
                    return [$pad . 'Без условий.'];
                }
                foreach ($children as $child) {
                    array_push($lines, ...self::describe((array) $child, $depth, $type));
                }
                return $lines;
            case 'conditionGroup':
            case 'conditionGroup2':
            case 'conditionGroup3':
                $bonus = (float) ($v['bonus'] ?? 0);
                $percent = ($v['bonus_type'] ?? '') === 'percent';
                if ($type === 'pay_bonus') {
                    $head = 'Бонусами можно оплатить до ' . $bonus . ($percent ? '% цены товара' : ' бонусов');
                } else {
                    $head = 'Начислить ' . $bonus . ($id === 'conditionGroup3' ? ($percent ? '% от суммы заказа' : ' бонусов за заказ') : ($percent ? '% от цены товара' : ' бонусов за каждый товар'));
                }
                $head .= $children ? ', если ' . $join . ':' : ($id === 'conditionGroup3' || $type === 'order_referal' ? '' : ' — на все товары');
                break;
            case 'iblock':
                $head = 'Инфоблок' . self::in($v) . Promo::namesFor('iblock', (array) ($v['value'] ?? []));
                break;
            case 'product':
                $head = 'Товар' . self::in($v) . Promo::namesFor('element', (array) ($v['value'] ?? []));
                break;
            case 'product_categoty':
            case 'product_category':
            case 'section':
                $head = 'Раздел каталога' . self::in($v) . Promo::namesFor('section', (array) ($v['value'] ?? []));
                break;
            case 'discount':
                $head = (($v['value'] ?? '') === 'N') ? 'Товар без скидки' : 'Товар со скидкой';
                break;
            case 'delivery':
                $head = 'Служба доставки' . self::in($v) . Promo::namesFor('delivery', (array) ($v['value'] ?? []));
                break;
            case 'paysystem':
            case 'payment':
                $head = 'Способ оплаты' . self::in($v) . Promo::namesFor('pay', (array) ($v['value'] ?? []));
                break;
            case 'sites':
                $head = 'Сайт' . self::in($v) . implode(', ', array_map('strval', (array) ($v['value'] ?? [])));
                break;
            case 'userGroups':
                $head = 'Группа покупателя' . self::in($v) . Promo::namesFor('group', (array) ($v['value'] ?? []));
                break;
            case 'PartnerLevel':
                $head = 'Уровень реферала' . self::in($v) . implode(', ', array_map('strval', (array) ($v['value'] ?? [])));
                break;
            default:
                $head = $id . ': ' . json_encode($v, JSON_UNESCAPED_UNICODE) . ' (вид условия шлюзу не знаком, показан как есть)';
        }
        $lines[] = $pad . $head;
        foreach ($children as $child) {
            array_push($lines, ...self::describe((array) $child, $depth + 1, $type));
        }
        return $lines;
    }

    private static function in(array $v): string
    {
        return (($v['logic'] ?? 'Equal') === 'Not') ? ' — кроме ' : ': ';
    }
}
