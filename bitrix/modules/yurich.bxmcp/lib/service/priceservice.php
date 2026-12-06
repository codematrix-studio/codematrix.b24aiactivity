<?php
namespace Mcp\Gateway\Service;

use Bitrix\Catalog\Model\Price;
use Bitrix\Catalog\PriceTable;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlockElement;
use CIBlockSection;

class PriceService
{
    /** Maximum number of products a single bulk price call may touch. */
    public const BULK_LIMIT = 500;

    private const BULK_MODES = ['percent', 'absolute_delta', 'set', 'formula'];
    private const ROUND_DIRECTIONS = ['nearest', 'up', 'down'];

    /**
     * ID of the base price type.
     */
    public static function getBaseGroupId(): int
    {
        $basePriceGroup = \CCatalogGroup::GetBaseGroup();

        return $basePriceGroup ? (int)$basePriceGroup['ID'] : 1;
    }

    /**
     * Read base prices for several products at once.
     *
     * @param int[] $productIds
     * @return array<int, array{id: int, price: float, currency: string}> Indexed by product ID
     */
    public static function readBasePrices(array $productIds): array
    {
        return self::readPrices($productIds, null);
    }

    /**
     * Read prices of one price type (the base one when $groupId is null).
     *
     * @param int[] $productIds
     * @return array<int, array{id: int, price: float, currency: string}> Indexed by product ID
     */
    public static function readPrices(array $productIds, ?int $groupId): array
    {
        if (!$productIds || !Loader::includeModule('catalog')) {
            return [];
        }

        $rows = PriceTable::getList([
            'select' => ['ID', 'PRODUCT_ID', 'PRICE', 'CURRENCY'],
            'filter' => [
                '@PRODUCT_ID' => $productIds,
                '=CATALOG_GROUP_ID' => $groupId ?? self::getBaseGroupId(),
            ],
            'order' => ['ID' => 'ASC'],
        ]);

        $result = [];
        while ($row = $rows->fetch()) {
            $pid = (int)$row['PRODUCT_ID'];
            if (!isset($result[$pid])) {
                $result[$pid] = [
                    'id' => (int)$row['ID'],
                    'price' => (float)$row['PRICE'],
                    'currency' => (string)$row['CURRENCY'],
                ];
            }
        }

        return $result;
    }

    /**
     * Create or update the base price of a product.
     *
     * @throws SystemException When the catalog module is missing or Bitrix rejects the price
     */
    public static function setBasePrice(int $productId, float $price, string $currency): void
    {
        self::setPrice($productId, $price, $currency, null);
    }

    /**
     * Create or update a price of one price type (the base one when $groupId is null).
     *
     * @throws SystemException When the catalog module is missing or Bitrix rejects the price
     */
    public static function setPrice(int $productId, float $price, string $currency, ?int $groupId): void
    {
        $groupId = $groupId ?? self::getBaseGroupId();
        if (!Loader::includeModule('catalog')) {
            throw new SystemException('Module catalog (trade catalog) is not installed.');
        }
        if ($price < 0 || !is_finite($price)) {
            throw new SystemException('Price must be a non-negative number.');
        }

        $existing = self::readPrices([$productId], $groupId)[$productId] ?? null;

        $fields = [
            'PRODUCT_ID' => $productId,
            'CATALOG_GROUP_ID' => $groupId,
            'PRICE' => $price,
            'CURRENCY' => $currency,
        ];

        if ($existing) {
            $result = Price::update($existing['id'], ['fields' => $fields]);
        } else {
            $result = Price::add(['fields' => $fields]);
        }

        if (!$result->isSuccess()) {
            throw new SystemException(
                'Failed to save price of product #' . $productId . ': ' . implode('; ', $result->getErrorMessages())
            );
        }
    }

    /**
     * The currency a new base price of a product or offer is written in: the one it is stored in.
     * A different currency in the request is refused rather than converted or written as is (the
     * price guard compares the number with the stored price). With no stored price: the requested
     * currency, else the site's base one.
     */
    public static function writeCurrency(int $productId, ?string $currency): string
    {
        $requested = strtoupper(trim((string)$currency));
        $stored = strtoupper((string)(self::readBasePrices([$productId])[$productId]['currency'] ?? ''));
        if ($stored !== '') {
            if ($requested !== '' && $requested !== $stored) {
                throw new SystemException(
                    "Цена товара #{$productId} хранится в валюте {$stored}, а новая цена указана в {$requested}. "
                    . 'Ассистент меняет цену только в той валюте, в которой она хранится: укажите цену в '
                    . "{$stored} или смените валюту цены в админке Битрикса (карточка товара, вкладка «Торговый каталог»)."
                );
            }

            return $stored;
        }
        if ($requested !== '') {
            return $requested;
        }

        return Loader::includeModule('currency') ? (string)\Bitrix\Currency\CurrencyManager::getBaseCurrency() : 'RUB';
    }

