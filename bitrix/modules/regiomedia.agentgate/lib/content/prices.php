<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Main\Loader;
use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\ToolError;

/**
 * Запись цен товаров и предложений — с предпросмотром «было → стало», потолком
 * изменения и запретом цены ниже закупочной.
 *
 * Менять можно только типы цен, разрешённые ключу. Цены с диапазонами по количеству
 * шлюз не трогает. Перед каждой правкой — копия, откат по ней возвращает цену.
 */
final class Prices
{
    public const MAX_ROWS = 500;

    public static function available(): bool
    {
        return Loader::includeModule('catalog') && Loader::includeModule('iblock');
    }

    /** Ключу можно менять этот тип цены у этого товара. */
    public static function requireRight(Key $key, int $typeId, int $productId): void
    {
        if (!in_array($typeId, $key->priceTypes(), true)) {
            throw new ToolError('Тип цены № ' . $typeId . ' этому ключу менять не разрешено. Разрешённые — в site_info.', true);
        }
        if ($productId > 0) {
            $parent = Catalog::parents([$productId])[$productId] ?? $productId;
            $iblockId = (int) \CIBlockElement::GetIBlockByID($parent);
            if (!$key->can($iblockId, Key::READ)) {
                throw new ToolError('Товар № ' . $productId . ' не в каталоге, доступном этому ключу.', true);
            }
        }
    }

    /**
     * Что изменится. Ничего не меняет.
     *
     * @param array $input items — [{product_id, price}] либо rule — {product_ids|section_id+iblock_id, change_percent|from_type_id+multiplier, round}
     * @return array{rows:array, errors:string[], warnings:string[], version:string, write:array}
     */
    public static function plan(Key $key, int $typeId, array $input): array
    {
        self::requireRight($key, $typeId, 0);
        $plan = ['rows' => [], 'errors' => [], 'warnings' => [], 'version' => '', 'write' => []];
        $targets = self::targets($key, $typeId, $input, $plan);
        if (!$targets) {
            if (!$plan['errors']) {
                $plan['errors'][] = 'Не найдено ни одного товара для правки.';
            }
            return $plan;
        }
        if (count($targets) > self::MAX_ROWS) {
            $plan['errors'][] = 'За раз можно менять не больше ' . self::MAX_ROWS . ' цен, а под отбор попало ' . count($targets) . '. Сузьте отбор.';
            return $plan;
        }
        $ids = array_keys($targets);
        $current = self::current($ids, $typeId);
        $cost = self::costs($ids);
        $rule = is_array($input['rule'] ?? null) ? $input['rule'] : null;
        $source = $rule && !empty($rule['from_type_id']) ? self::current($ids, (int) $rule['from_type_id']) : [];
        $names = [];
        $xml = 0;
        foreach (\Bitrix\Iblock\ElementTable::getList(['select' => ['ID', 'NAME', 'XML_ID'], 'filter' => ['@ID' => $ids]])->fetchAll() as $row) {
            $names[(int) $row['ID']] = (string) $row['NAME'];
            $xml += preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-/i', (string) $row['XML_ID']) ? 1 : 0;
        }
        $max = $key->priceMaxChange();
        $versions = [];
        foreach ($targets as $id => $explicit) {
            $row = ['product_id' => $id, 'name' => $names[$id] ?? '', 'old' => null, 'new' => null, 'currency' => '', 'change_percent' => null, 'errors' => []];
            $now = $current[$id] ?? null;
            if ($now !== null && $now['ranges']) {
                $row['errors'][] = 'у товара цены с диапазонами по количеству: такие шлюз не меняет';
            }
            $row['old'] = $now['price'] ?? null;
            $row['currency'] = $now['currency'] ?? self::baseCurrency();
            $versions[] = $id . ':' . ($now['price'] ?? '-') . ':' . ($now['currency'] ?? '');
            if ($explicit !== null) {
                $new = $explicit;
            } elseif ($rule && isset($rule['change_percent'])) {
                $new = $row['old'] === null ? null : $row['old'] * (1 + (float) $rule['change_percent'] / 100);
            } elseif ($rule && !empty($rule['from_type_id'])) {
                $from = $source[$id]['price'] ?? null;
                $new = $from === null ? null : $from * (float) ($rule['multiplier'] ?? 1);
                if ($from !== null && $now === null) {
                    $row['currency'] = $source[$id]['currency'];
                }
            } else {
                $new = null;
            }
            if ($new === null) {
                $row['errors'][] = 'нет исходной цены, от которой считать';
            } else {
                $new = self::round((float) $new, (string) ($rule['round'] ?? 'none'));
                $row['new'] = $new;
                if ($new <= 0) {
                    $row['errors'][] = 'цена получилась нулевой или отрицательной';
                }
                if ($row['old'] !== null && $row['old'] > 0) {
                    $row['change_percent'] = round(($new - $row['old']) / $row['old'] * 100, 1);
                    if (abs($row['change_percent']) > $max) {
                        $row['errors'][] = 'изменение ' . $row['change_percent'] . '% больше потолка ключа ±' . $max . '%: такие правки делает человек';
                    }
                }
                if (isset($cost[$id]) && $new < $cost[$id]) {
                    $row['errors'][] = 'новая цена ниже закупочной' . ($key->margin() ? ' (' . $cost[$id] . ')' : '');
                }
            }
            if ($row['errors']) {
                $plan['errors'][] = 'товар № ' . $id . ': ' . implode('; ', $row['errors']);
            } elseif ($row['new'] !== null && $row['new'] !== $row['old']) {
                $plan['write'][$id] = ['price' => $row['new'], 'currency' => $row['currency']];
            }
            $plan['rows'][] = $row;
        }
        if ($xml > 0) {
            $plan['warnings'][] = 'У ' . $xml . ' товаров внешний код из 1С: если цены приходят обменом с 1С, следующий обмен вернёт прежние. Такие цены надёжнее менять в 1С.';
        }
        $plan['version'] = hash('sha256', implode('|', $versions));
        return $plan;
    }

