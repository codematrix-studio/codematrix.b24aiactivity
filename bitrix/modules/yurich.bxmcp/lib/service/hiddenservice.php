<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlockProperty;

/**
 * Properties and catalog fields the owner hid from the assistant in the module settings.
 *
 * A hidden property is stored by its id (a renamed code stays hidden) per infoblock; the purchase
 * price of the trade catalog is one switch. Every answer leaves them out, every write that names
 * them is refused, a filter on them is refused (it would tell the value by yes/no), and answers
 * that left something out say how many with `hidden_by_owner` (the service words the note).
 * Nothing is hidden by default.
 */
class HiddenService
{
    private const MODULE_ID = 'yurich.bxmcp';
    public const OPTION_PROPERTIES = 'hidden_properties';
    public const OPTION_PURCHASE = 'hide_purchase_price';

    /** @var array<int, array<int, array{code: string, name: string}>>|null request cache: iblock => [propId => code, name] */
    private static ?array $resolved = null;

    /** Drop the request cache (the settings page and the tests change the option in the same request). */
    public static function reset(): void
    {
        self::$resolved = null;
    }

    /**
     * The stored choice: [iblockId => [propertyId, ...]].
     *
     * @return array<int, int[]>
     */
    public static function map(): array
    {
        $raw = (string)Option::get(self::MODULE_ID, self::OPTION_PROPERTIES, '');
        $data = $raw !== '' ? json_decode($raw, true) : [];
        $map = [];
        if (is_array($data)) {
            foreach ($data as $iblockId => $ids) {
                $iblockId = (int)$iblockId;
                $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids), static fn($id) => $id > 0)));
                if ($iblockId > 0 && $ids) {
                    $map[$iblockId] = $ids;
                }
            }
        }

        return $map;
    }

    /** @param array<int, int[]> $map */
    public static function saveMap(array $map): void
    {
        $clean = [];
        foreach ($map as $iblockId => $ids) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids), static fn($id) => $id > 0)));
            if ((int)$iblockId > 0 && $ids) {
                sort($ids);
                $clean[(string)(int)$iblockId] = $ids;
            }
        }
        Option::set(self::MODULE_ID, self::OPTION_PROPERTIES, $clean ? (string)json_encode($clean) : '');
        self::reset();
    }

    public static function purchaseHidden(): bool
    {
        return Option::get(self::MODULE_ID, self::OPTION_PURCHASE, 'N') === 'Y';
    }

    /**
     * Hidden properties of an infoblock as [propertyId => ['code' => CODE or '', 'name' => NAME]].
     *
     * @return array<int, array{code: string, name: string}>
     */
    public static function properties(int $iblockId): array
    {
        if (self::$resolved === null) {
            self::$resolved = [];
        }
        if (isset(self::$resolved[$iblockId])) {
            return self::$resolved[$iblockId];
        }
        $ids = self::map()[$iblockId] ?? [];
        $result = [];
        if ($ids && Loader::includeModule('iblock')) {
            $res = CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId]);
            while ($row = $res->Fetch()) {
                if (in_array((int)$row['ID'], $ids, true)) {
                    $result[(int)$row['ID']] = ['code' => (string)$row['CODE'], 'name' => (string)$row['NAME']];
                }
            }
        }
        self::$resolved[$iblockId] = $result;

        return $result;
    }

    public static function hasHidden(int $iblockId): bool
    {
        return self::properties($iblockId) !== [];
    }

    /**
     * Whether a property named by code, by id or as PROP_<id> (how answers name a property without a code) is hidden.
     *
     * @param string|int $key
     */
    public static function isHidden(int $iblockId, $key): bool
    {
        return self::hiddenId($iblockId, $key) !== null;
    }

    /** @param string|int $key */
    private static function hiddenId(int $iblockId, $key): ?int
    {
        $hidden = self::properties($iblockId);
        if (!$hidden) {
            return null;
        }
        $key = trim((string)$key);
        if ($key === '') {
            return null;
        }
        if (ctype_digit($key) && isset($hidden[(int)$key])) {
            return (int)$key;
        }
        if (preg_match('/^PROP_([0-9]+)$/i', $key, $m) && isset($hidden[(int)$m[1]])) {
            return (int)$m[1];
        }
        foreach ($hidden as $id => $prop) {
            if ($prop['code'] !== '' && strcasecmp($prop['code'], $key) === 0) {
                return $id;
            }
        }

        return null;
    }

    /**
     * Refuse when any of the keys names a hidden property.
     *
     * @param array<int, string|int> $keys codes, ids or PROP_<id>
     * @throws SystemException
     */
    public static function assertVisible(int $iblockId, array $keys): void
    {
        foreach ($keys as $key) {
            $id = self::hiddenId($iblockId, $key);
            if ($id !== null) {
                $label = self::properties($iblockId)[$id]['code'] ?: (string)$key;
                BulkGuard::refuse(
                    'hidden_property',
                    "Property '{$label}' is hidden by the owner in the module settings: the assistant neither reads nor changes it.",
                    ['property' => $label]
                );
            }
        }
    }

    /** Refuse anything that would read or use the purchase price when the owner hid it. */
    public static function assertPurchaseVisible(): void
    {
        if (self::purchaseHidden()) {
            BulkGuard::refuse(
                'hidden_purchase_price',
                'The purchase price is hidden by the owner in the module settings: the assistant neither reads nor uses it.'
            );
        }
    }

    /**
     * Leave the hidden properties out of a list keyed by code (or PROP_<id>, or id).
     *
     * @param array<string|int, mixed> $properties
     * @return array{0: array<string|int, mixed>, 1: int} the rest and how many were left out
     */
    public static function strip(int $iblockId, array $properties): array
    {
        if (!self::hasHidden($iblockId)) {
            return [$properties, 0];
        }
        $left = 0;
        foreach (array_keys($properties) as $key) {
            if (self::isHidden($iblockId, $key)) {
                unset($properties[$key]);
                $left++;
            }
        }

        return [$properties, $left];
    }

    /**
     * Refuse a list filter that names a hidden property: PROPERTY_<CODE>, PROPERTY_<ID>, PROPERTY_<CODE>_VALUE,
     * with operator prefixes and inside nested groups. Filtering by the purchase price is refused when it is hidden.
     *
     * @param array<string|int, mixed> $filter
     */
    public static function assertFilterVisible(int $iblockId, array $filter, int $depth = 0): void
    {
        if ($depth > 5) {
            return; // the filter sanitizer refuses deeper nesting itself
        }
        foreach ($filter as $key => $value) {
            if (is_int($key)) {
                if (is_array($value)) {
                    self::assertFilterVisible($iblockId, $value, $depth + 1);
                }
                continue;
            }
            $field = strtoupper(ltrim((string)$key, '!=<>%?@~*'));
            if (strpos($field, 'PURCHASING') !== false) {
                self::assertPurchaseVisible();
            }
            // the price type the owner marked as the purchase one, in every key form the catalogue filter
            // builder reads: CATALOG_PRICE_<id>, CATALOG_PRICE_SCALE_<id>, CATALOG_CURRENCY_SCALE_<id>,
            // PRICE_<id>, SCALED_PRICE_<id>, CURRENCY_<id>, CURRENCY_FOR_SCALE_<id>...
            if (preg_match('/^(?:CATALOG_)?(?:PRICE|CURRENCY|SCALED_PRICE)(?:_[A-Z_]+)?_([0-9]+)$/', $field, $m)
                && self::purchaseHidden() && (int)$m[1] === PriceGuard::purchaseTypeId()) {
                self::assertPurchaseVisible();
            }
            if (strncmp($field, 'PROPERTY_', 9) !== 0) {
                continue;
            }
            $name = substr($field, 9);
            $name = preg_replace('/\..*$/', '', $name);
            $candidates = [$name];
            if (substr($name, -6) === '_VALUE') {
                $candidates[] = substr($name, 0, -6);
            }
            foreach ($candidates as $candidate) {
                if (self::isHidden($iblockId, $candidate)) {
                    self::assertVisible($iblockId, [$candidate]);
                }
            }
        }
    }

    /**
     * The marker an answer carries when something was left out, for the service's note.
     *
     * @return array<string, int>
     */
    public static function marker(int $properties, bool $purchase = false): array
    {
        $marker = [];
        if ($properties > 0) {
            $marker['properties'] = $properties;
        }
        if ($purchase) {
            $marker['purchase_price'] = 1;
        }

        return $marker;
    }
}