    /**
     * Update product price by product ID, Code, or Name.
     */
    public static function updatePrice(
        int $iblockId,
        $productIdentifier,
        float $newPrice,
        ?string $currency = null,
        bool $allowSuspicious = false
    ): array {
        // Locate element (the resolver also checks that the infoblock is allowed)
        $product = ProductResolver::resolve($iblockId, $productIdentifier);
        $elementId = $product['id'];
        $elementName = $product['name'];

        // 1. If commercial catalog module is active, update Catalog Price
        $catalogUpdated = false;
        $oldPrice = null;
        $check = null;
        if (Loader::includeModule('catalog')) {
            // the price stays in its stored currency, so the guard below compares like with like
            $currency = self::writeCurrency($elementId, $currency);
            // a price that looks like a mistake is written only on a separate consent
            $check = PriceGuard::checkTarget($elementId, $newPrice, $currency, true);
            PriceGuard::enforce($check, $allowSuspicious);
            $oldPrice = self::readBasePrices([$elementId])[$elementId] ?? null;
            try {
                self::setBasePrice($elementId, $newPrice, $currency);
                $catalogUpdated = true;
            } catch (SystemException $e) {
                $catalogUpdated = false;
            }
        }

        $currency = ($currency ?? '') !== '' ? strtoupper((string)$currency) : 'RUB';

        // 2. Also update infoblock property PRICE if exists, unless the owner hid it
        if (!HiddenService::isHidden($iblockId, 'PRICE')) {
            CIBlockElement::SetPropertyValuesEx($elementId, $iblockId, [
                'PRICE' => $newPrice,
            ]);
        }

        ElementService::clearIblockTaggedCache($iblockId);

        $result = [
            'product_id' => $elementId,
            'product_name' => $elementName,
            'old_price' => $oldPrice['price'] ?? null,
            'new_price' => $newPrice,
            'currency' => $currency,
            'catalog_updated' => $catalogUpdated,
            'message' => "Price for product '{$elementName}' (#{$elementId}) updated to {$newPrice} {$currency}.",
        ];
        if ($check !== null && $check['purchase_price'] !== null) {
            $result += ['purchase_price' => $check['purchase_price'], 'margin_before' => $check['margin_before'], 'margin_after' => $check['margin_after']];
        }
        if ($check !== null && $check['warnings']) {
            $result['warnings'] = $check['warnings'];
        }
        if ($catalogUpdated && $oldPrice !== null) {
            $result['undo'] = UndoService::make(
                [self::restoreStep($iblockId, [['id' => $elementId, 'price' => $oldPrice['price'], 'expected' => $newPrice, 'currency' => $oldPrice['currency']]])],
                ["price:{$elementId}"]
            );
        }

        return $result;
    }

    /**
     * The undo step that puts prices back, signed over exactly the items it writes (ids, prices,
     * currencies and price types) and the prices the change wrote ('expected'): restore_prices accepts
     * no other price, product or price type, and puts a price back only while it still is the one the
     * change wrote. The tag carries its issue time: a step older than 31 days is refused.
     */
    public static function restoreStep(int $iblockId, array $items): array
    {
        $items = array_values($items);

        return ['action' => 'restore_prices', 'params' => [
            'iblock_id' => $iblockId,
            'items' => $items,
            'tag' => UndoService::tag('restore_prices', self::restoreDigest($iblockId, $items)),
        ]];
    }

    private static function restoreDigest(int $iblockId, array $items): array
    {
        $norm = array_map(static fn($x) => is_array($x) ? [
            (int)($x['id'] ?? 0),
            sprintf('%.4F', (float)($x['price'] ?? 0)),
            isset($x['expected']) ? sprintf('%.4F', (float)$x['expected']) : null,
            strtoupper(trim((string)($x['currency'] ?? ''))),
            isset($x['price_type_id']) ? (int)$x['price_type_id'] : null,
        ] : null, array_values($items));

        return [$iblockId, UndoService::digest($norm)];
    }

