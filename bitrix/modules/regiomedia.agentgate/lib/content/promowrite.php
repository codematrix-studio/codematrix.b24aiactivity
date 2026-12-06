<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\ToolError;

/**
 * Правка правил корзины: включить или выключить, сроки, размер скидки в процентах.
 *
 * Размер меняется только у простых правил — одно действие «скидка N%» на товары
 * или на доставку; условия и состав правила шлюз не трогает. Скидка выше потолка
 * ключа не принимается. Запись — через API магазина, оно само пересобирает правило.
 */
final class PromoWrite
{
    public static function available(): bool
    {
        return Loader::includeModule('sale');
    }

    /** Правило с сайтов магазина: строка таблицы скидок. */
    public static function rule(int $id): array
    {
        $sites = "'" . implode("','", array_map([Application::getConnection()->getSqlHelper(), 'forSql'], ShopConfig::sites())) . "'";
        $row = Application::getConnection()->query('SELECT ID, NAME, LID, ACTIVE, ACTIVE_FROM, ACTIVE_TO, ACTIONS, USE_COUPONS, TIMESTAMP_X FROM b_sale_discount WHERE ID = ' . $id . ' AND LID IN (' . $sites . ')')->fetch();
        if (!$row) {
            throw new ToolError('Правила корзины № ' . $id . ' нет на сайтах магазина. Список — promo_rules_list.');
        }
        return $row;
    }

