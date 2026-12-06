<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;

/**
 * How the store is set up, for reading only: price types, currencies, VAT rates, warehouses,
 * delivery services, payment systems, payer types and order statuses.
 *
 * Only names, ids and on/off flags are returned. The settings of a payment system or a delivery
 * service (keys, passwords, tariffs of the handler) are never read: they are secrets of the shop.
 * Nothing is changed here.
 */
class ShopSettingsService
{
    private const SECTIONS = ['price_types', 'currencies', 'vat', 'stores', 'deliveries', 'pay_systems', 'person_types', 'order_statuses'];
    private const LIMIT = 200;

    private static function rows(string $class, array $select, array $order = ['ID' => 'ASC'], array $filter = []): array
    {
        return $class::getList(['select' => $select, 'filter' => $filter, 'order' => $order, 'limit' => self::LIMIT])->fetchAll();
    }

    public static function getShopSettings(array $params): array
    {
        $want = $params['sections'] ?? null;
        if ($want === null || $want === []) {
            $want = self::SECTIONS;
        } elseif (!is_array($want) || array_values($want) !== $want || array_diff($want, self::SECTIONS)) {
            throw new SystemException("'sections' is a list of: " . implode(', ', self::SECTIONS) . '.');
        }
        $catalog = Loader::includeModule('catalog');
        $sale = Loader::includeModule('sale');
        $currency = Loader::includeModule('currency');
        if (!$catalog && !$sale) {
            throw new SystemException('This site has no store: the modules catalog and sale are not installed.');
        }
        $lang = defined('LANGUAGE_ID') ? LANGUAGE_ID : 'ru';
        $out = [];
        $missing = [];

        foreach ($want as $section) {
            switch ($section) {
                case 'price_types':
                    if (!$catalog) {
                        $missing[] = $section;
                        break;
                    }
                    $names = [];
                    foreach (\Bitrix\Catalog\GroupLangTable::getList(['select' => ['CATALOG_GROUP_ID', 'NAME'], 'filter' => ['=LANG' => $lang]])->fetchAll() as $l) {
                        $names[(int)$l['CATALOG_GROUP_ID']] = (string)$l['NAME'];
                    }
                    $out[$section] = array_map(static fn($r) => [
                        'price_type_id' => (int)$r['ID'],
                        'code' => (string)$r['NAME'],
                        'name' => $names[(int)$r['ID']] ?? (string)$r['NAME'],
                        'base' => $r['BASE'] === 'Y',
                    ], self::rows(\Bitrix\Catalog\GroupTable::class, ['ID', 'NAME', 'BASE', 'SORT'], ['SORT' => 'ASC', 'ID' => 'ASC']));
                    break;

                case 'currencies':
                    if (!$currency) {
                        $missing[] = $section;
                        break;
                    }
                    $out[$section] = array_map(static fn($r) => [
                        'currency' => (string)$r['CURRENCY'],
                        'base' => $r['BASE'] === 'Y',
                        'rate_to_base' => (float)$r['CURRENT_BASE_RATE'],
                    ], self::rows(\Bitrix\Currency\CurrencyTable::class, ['CURRENCY', 'BASE', 'CURRENT_BASE_RATE', 'SORT'], ['SORT' => 'ASC', 'CURRENCY' => 'ASC']));
                    break;

                case 'vat':
                    if (!$catalog) {
                        $missing[] = $section;
                        break;
                    }
                    $out[$section] = array_map(static fn($r) => [
                        'vat_id' => (int)$r['ID'],
                        'name' => (string)$r['NAME'],
                        'rate' => $r['RATE'] === null ? null : (float)$r['RATE'],
                        'active' => $r['ACTIVE'] === 'Y',
                    ], self::rows(\Bitrix\Catalog\VatTable::class, ['ID', 'NAME', 'RATE', 'ACTIVE']));
                    break;

                case 'stores':
                    if (!$catalog) {
                        $missing[] = $section;
                        break;
                    }
                    $out[$section] = array_map(static fn($r) => [
                        'store_id' => (int)$r['ID'],
                        'name' => (string)$r['TITLE'],
                        'address' => (string)$r['ADDRESS'],
                        'active' => $r['ACTIVE'] === 'Y',
                        'default' => ($r['IS_DEFAULT'] ?? 'N') === 'Y',
                    ], self::rows(\Bitrix\Catalog\StoreTable::class, ['ID', 'TITLE', 'ADDRESS', 'ACTIVE', 'IS_DEFAULT']));
                    break;

                case 'deliveries':
                    if (!$sale) {
                        $missing[] = $section;
                        break;
                    }
                    $out[$section] = array_map(static fn($r) => [
                        'delivery_id' => (int)$r['ID'],
                        'name' => (string)$r['NAME'],
                        'active' => $r['ACTIVE'] === 'Y',
                        'parent_id' => (int)($r['PARENT_ID'] ?? 0),
                        'currency' => (string)$r['CURRENCY'],
                    ], self::rows(\Bitrix\Sale\Delivery\Services\Table::class, ['ID', 'NAME', 'ACTIVE', 'PARENT_ID', 'CURRENCY', 'SORT'], ['SORT' => 'ASC', 'ID' => 'ASC']));
                    break;

                case 'pay_systems':
                    if (!$sale) {
                        $missing[] = $section;
                        break;
                    }
                    $out[$section] = array_map(static fn($r) => [
                        'pay_system_id' => (int)$r['ID'],
                        'name' => (string)$r['NAME'],
                        'active' => $r['ACTIVE'] === 'Y',
                        'internal_account' => (string)$r['ACTION_FILE'] === 'inner',
                    ], self::rows(\Bitrix\Sale\Internals\PaySystemActionTable::class, ['ID', 'NAME', 'ACTIVE', 'ACTION_FILE', 'SORT'], ['SORT' => 'ASC', 'ID' => 'ASC']));
                    break;

                case 'person_types':
                    if (!$sale) {
                        $missing[] = $section;
                        break;
                    }
                    $out[$section] = array_map(static fn($r) => [
                        'person_type_id' => (int)$r['ID'],
                        'name' => (string)$r['NAME'],
                        'active' => $r['ACTIVE'] === 'Y',
                    ], self::rows(\Bitrix\Sale\Internals\PersonTypeTable::class, ['ID', 'NAME', 'ACTIVE']));
                    break;

                case 'order_statuses':
                    if (!$sale) {
                        $missing[] = $section;
                        break;
                    }
                    $statuses = [];
                    $res = \Bitrix\Sale\Internals\StatusTable::getList([
                        'select' => ['ID', 'TYPE', 'SORT', 'NOTIFY', 'NAME' => 'Bitrix\Sale\Internals\StatusLangTable:STATUS.NAME'],
                        'filter' => ['=Bitrix\Sale\Internals\StatusLangTable:STATUS.LID' => $lang],
                        'order' => ['SORT' => 'ASC'],
                    ]);
                    while ($r = $res->fetch()) {
                        $statuses[] = [
                            'status_id' => (string)$r['ID'],
                            'name' => (string)$r['NAME'],
                            'for' => $r['TYPE'] === 'D' ? 'shipment' : 'order',
                            'mails_the_buyer' => ($r['NOTIFY'] ?? 'N') === 'Y',
                        ];
                    }
                    $out[$section] = $statuses;
                    break;
            }
        }
        if ($missing) {
            $out['not_available'] = $missing;
        }

        return $out + ['note' => 'Reading only. The keys and tariffs of payment and delivery handlers are never shown.'];
    }
}