    /**
     * Put prices back (used by undo). Items: [{id, price, expected, currency, price_type_id?}], exactly as the
     * signed step of the change listed them; the currency must still be the one the price is stored in.
     */
    public static function restorePrices(int $iblockId, array $items, $tag = null): array
    {
        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }
        if (count($items) > self::BULK_LIMIT) {
            throw new SystemException('Too many items to restore in one call.');
        }
        // only a step this site issued for these very prices (no other price, currency or price type)
        UndoService::assertTag('restore_prices', self::restoreDigest($iblockId, $items), $tag);
        // only products of this infoblock: an undo step names the infoblock it was made in
        $owned = IblockService::elementIdsInIblock($iblockId, array_column($items, 'id'));
        $restored = 0;
        $failed = [];
        foreach ($items as $item) {
            if (!isset($owned[(int)($item['id'] ?? 0)])) {
                $failed[] = ['id' => (int)($item['id'] ?? 0), 'error' => "Not found in infoblock #{$iblockId}."];
                continue;
            }
            try {
                $groupId = isset($item['price_type_id']) ? (int)$item['price_type_id'] : null;
                $currency = strtoupper(trim((string)($item['currency'] ?? '')));
                $stored = strtoupper((string)(self::readPrices([(int)$item['id']], $groupId)[(int)$item['id']]['currency'] ?? ''));
                if ($stored !== '' && $currency !== $stored) {
                    throw new SystemException("Цена товара #{$item['id']} сейчас хранится в валюте {$stored}, а отмена вернула бы её в {$currency}. Цена не изменена: верните её вручную в админке.");
                }
                if ($currency === '') {
                    throw new SystemException('The undo step has no currency.');
                }
                // compare and swap: only the price the change wrote is put back, a later one stays
                if (!isset($item['expected']) || !is_numeric($item['expected'])) {
                    throw new SystemException('The undo step does not say which price it replaces (made by an older version of the module): the price is not changed.');
                }
                $now = self::readPrices([(int)$item['id']], $groupId)[(int)$item['id']]['price'] ?? null;
                if ($now !== null && abs($now - (float)$item['price']) < 0.005) {
                    continue; // already as it was
                }
                if ($now === null || abs($now - (float)$item['expected']) >= 0.005) {
                    throw new SystemException("Цена товара #{$item['id']} изменилась после этого изменения: отмена её не трогает. Верните цену вручную, если нужно.");
                }
                self::setPrice((int)$item['id'], (float)$item['price'], $currency, $groupId);
                $restored++;
            } catch (SystemException $e) {
                $failed[] = ['id' => (int)$item['id'], 'error' => SecurityService::publicError($e)];
            }
        }
        if ($restored > 0) {
            ElementService::clearIblockTaggedCache($iblockId);
        }