    /**
     * Товары под правку: номер => явная новая цена (или null — считать по правилу).
     * У товара с предложениями цена живёт в предложениях: правило применяется к ним.
     */
    private static function targets(Key $key, int $typeId, array $input, array &$plan): array
    {
        $targets = [];
        if (is_array($input['items'] ?? null) && $input['items']) {
            foreach ($input['items'] as $item) {
                $id = (int) ($item['product_id'] ?? 0);
                $price = $item['price'] ?? null;
                if ($id <= 0 || !is_numeric($price)) {
                    $plan['errors'][] = 'В items у каждой записи нужны product_id и price (число).';
                    return [];
                }
                $targets[$id] = (float) $price;
            }
        } elseif (is_array($input['rule'] ?? null)) {
            $rule = $input['rule'];
            if (!isset($rule['change_percent']) && empty($rule['from_type_id'])) {
                $plan['errors'][] = 'В rule нужно change_percent (на сколько процентов изменить) или from_type_id и multiplier (от другого типа цены).';
                return [];
            }
            if (!empty($rule['from_type_id']) && !isset(Catalog::priceTypes()[(int) $rule['from_type_id']])) {
                $plan['errors'][] = 'Типа цены № ' . (int) $rule['from_type_id'] . ' нет.';
                return [];
            }
            // считать от типа цены можно, только если его цены ключу и так видны: иначе по результату их можно узнать
            if (!empty($rule['from_type_id']) && !ShopConfig::visible((int) $rule['from_type_id'], $key->margin()) && !in_array((int) $rule['from_type_id'], $key->priceTypes(), true)) {
                $plan['errors'][] = 'Тип цены № ' . (int) $rule['from_type_id'] . ' скрыт от этого ключа (закупочная — только с правом на маржу). Считать от него нельзя.';
                return [];
            }
            $ids = array_values(array_filter(array_map('intval', (array) ($rule['product_ids'] ?? []))));
            if (!$ids && !empty($rule['section_id'])) {
                $iblockId = (int) ($rule['iblock_id'] ?? 0);
                if (!$key->can($iblockId, Key::READ)) {
                    $plan['errors'][] = 'Для отбора по разделу нужен iblock_id каталога, доступного ключу.';
                    return [];
                }
                $rows = \CIBlockElement::GetList(['ID' => 'ASC'], ['IBLOCK_ID' => $iblockId, 'SECTION_ID' => (int) $rule['section_id'], 'INCLUDE_SUBSECTIONS' => 'Y', 'CHECK_PERMISSIONS' => 'N'], false, ['nTopCount' => self::MAX_ROWS + 1], ['ID']);
                while ($row = $rows->Fetch()) {
                    $ids[] = (int) $row['ID'];
                }
            }
            if (!$ids) {
                $plan['errors'][] = 'В rule нужно product_ids или section_id с iblock_id.';
                return [];
            }
            foreach ($ids as $id) {
                $offers = \CCatalogSku::getOffersList([$id], 0, ['ACTIVE' => 'Y'], ['ID']);
                if (!empty($offers[$id])) {
                    foreach (array_keys($offers[$id]) as $offerId) {
                        $targets[(int) $offerId] = null;
                    }
                } else {
                    $targets[$id] = null;
                }
            }
        } else {
            $plan['errors'][] = 'Передайте items — [{"product_id": 12, "price": 990}] — или rule.';
            return [];
        }
        // доступность каталога и вид позиции — одним запросом на всех
        $ids = array_keys($targets);
        $parents = Catalog::parents($ids);
        $iblocks = [];
        foreach (\Bitrix\Iblock\ElementTable::getList(['select' => ['ID', 'IBLOCK_ID'], 'filter' => ['@ID' => array_values(array_unique($parents))]])->fetchAll() as $row) {
            $iblocks[(int) $row['ID']] = (int) $row['IBLOCK_ID'];
        }
        $types = [];
        foreach (\Bitrix\Catalog\ProductTable::getList(['select' => ['ID', 'TYPE'], 'filter' => ['@ID' => $ids]])->fetchAll() as $row) {
            $types[(int) $row['ID']] = (int) $row['TYPE'];
        }
        foreach ($ids as $id) {
            if (!$key->can($iblocks[$parents[$id] ?? $id] ?? 0, Key::READ)) {
                $plan['errors'][] = 'Товар № ' . $id . ' не в каталоге, доступном этому ключу.';
                return [];
            }
            $type = $types[$id] ?? 0;
            if ($type === \Bitrix\Catalog\ProductTable::TYPE_SKU) {
                $plan['errors'][] = 'У товара № ' . $id . ' есть предложения: цена задаётся им. Передайте номера предложений (они в catalog_product) или используйте rule.';
                return [];
            }
            if ($type === 0) {
                $plan['errors'][] = 'Позиция № ' . $id . ' — не товар каталога.';
                return [];
            }
        }
        return $targets;
    }