    /**
     * Что изменится. Ничего не меняет.
     *
     * @param array $input active (bool), active_from / active_to (ГГГГ-ММ-ДД [ЧЧ:ММ] или пустая строка — без срока), percent (число)
     * @return array{errors:string[], warnings:string[], changes:array, write:array, version:string}
     */
    public static function plan(Key $key, int $id, array $input): array
    {
        $row = self::rule($id);
        $plan = ['errors' => [], 'warnings' => [], 'changes' => [], 'write' => [], 'version' => substr(sha1(json_encode([$row['ACTIVE'], (string) $row['ACTIVE_FROM'], (string) $row['ACTIVE_TO'], (string) $row['ACTIONS']])), 0, 16)];
        if (array_key_exists('active', $input)) {
            $active = (bool) $input['active'] ? 'Y' : 'N';
            if ($active !== $row['ACTIVE']) {
                $plan['write']['ACTIVE'] = $active;
                $plan['changes'][] = ['field' => 'включено', 'before' => $row['ACTIVE'] === 'Y', 'after' => $active === 'Y'];
            }
        }
        foreach (['active_from' => 'ACTIVE_FROM', 'active_to' => 'ACTIVE_TO'] as $arg => $field) {
            if (!array_key_exists($arg, $input)) {
                continue;
            }
            $value = trim((string) $input[$arg]);
            $ts = $value === '' ? null : strtotime($value);
            if ($value !== '' && ($ts === false || !preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $value))) {
                $plan['errors'][] = "{$arg}: дата как 2026-12-31 или 2026-12-31 23:59.";
                continue;
            }
            if ($arg === 'active_to' && $ts !== null && strlen($value) === 10) {
                $ts += 86399; // конец дня
            }
            $before = $row[$field] ? date('Y-m-d H:i', strtotime((string) $row[$field])) : '';
            $after = $ts ? date('Y-m-d H:i', $ts) : '';
            if ($before !== $after) {
                $plan['write'][$field] = $ts ? ConvertTimeStamp($ts, 'FULL') : '';
                $plan['changes'][] = ['field' => $arg === 'active_from' ? 'начало' : 'окончание', 'before' => $before ?: 'без срока', 'after' => $after ?: 'без срока'];
            }
        }
        if (array_key_exists('percent', $input)) {
            $percent = $input['percent'];
            $actions = @unserialize((string) $row['ACTIONS'], ['allowed_classes' => false]);
            $node = is_array($actions) ? self::percentNode($actions) : null;
            if (!is_numeric($percent) || (float) $percent <= 0) {
                $plan['errors'][] = 'percent — положительное число.';
            } elseif ($node === null) {
                $plan['errors'][] = 'Размер скидки шлюз меняет только у простого правила: одно действие «скидка N%» на товары или доставку. Это правило сложнее — его меняет человек в админке.';
            } elseif ((float) $percent > $key->promoMaxPercent()) {
                $plan['errors'][] = 'Скидка ' . (float) $percent . '% больше потолка этого ключа (' . $key->promoMaxPercent() . '%). Такие правила задаёт человек.';
            } else {
                [$path, $old] = $node;
                if ((float) $percent !== (float) $old) {
                    $plan['write']['ACTIONS'] = self::setValue($actions, $path, (float) $percent);
                    $plan['changes'][] = ['field' => 'скидка, %', 'before' => (float) $old, 'after' => (float) $percent];
                    if ((float) $percent - (float) $old >= 10) {
                        $plan['warnings'][] = 'Скидка растёт сразу на ' . ((float) $percent - (float) $old) . ' п.п.: проверьте, что так задумано.';
                    }
                }
            }
        }
        $willBeActive = ($plan['write']['ACTIVE'] ?? $row['ACTIVE']) === 'Y';
        $toTs = array_key_exists('ACTIVE_TO', $plan['write'])
            ? ($plan['write']['ACTIVE_TO'] !== '' ? (int) MakeTimeStamp($plan['write']['ACTIVE_TO']) : 0)
            : ((string) $row['ACTIVE_TO'] !== '' ? (int) strtotime((string) $row['ACTIVE_TO']) : 0);
        if ($willBeActive && $toTs > 0 && $toTs < time()) {
            $plan['warnings'][] = 'Правило будет включено, но срок у него уже вышел: на сайте оно не заработает.';
        }
        if ($willBeActive && $row['USE_COUPONS'] === 'Y') {
            $plan['warnings'][] = 'Правило работает только по купону: без действующего купона скидки не будет.';
        }
        if (!$input) {
            $plan['errors'][] = 'Передайте, что поменять: active, active_from, active_to или percent.';
        }
        return $plan;
    }

    /**
     * Проверка выдачи купонов к правилу. Ничего не меняет.
     *
     * @param array $input count (1–50), type (once — на один заказ, multi — многоразовый), code (свой код, только для одного купона), max_use, active_to
     */
    public static function couponPlan(Key $key, int $id, array $input): array
    {
        $row = self::rule($id);
        $plan = ['errors' => [], 'warnings' => [], 'coupons' => [], 'fields' => []];
        if ($row['USE_COUPONS'] !== 'Y') {
            $plan['errors'][] = 'У правила ещё нет купонов. Первый купон переводит правило в режим «только по купону»: скидка перестанет действовать для всех остальных покупателей. Поэтому первый купон создаёт человек в админке, а агент выдаёт следующие.';
        }
        $actions = @unserialize((string) $row['ACTIONS'], ['allowed_classes' => false]);
        $node = is_array($actions) ? self::percentNode($actions) : null;
        if ($node === null) {
            $plan['errors'][] = 'Купоны шлюз выдаёт только к простому правилу «скидка N%»: размер скидки должен быть понятен и не выше потолка ключа.';
        } elseif ($node[1] > $key->promoMaxPercent()) {
            $plan['errors'][] = 'Скидка правила — ' . $node[1] . '%, это выше потолка ключа (' . $key->promoMaxPercent() . '%). Купоны к нему выдаёт человек.';
        }
        $count = max(1, min(50, (int) ($input['count'] ?? 1)));
        $type = ($input['type'] ?? 'once') === 'multi' ? 4 : 2;
        $code = trim((string) ($input['code'] ?? ''));
        if ($code !== '') {
            if ($count > 1) {
                $plan['errors'][] = 'Свой код задаётся только для одного купона.';
            } elseif (!preg_match('/^[A-Za-z0-9А-Яа-яЁё_\-]{4,32}$/u', $code)) {
                $plan['errors'][] = 'Код купона: 4–32 буквы, цифры, «-» или «_».';
            } elseif (\Bitrix\Sale\Internals\DiscountCouponTable::getList(['select' => ['ID'], 'filter' => ['=COUPON' => $code], 'limit' => 1])->fetch()) {
                $plan['errors'][] = 'Купон с кодом ' . $code . ' уже есть.';
            }
        }
        $to = trim((string) ($input['active_to'] ?? ''));
        $toTs = $to !== '' ? strtotime(strlen($to) === 10 ? $to . ' 23:59:59' : $to) : null;
        if ($to !== '' && (!$toTs || $toTs < time())) {
            $plan['errors'][] = 'active_to — дата в будущем: 2026-12-31 или 2026-12-31 23:59.';
        }
        if ($type === 4 && !$toTs && (int) ($input['max_use'] ?? 0) <= 0) {
            $plan['warnings'][] = 'Многоразовый купон без срока и без лимита использований будет действовать, пока его не выключат.';
        }
        $plan['fields'] = ['DISCOUNT_ID' => $id, 'ACTIVE' => 'Y', 'TYPE' => $type, 'MAX_USE' => $type === 4 ? max(0, (int) ($input['max_use'] ?? 0)) : 0, 'ACTIVE_TO' => $toTs ? \Bitrix\Main\Type\DateTime::createFromTimestamp($toTs) : null];
        $plan['coupons'] = ['count' => $count, 'type' => $type === 4 ? 'многоразовый' : 'на один заказ', 'code' => $code !== '' ? $code : 'будет создан автоматически', 'discount_percent' => $node[1] ?? null, 'active_to' => $toTs ? date('Y-m-d H:i', $toTs) : 'без срока'];
        return $plan;
    }

    /** Создаёт купоны. @return array{ids:int[], codes:string[]} */
    public static function couponCreate(array $plan, string $code, int $count): array
    {
        $ids = [];
        $codes = [];
        for ($i = 0; $i < $count; $i++) {
            $coupon = $code !== '' ? $code : \Bitrix\Sale\Internals\DiscountCouponTable::generateCoupon(true);
            $result = \Bitrix\Sale\Internals\DiscountCouponTable::add($plan['fields'] + ['COUPON' => $coupon]);
            if (!$result->isSuccess()) {
                throw new ToolError('Магазин не принял купон: ' . implode('; ', $result->getErrorMessages()) . ($ids ? ' Уже создано: ' . implode(', ', $codes) . '.' : ''));
            }
            $ids[] = (int) $result->getId();
            $codes[] = $coupon;
        }
        return ['ids' => $ids, 'codes' => $codes];
    }

    /** Откат выдачи купонов: созданные купоны выключаются (шлюз ничего не удаляет). */
    public static function couponRestore(array $snapshot): void
    {
        foreach ((array) ($snapshot['COUPONS'] ?? []) as $couponId) {
            \Bitrix\Sale\Internals\DiscountCouponTable::update((int) $couponId, ['ACTIVE' => 'N']);
        }
    }

    /** Единственное действие «скидка N%»: путь к нему в дереве и текущее значение. */
    private static function percentNode(array $actions): ?array
    {
        $children = (array) ($actions['CHILDREN'] ?? []);
        if (count($children) !== 1) {
            return null;
        }
        $key = array_key_first($children);
        $node = $children[$key];
        $data = (array) ($node['DATA'] ?? []);
        if (!in_array($node['CLASS_ID'] ?? '', ['ActSaleBsktGrp', 'ActSaleDelivery'], true) || ($data['Type'] ?? '') !== 'Discount' || ($data['Unit'] ?? '') !== 'Perc') {
            return null;
        }
        return [$key, (float) ($data['Value'] ?? 0)];
    }

    private static function setValue(array $actions, $key, float $value): array
    {
        $actions['CHILDREN'][$key]['DATA']['Value'] = $value;
        return $actions;
    }

    /** Состояние для копии. */
    public static function snapshot(int $id): array
    {
        $row = self::rule($id);
        return ['ID' => $id, 'ACTIVE' => $row['ACTIVE'], 'ACTIVE_FROM' => $row['ACTIVE_FROM'] ? ConvertTimeStamp(strtotime((string) $row['ACTIVE_FROM']), 'FULL') : '', 'ACTIVE_TO' => $row['ACTIVE_TO'] ? ConvertTimeStamp(strtotime((string) $row['ACTIVE_TO']), 'FULL') : '', 'ACTIONS' => (string) $row['ACTIONS']];
    }

    /** Записывает поля правила через API магазина. */
    public static function save(int $id, array $fields): void
    {
        global $APPLICATION;
        if (isset($fields['ACTIONS']) && is_string($fields['ACTIONS'])) {
            $fields['ACTIONS'] = @unserialize($fields['ACTIONS'], ['allowed_classes' => false]) ?: [];
        }
        if (!\CSaleDiscount::Update($id, $fields)) {
            $error = $APPLICATION->GetException();
            throw new ToolError('Магазин не принял правку правила № ' . $id . ($error ? ': ' . $error->GetString() : '.'));
        }
    }

    /** Возвращает правило из копии. */
    public static function restore(array $snapshot): void
    {
        $id = (int) ($snapshot['ID'] ?? 0);
        self::rule($id);
        self::save($id, ['ACTIVE' => (string) $snapshot['ACTIVE'], 'ACTIVE_FROM' => (string) $snapshot['ACTIVE_FROM'], 'ACTIVE_TO' => (string) $snapshot['ACTIVE_TO'], 'ACTIONS' => (string) $snapshot['ACTIONS']]);
    }
}