        return [
            'restored' => $restored,
            'failed' => $failed,
            'message' => "Restored prices of {$restored} product(s).",
        ];
    }

    /**
     * Price types of the shop as [id => ['code' => string, 'name' => string, 'base' => bool]].
     *
     * @return array<int, array{code: string, name: string, base: bool}>
     */
    public static function priceTypes(): array
    {
        $types = [];
        $res = \CCatalogGroup::GetListEx(['SORT' => 'ASC', 'ID' => 'ASC'], [], false, false, ['ID', 'NAME', 'BASE', 'NAME_LANG']);
        while ($row = $res->Fetch()) {
            $types[(int)$row['ID']] = [
                'code' => (string)$row['NAME'],
                'name' => (string)($row['NAME_LANG'] ?: $row['NAME']),
                'base' => $row['BASE'] === 'Y',
            ];
        }

        return $types;
    }

    /**
     * A price type by id, code (BASE, OPT...) or its name; null or '' means the base one.
     */
    public static function resolvePriceType($type): int
    {
        if ($type === null || $type === '') {
            return self::getBaseGroupId();
        }
        $types = self::priceTypes();
        // the price type the owner uses as the purchase one is the purchase price itself
        $purchaseType = HiddenService::purchaseHidden() ? PriceGuard::purchaseTypeId() : 0;
        $needle = mb_strtolower((string)CharsetService::toService(trim((string)$type)), 'UTF-8');
        foreach ($types as $id => $info) {
            $names = [(string)$id, $info['code'], $info['name']];
            foreach ($names as $name) {
                if (mb_strtolower((string)CharsetService::toService($name), 'UTF-8') === $needle) {
                    if ($purchaseType > 0 && $id === $purchaseType) {
                        HiddenService::assertPurchaseVisible();
                    }
                    return $id;
                }
            }
        }
        $available = [];
        foreach ($types as $id => $info) {
            if ($purchaseType > 0 && $id === $purchaseType) {
                continue;
            }
            $available[] = ['id' => $id, 'code' => $info['code'], 'name' => $info['name']];
        }
        BulkGuard::refuse('unknown_price_type', "Unknown price type '{$type}'.", ['price_type' => (string)$type, 'available' => $available]);
    }

    /**
     * Purchase prices of products as [productId => ['price' => float, 'currency' => string]].
     *
     * @param int[] $productIds
     * @return array<int, array{price: float, currency: string}>
     */
    public static function readPurchasePrices(array $productIds): array
    {
        $result = [];
        if (!$productIds || !Loader::includeModule('catalog') || !\Bitrix\Catalog\ProductTable::getEntity()->hasField('PURCHASING_PRICE')) {
            return $result;
        }
        $rows = \Bitrix\Catalog\ProductTable::getList([
            'select' => ['ID', 'PURCHASING_PRICE', 'PURCHASING_CURRENCY'],
            'filter' => ['@ID' => $productIds],
        ]);
        while ($row = $rows->fetch()) {
            if ($row['PURCHASING_PRICE'] !== null && (float)$row['PURCHASING_PRICE'] > 0) {
                $result[(int)$row['ID']] = ['price' => (float)$row['PURCHASING_PRICE'], 'currency' => (string)$row['PURCHASING_CURRENCY']];
            }
        }

        return $result;
    }

    /** The purchase price in the currency of the selling price, or null when it cannot be compared. */
    public static function purchaseIn(?array $purchase, string $currency): ?float
    {
        if (!$purchase) {
            return null;
        }
        if ($purchase['currency'] === $currency || $purchase['currency'] === '') {
            return $purchase['price'];
        }
        if (Loader::includeModule('currency')) {
            $converted = (float)\CCurrencyRates::ConvertCurrency($purchase['price'], $purchase['currency'], $currency);
            return $converted > 0 ? $converted : null;
        }

        return null;
    }

    /**
     * Round a price to the nearest number with the given ending: "90" gives …90, "99" gives …99.
     */
    public static function roundToEnding(float $value, string $ending, string $direction): float
    {
        $modulus = 10 ** strlen($ending);
        $tail = (int)$ending;
        $lower = floor(($value - $tail) / $modulus) * $modulus + $tail;
        $upper = $lower + $modulus;
        if (abs($value - $lower) < 0.005) {
            return round($lower, 2);
        }
        if ($direction === 'up' || $lower <= 0) {
            return round($upper, 2);
        }
        if ($direction === 'down') {
            return round($lower, 2);
        }

        return round(($value - $lower) < ($upper - $value) ? $lower : $upper, 2);
    }

    /**
     * Round a price to the given step (e.g. 1, 10, 0.01) in the given direction.
     */
    private static function roundPrice(float $value, float $step, string $direction): float
    {
        if ($step <= 0) {
            return round($value, 2);
        }

        $quotient = $value / $step;
        if ($direction === 'up') {
            $quotient = ceil($quotient - 1e-9);
        } elseif ($direction === 'down') {
            $quotient = floor($quotient + 1e-9);
        } else {
            $quotient = round($quotient);
        }

        return round($quotient * $step, 2);
    }

    /**
     * Change prices of many products at once with a mandatory preview mode.
     *
     * @param int $iblockId Catalog infoblock
     * @param int|null $sectionId Section whose products (including subsections) are affected
     * @param int[] $productIds Explicit product IDs (combined with the section by AND)
     * @param string $mode percent | absolute_delta | set
     * @param float $value Percent, amount to add, or the new price
     * @param float $roundTo Rounding step (0 = kopecks only)
     * @param string $roundDirection nearest | up | down
     * @param bool $dryRun When true nothing is written
     * @param array{price_type?: mixed, source?: mixed, markup_percent?: float, delta?: float, round_ending?: string,
     *        include_suspicious?: bool, expected_plan?: string} $options
     *        price_type: which price to write (base by default). Mode `formula` computes it as
     *        source * (1 + markup_percent / 100) + delta, where source is another price type or
     *        'purchase'. round_ending rounds to …90, …99 instead of a step.
     */
    public static function bulkUpdatePrices(
        int $iblockId,
        ?int $sectionId,
        array $productIds,
        string $mode,
        float $value,
        float $roundTo = 0.0,
        string $roundDirection = 'nearest',
        bool $dryRun = true,
        string $currency = 'RUB',
        array $options = []
    ): array {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('Module iblock is not installed.');
        }
        if (!Loader::includeModule('catalog')) {
            throw new SystemException('Module catalog (trade catalog) is not installed.');
        }
        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }
        if (!in_array($mode, self::BULK_MODES, true)) {
            throw new SystemException("Unknown mode '{$mode}'. Use: " . implode(', ', self::BULK_MODES) . '.');
        }
        if (!in_array($roundDirection, self::ROUND_DIRECTIONS, true)) {
            throw new SystemException("Unknown round direction '{$roundDirection}'. Use: " . implode(', ', self::ROUND_DIRECTIONS) . '.');
        }
        if (!is_finite($value) || !is_finite($roundTo) || $roundTo < 0 || $roundTo > 1000) {
            throw new SystemException('Invalid numeric parameters: value must be finite, round_to must be between 0 and 1000.');
        }
        if ($mode === 'percent' && $value <= -100) {
            throw new SystemException('Percent change must be greater than -100.');
        }
        if ($mode === 'set' && $value < 0) {
            throw new SystemException('The new price cannot be negative.');
        }

        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds), fn($id) => $id > 0)));
        $sectionId = ($sectionId !== null && $sectionId > 0) ? $sectionId : null;
        if ($sectionId === null && !$productIds) {
            throw new SystemException("Specify 'section_id' and/or 'product_ids': changing prices of the whole catalog at once is not allowed.");
        }
        if (count($productIds) > self::BULK_LIMIT) {
            throw new SystemException('Too many products in one call (max ' . self::BULK_LIMIT . '). Split the list.');
        }

        $filter = ['IBLOCK_ID' => $iblockId];
        if ($sectionId !== null) {
            $section = CIBlockSection::GetList([], ['IBLOCK_ID' => $iblockId, '=ID' => $sectionId], false, ['ID'])->Fetch();
            if (!$section) {
                throw new SystemException("Section #{$sectionId} not found in infoblock #{$iblockId}.");
            }
            $filter['SECTION_ID'] = $sectionId;
            $filter['INCLUDE_SUBSECTIONS'] = 'Y';
        }
        if ($productIds) {
            $filter['=ID'] = $productIds;
        }

        $res = CIBlockElement::GetList(
            ['ID' => 'ASC'],
            $filter,
            false,
            ['nTopCount' => self::BULK_LIMIT + 1],
            ['ID', 'NAME']
        );
        $elements = [];
        while ($row = $res->Fetch()) {
            $elements[(int)$row['ID']] = (string)$row['NAME'];
        }

        if (count($elements) > self::BULK_LIMIT) {
            throw new SystemException(
                'More than ' . self::BULK_LIMIT . ' products match. Narrow the selection (a subsection or an explicit list of IDs).'
            );
        }
        if (!$elements) {
            throw new SystemException('No products match the selection.');
        }

        // What to write and what to compute it from
        $targetGroup = self::resolvePriceType($options['price_type'] ?? null);
        $isBase = $targetGroup === self::getBaseGroupId();
        $source = $options['source'] ?? null;
        $markup = (float)($options['markup_percent'] ?? 0);
        $delta = (float)($options['delta'] ?? 0);
        $ending = isset($options['round_ending']) ? trim((string)$options['round_ending']) : '';
        $includeSuspicious = !empty($options['include_suspicious']);
        if ($ending !== '' && !preg_match('/^\d{1,3}$/', $ending)) {
            BulkGuard::refuse('bad_round_ending', 'round_ending must be one to three digits, such as 90 or 99.');
        }
        if ($ending !== '' && $roundTo > 0) {
            BulkGuard::refuse('round_conflict', 'Use either a rounding step or an ending, not both.');
        }
        if (!is_finite($markup) || !is_finite($delta) || $markup <= -100) {
            BulkGuard::refuse('bad_formula', 'markup_percent must be greater than -100 and delta must be a number.');
        }
        if ($mode === 'formula' && ($source === null || $source === '')) {
            BulkGuard::refuse('formula_needs_source', "Mode 'formula' needs a source: another price type or 'purchase'.");
        }
        if ($mode !== 'formula' && ($source !== null && $source !== '' || $markup != 0.0 || $delta != 0.0)) {
            BulkGuard::refuse('source_needs_formula', "source, markup_percent and delta work with mode 'formula' only.");
        }

        $ids = array_keys($elements);
        $currentPrices = self::readPrices($ids, $targetGroup);
        $purchasePrices = PriceGuard::readPurchase($ids);
        $fromPurchase = $mode === 'formula' && is_string($source) && strtolower($source) === 'purchase';
        if ($fromPurchase) {
            HiddenService::assertPurchaseVisible(); // a price counted from it would tell it
        }
        $sourcePrices = [];
        if ($mode === 'formula') {
            if ($fromPurchase) {
                $sourcePrices = $purchasePrices;
            } else {
                $sourceGroup = self::resolvePriceType($source);
                if ($sourceGroup === $targetGroup) {
                    BulkGuard::refuse('source_is_target', 'The source price type is the one being written: use mode percent or absolute_delta.');
                }
                $sourcePrices = self::readPrices($ids, $sourceGroup);
            }
        }

        // Amounts in different currencies cannot share one delta, one step or one fixed price
        $currencies = [];
        foreach ($ids as $id) {
            foreach ([$currentPrices[$id] ?? null, $sourcePrices[$id] ?? null] as $price) {
                if ($price && (string)$price['currency'] !== '') {
                    $currencies[(string)$price['currency']] = true;
                }
            }
        }
        $currencyNeutral = $mode === 'percent' && $roundTo <= 0 && $ending === '';
        if (count($currencies) > 1 && !$currencyNeutral) {
            BulkGuard::refuse('mixed_currencies', 'The selected products have prices in different currencies.', ['currencies' => array_keys($currencies)]);
        }

        $items = [];
        $skipped = [];
        $unchanged = [];
        $cannot = [];
        $suspicious = [];
        $heldIds = []; // below the hidden purchase price: held back on the write without a consent
        foreach ($elements as $id => $name) {
            $current = $currentPrices[$id] ?? null;
            $old = $current['price'] ?? null;
            $itemCurrency = $current['currency'] ?? $currency;
            $reason = null;
            if ($mode === 'formula') {
                $base = $sourcePrices[$id] ?? null;
                if (!$base || $base['price'] <= 0) {
                    $reason = ['no source price', 'no_source_price'];
                } else {
                    $new = $base['price'] * (1 + $markup / 100) + $delta;
                    $itemCurrency = (string)$base['currency'] !== '' ? (string)$base['currency'] : $itemCurrency;
                }
            } elseif ($mode === 'set') {
                $new = $value;
            } elseif ($current === null) {
                $reason = [$isBase ? 'no base price' : 'no price of this type', 'no_price'];
            } elseif ($old <= 0) {
                $reason = ['current price is zero', 'zero_price'];
            } else {
                $new = $mode === 'percent' ? $old * (1 + $value / 100) : $old + $value;
            }
            if ($reason === null) {
                $new = $ending !== '' ? self::roundToEnding($new, $ending, $roundDirection) : self::roundPrice($new, $roundTo, $roundDirection);
                if ($new < 0) {
                    $reason = ['resulting price is negative', 'negative_price'];
                }
            }
            if ($reason !== null) {
                $skipped[] = ['id' => $id, 'name' => $name, 'reason' => $reason[0]];
                $cannot[] = ['id' => $id, 'name' => $name, 'reason' => $reason[1]];
                continue;
            }
            if ($old !== null && abs($new - $old) < 0.005) {
                $skipped[] = ['id' => $id, 'name' => $name, 'reason' => 'price would not change'];
                $unchanged[] = ['id' => $id, 'name' => $name, 'price' => $old, 'currency' => $itemCurrency];
                continue;
            }

            $item = [
                'id' => $id,
                'name' => $name,
                'old_price' => $old,
                'new_price' => $new,
                'currency' => $itemCurrency,
            ];
            $purchase = self::purchaseIn($purchasePrices[$id] ?? null, $itemCurrency);
            $item += PriceGuard::marginFields($old, $new, $purchase);
            $raw = PriceGuard::warnings($old, $new, $purchase);
            // a hidden purchase price is not compared in the preview (it would tell the price by yes/no)
            $warnings = PriceGuard::shownWarnings($raw, false);
            if ($warnings) {
                $suspicious[] = $item + ['warnings' => $warnings]
                    + (HiddenService::purchaseHidden() ? [] : ['purchase_price' => $purchase]);
            } else {
                $items[] = $item;
                if (PriceGuard::comparesPurchase($raw)) {
                    $heldIds[$id] = true;
                }
            }
        }

        $apply = $includeSuspicious ? array_merge($items, $suspicious) : $items;
        usort($apply, static fn($a, $b) => $a['id'] <=> $b['id']);
        $plan = BulkGuard::planHash(array_map(
            static fn($i) => [$i['id'], $targetGroup, $i['old_price'], $i['new_price'], $i['currency']],
            $apply
        ));
        $types = self::priceTypes();

        $response = [
            'dry_run' => $dryRun,
            'mode' => $mode,
            'value' => $value,
            'round_to' => $roundTo,
            'round_direction' => $roundDirection,
            'matched' => count($elements),
            'to_change' => count($items),
            'items' => $items,
            'skipped' => $skipped,
            // the same split as the other guarded bulk changes
            'suspicious' => $suspicious,
            'unchanged' => $unchanged,
            'cannot_change' => $cannot,
            'totals' => [
                'selected' => count($elements),
                'to_change' => count($items),
                'unchanged' => count($unchanged),
                'cannot_change' => count($cannot),
                'suspicious' => count($suspicious),
                'will_apply' => count($apply),
                'left_out' => 0,
            ],
            'include_suspicious' => $includeSuspicious,
            'price_guard' => PriceGuard::limits(),
            'price_type' => ['id' => $targetGroup, 'code' => $types[$targetGroup]['code'] ?? '', 'name' => $types[$targetGroup]['name'] ?? '', 'base' => $isBase],
            'plan_hash' => $plan,
        ];

        if ($dryRun) {
            $response['message'] = 'Preview only, nothing was changed. Show the user the old/new prices and call again with dry_run=false to apply.';

            return $response;
        }

        // An integration key may apply without a preview, as before; a previewed plan must still match
        BulkGuard::checkPlan(isset($options['expected_plan']) ? (string)$options['expected_plan'] : null, $plan, false);

        $held = [];
        if ($heldIds && !$includeSuspicious) {
            foreach ($apply as $k => $item) {
                if (isset($heldIds[$item['id']])) {
                    $held[] = ['id' => $item['id'], 'name' => $item['name'], 'new_price' => $item['new_price'], 'currency' => $item['currency'], 'warnings' => [PriceGuard::HIDDEN_PURCHASE_WARNING]];
                    unset($apply[$k]);
                }
            }
            $apply = array_values($apply);
            $response['held_back'] = $held;
            $response['held_note'] = 'These prices were not written: they need a separate consent (the comparison with the purchase price is hidden by the owner). They are written by the same change with include_suspicious after an explicit consent.';
        }

        $applied = 0;
        $failed = [];
        $restore = [];
        foreach ($apply as $item) {
            try {
                self::setPrice($item['id'], $item['new_price'], $item['currency'], $targetGroup);
                $applied++;
                if ($item['old_price'] !== null) {
                    $restore[] = ['id' => $item['id'], 'price' => $item['old_price'], 'expected' => $item['new_price'], 'currency' => $item['currency']]
                        + ($isBase ? [] : ['price_type_id' => $targetGroup]);
                }
            } catch (SystemException $e) {
                $failed[] = ['id' => $item['id'], 'name' => $item['name'], 'error' => SecurityService::publicError($e)];
            }
        }

        if ($applied > 0) {
            ElementService::clearIblockTaggedCache($iblockId);
        }

        $response['applied'] = $applied;
        $response['failed'] = $failed;
        $response['message'] = "Prices changed for {$applied} of " . count($apply) . ' products.';
        if ($restore) {
            $response['undo'] = UndoService::make(
                [self::restoreStep($iblockId, $restore)],
                array_map(fn($r) => 'price:' . $r['id'] . ($isBase ? '' : ':' . $targetGroup), $restore),
                count($restore) < $applied ? ['products that had no price before'] : []
            );
        }

        return $response;
    }
}