    /** Текущие цены типа: номер => [price, currency, ranges]. */
    private static function current(array $ids, int $typeId): array
    {
        $result = [];
        foreach (\Bitrix\Catalog\PriceTable::getList(['select' => ['ID', 'PRODUCT_ID', 'PRICE', 'CURRENCY', 'QUANTITY_FROM', 'QUANTITY_TO'], 'filter' => ['@PRODUCT_ID' => $ids, '=CATALOG_GROUP_ID' => $typeId]])->fetchAll() as $row) {
            $id = (int) $row['PRODUCT_ID'];
            $ranged = $row['QUANTITY_FROM'] !== null || $row['QUANTITY_TO'] !== null;
            if (isset($result[$id])) {
                $result[$id]['ranges'] = true;
                continue;
            }
            $result[$id] = ['price' => (float) $row['PRICE'], 'currency' => (string) $row['CURRENCY'], 'ranges' => $ranged];
        }
        return $result;
    }

    /** Закупочные цены: закупочная цена товара и типы цен с ролью «закупочная». */
    private static function costs(array $ids): array
    {
        $cost = [];
        foreach (\Bitrix\Catalog\ProductTable::getList(['select' => ['ID', 'PURCHASING_PRICE'], 'filter' => ['@ID' => $ids]])->fetchAll() as $row) {
            if ((float) $row['PURCHASING_PRICE'] > 0) {
                $cost[(int) $row['ID']] = (float) $row['PURCHASING_PRICE'];
            }
        }
        foreach (ShopConfig::priceRoles() as $typeId => $role) {
            if ($role['role'] !== ShopConfig::ROLE_COST) {
                continue;
            }
            foreach (self::current($ids, (int) $typeId) as $id => $price) {
                $cost[$id] = max($cost[$id] ?? 0, $price['price']);
            }
        }
        return $cost;
    }

    private static function baseCurrency(): string
    {
        return Loader::includeModule('currency') ? (string) \Bitrix\Currency\CurrencyManager::getBaseCurrency() : 'RUB';
    }

    /** Округление: none — до копеек, 1/10/100 — до рублей, десятков, сотен, 99 — вверх до …99. */
    public static function round(float $price, string $how): float
    {
        switch ($how) {
            case '1':
                return round($price);
            case '10':
                return round($price / 10) * 10;
            case '100':
                return round($price / 100) * 100;
            case '99':
                return max(99.0, ceil(($price + 1) / 100) * 100 - 1);
            default:
                return round($price, 2);
        }
    }

    /** Состояние цены для копии: все записи этого типа цены у товара. */
    public static function snapshot(int $productId, int $typeId): array
    {
        $rows = \Bitrix\Catalog\PriceTable::getList(['select' => ['ID', 'PRICE', 'CURRENCY', 'QUANTITY_FROM', 'QUANTITY_TO'], 'filter' => ['=PRODUCT_ID' => $productId, '=CATALOG_GROUP_ID' => $typeId]])->fetchAll();
        return ['PRODUCT' => $productId, 'TYPE' => $typeId, 'PRICES' => array_map(static fn($r) => ['ID' => (int) $r['ID'], 'PRICE' => (float) $r['PRICE'], 'CURRENCY' => (string) $r['CURRENCY']], $rows)];
    }

    /** Записывает цену товара; цены нет — создаёт. */
    public static function set(int $productId, int $typeId, float $price, string $currency): void
    {
        $row = \Bitrix\Catalog\PriceTable::getList(['select' => ['ID'], 'filter' => ['=PRODUCT_ID' => $productId, '=CATALOG_GROUP_ID' => $typeId], 'limit' => 1])->fetch();
        $result = $row
            ? \Bitrix\Catalog\Model\Price::update((int) $row['ID'], ['PRICE' => $price, 'CURRENCY' => $currency])
            : \Bitrix\Catalog\Model\Price::add(['PRODUCT_ID' => $productId, 'CATALOG_GROUP_ID' => $typeId, 'PRICE' => $price, 'CURRENCY' => $currency]);
        if (!$result->isSuccess()) {
            throw new ToolError('Сайт не принял цену товара № ' . $productId . ': ' . implode('; ', $result->getErrorMessages()));
        }
    }

    /** Возвращает цены из копии; если цены тогда не было — убирает созданную. */
    public static function restore(array $snapshot): void
    {
        $productId = (int) ($snapshot['PRODUCT'] ?? 0);
        $typeId = (int) ($snapshot['TYPE'] ?? 0);
        $kept = [];
        foreach ((array) ($snapshot['PRICES'] ?? []) as $price) {
            $exists = \Bitrix\Catalog\PriceTable::getList(['select' => ['ID'], 'filter' => ['=ID' => (int) $price['ID']], 'limit' => 1])->fetch();
            if ($exists) {
                \Bitrix\Catalog\Model\Price::update((int) $price['ID'], ['PRICE' => (float) $price['PRICE'], 'CURRENCY' => (string) $price['CURRENCY']]);
                $kept[] = (int) $price['ID'];
            } else {
                self::set($productId, $typeId, (float) $price['PRICE'], (string) $price['CURRENCY']);
                $kept[] = (int) (\Bitrix\Catalog\PriceTable::getList(['select' => ['ID'], 'filter' => ['=PRODUCT_ID' => $productId, '=CATALOG_GROUP_ID' => $typeId], 'order' => ['ID' => 'DESC'], 'limit' => 1])->fetch()['ID'] ?? 0);
            }
        }
        foreach (\Bitrix\Catalog\PriceTable::getList(['select' => ['ID'], 'filter' => ['=PRODUCT_ID' => $productId, '=CATALOG_GROUP_ID' => $typeId]])->fetchAll() as $row) {
            if (!in_array((int) $row['ID'], $kept, true)) {
                \Bitrix\Catalog\Model\Price::delete((int) $row['ID']);
            }
        }
    }
}
