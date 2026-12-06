<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;

/**
 * Protection of prices from mistakes, shared by every path that writes a price: one price,
 * a price of an offer, bulk changes and a price table.
 *
 * A new price is suspicious when it is zero, when it moves by more than the ceiling the owner set
 * (module option, 50% by default), when it changes exactly tenfold (a lost or extra zero), when
 * it is below the purchase price, or when the margin falls below the owner's minimum. Suspicious
 * prices are never written without a separate, explicit consent (`include_suspicious`).
 *
 * The purchase price is the catalogue's own PURCHASING_PRICE, or a price type the owner marked as
 * the purchase one in the module settings (then that type wins, with PURCHASING_PRICE as a fallback).
 */
class PriceGuard
{
    public const MODULE_ID = 'yurich.bxmcp';
    public const DEFAULT_MAX_CHANGE = 50.0;
    /** Warnings that compare a price with the purchase price. */
    public const PURCHASE_WARNINGS = ['below_purchase', 'low_margin'];
    /** What a write says instead of them when the owner hid the purchase price. */
    public const HIDDEN_PURCHASE_WARNING = 'purchase_check';

    /** Largest change of a price, in percent of the old one, that passes without a second look. */
    public static function maxChangePercent(): float
    {
        $value = (float)Option::get(self::MODULE_ID, 'price_guard_max_change', (string)self::DEFAULT_MAX_CHANGE);

        return ($value > 0 && $value <= 10000) ? $value : self::DEFAULT_MAX_CHANGE;
    }

    /** The lowest margin, in percent of the selling price; 0 means not checked. */
    public static function minMarginPercent(): float
    {
        $value = (float)Option::get(self::MODULE_ID, 'price_guard_min_margin', '0');

        return ($value > 0 && $value < 100) ? $value : 0.0;
    }

    /** Price type the owner marked as the purchase one, or 0 for the catalogue's purchase price. */
    public static function purchaseTypeId(): int
    {
        return max(0, (int)Option::get(self::MODULE_ID, 'price_guard_purchase_type', '0'));
    }

    /** The limits in force, for the preview. */
    public static function limits(): array
    {
        if (HiddenService::purchaseHidden()) {
            // neither where the purchase price lives nor a margin rule that would tell it apart
            return [
                'max_change_percent' => self::maxChangePercent(),
                'purchase_source' => 'hidden',
            ];
        }
        $type = self::purchaseTypeId();
        $types = $type > 0 && Loader::includeModule('catalog') ? PriceService::priceTypes() : [];

        return [
            'max_change_percent' => self::maxChangePercent(),
            'min_margin_percent' => self::minMarginPercent(),
            'purchase_source' => isset($types[$type]) ? 'price_type' : 'purchasing_price',
            'purchase_price_type' => isset($types[$type]) ? ['id' => $type, 'code' => $types[$type]['code'], 'name' => $types[$type]['name']] : null,
        ];
    }

    /**
     * Purchase prices of products as [productId => ['price' => float, 'currency' => string]].
     *
     * @param int[] $productIds
     */
    public static function readPurchase(array $productIds): array
    {
        $productIds = array_values(array_filter(array_map('intval', $productIds), static fn($id) => $id > 0));
        if (!$productIds) {
            return [];
        }
        $result = PriceService::readPurchasePrices($productIds);
        $type = self::purchaseTypeId();
        if ($type > 0 && isset(PriceService::priceTypes()[$type])) {
            foreach (PriceService::readPrices($productIds, $type) as $id => $row) {
                if ($row['price'] > 0) {
                    $result[$id] = ['price' => (float)$row['price'], 'currency' => (string)$row['currency']];
                }
            }
        }

        return $result;
    }

    /**
     * Margin of a price over the purchase price, or null when there is nothing to compare.
     *
     * @return array{amount: float, percent: float|null, markup_percent: float}|null
     */
    public static function margin(?float $price, ?float $purchase): ?array
    {
        if ($price === null || $purchase === null || $purchase <= 0) {
            return null;
        }

        return [
            'amount' => round($price - $purchase, 2),
            // margin in percent of the selling price; markup in percent of the purchase price
            'percent' => $price > 0 ? round(($price - $purchase) / $price * 100, 1) : null,
            'markup_percent' => round(($price - $purchase) / $purchase * 100, 1),
        ];
    }

    /**
     * Why a new price deserves a second look, or [] when it does not.
     *
     * @return string[] Codes: zero_price, times_ten, big_change, below_purchase, low_margin
     */
    public static function warnings(?float $old, float $new, ?float $purchase): array
    {
        $warnings = [];
        if ($new <= 0.004) {
            $warnings[] = 'zero_price';
        }
        if ($old !== null && $old > 0 && $new > 0.004) {
            $ratio = $new / $old;
            if (abs($ratio - 10) < 0.0005 || abs($ratio - 0.1) < 0.00005) {
                $warnings[] = 'times_ten';
            } elseif (abs($ratio - 1) * 100 > self::maxChangePercent() + 1e-7) {
                $warnings[] = 'big_change';
            }
        }
        if ($purchase !== null && $purchase > 0 && $new > 0.004) {
            if ($new < $purchase - 0.005) {
                $warnings[] = 'below_purchase';
            } else {
                $min = self::minMarginPercent();
                if ($min > 0 && ($new - $purchase) / $new * 100 < $min - 1e-7) {
                    $warnings[] = 'low_margin';
                }
            }
        }

        return $warnings;
    }

    /**
     * The warnings an answer may carry. When the owner hid the purchase price, a comparison with it
     * must not reach the assistant: a read-only answer or a preview (that can be asked again and
     * again with other prices) leaves the comparison out entirely, otherwise a yes/no would give
     * the hidden price away by halving. A write ($final) still holds such a price back without a
     * consent, which is the owner's protection, but names it only with the generic purchase_check,
     * and only when the comparison is the sole reason: when another warning (big_change, times_ten,
     * zero_price) already refuses the write, adding purchase_check would answer the same yes/no
     * through refusals that write nothing.
     *
     * @param string[] $warnings codes from warnings()
     * @return string[]
     */
    public static function shownWarnings(array $warnings, bool $final): array
    {
        if (!HiddenService::purchaseHidden()) {
            return $warnings;
        }
        $rest = array_values(array_diff($warnings, self::PURCHASE_WARNINGS));
        if ($final && !$rest && count($rest) !== count($warnings)) {
            $rest[] = self::HIDDEN_PURCHASE_WARNING;
        }

        return $rest;
    }

    /** Whether the raw warnings hold a comparison with the purchase price. */
    public static function comparesPurchase(array $warnings): bool
    {
        return (bool)array_intersect($warnings, self::PURCHASE_WARNINGS);
    }

    /**
     * Before/after of one price with margins and warnings.
     *
     * @param bool $final true for a write: see shownWarnings()
     */
    public static function describe(?float $old, float $new, ?float $purchase, string $currency, bool $final = false): array
    {
        $warnings = self::shownWarnings(self::warnings($old, $new, $purchase), $final);
        // the owner hid the purchase price: the figures do not leave the site
        $shown = HiddenService::purchaseHidden() ? null : $purchase;

        return [
            'old_price' => $old,
            'new_price' => $new,
            'currency' => $currency,
            'purchase_price' => $shown,
            'margin_before' => self::margin($old, $shown),
            'margin_after' => self::margin($new, $shown),
            'change_percent' => ($old !== null && $old > 0) ? round(($new - $old) / $old * 100, 1) : null,
            'warnings' => $warnings,
            'needs_consent' => (bool)$warnings,
        ];
    }

    /**
     * Margin fields for an item of a bulk preview (nothing when the purchase price is unknown).
     */
    public static function marginFields(?float $old, float $new, ?float $purchase): array
    {
        if ($purchase === null || $purchase <= 0 || HiddenService::purchaseHidden()) {
            return [];
        }

        return [
            'purchase_price' => $purchase,
            'margin_before' => self::margin($old, $purchase),
            'margin_after' => self::margin($new, $purchase),
        ];
    }

    /**
     * Refuse a single price that needs consent which was not given.
     *
     * @throws SystemException always when $check needs consent and $allowed is false
     */
    public static function enforce(array $check, bool $allowed): void
    {
        if (!$check['needs_consent'] || $allowed) {
            return;
        }
        BulkGuard::refuse('price_needs_consent', 'This price looks like a mistake (' . implode(', ', $check['warnings']) . '): nothing was changed. It is written only with include_suspicious after an explicit consent.', [
            'warnings' => $check['warnings'],
            'old_price' => $check['old_price'],
            'new_price' => $check['new_price'],
            'purchase_price' => $check['purchase_price'],
            'currency' => $check['currency'],
            'max_change_percent' => self::maxChangePercent(),
        ] + (HiddenService::purchaseHidden() ? [] : ['min_margin_percent' => self::minMarginPercent()]));
    }

    /**
     * What a new price of one product or offer would do, without writing anything (`check_price`).
     */
    public static function checkPrice(int $iblockId, $productIdentifier, float $price, ?string $currency = null, ?int $offerId = null): array
    {
        if (!Loader::includeModule('catalog')) {
            throw new SystemException('Module catalog (trade catalog) is not installed.');
        }
        if (!is_finite($price)) {
            throw new SystemException('Price must be a number.');
        }
        $product = ProductResolver::resolve($iblockId, $productIdentifier);
        $targetId = $product['id'];
        $result = ['product_id' => $product['id'], 'product_name' => $product['name']];
        if ($offerId !== null && $offerId > 0) {
            $offer = OfferService::offerOf($iblockId, $product['id'], $offerId);
            $targetId = $offerId;
            $result += ['offer_id' => $offerId, 'offer_name' => $offer['name']];
        }

        // update_price refuses a currency other than the stored one, so the preview says so first;
        // an offer is always written in its stored currency
        $currency = $targetId === $product['id'] ? PriceService::writeCurrency($targetId, $currency) : ($currency ?? 'RUB');
        $result += self::checkTarget($targetId, $price, $currency) + ['limits' => self::limits()];
        if (HiddenService::purchaseHidden()) {
            $result['purchase_note'] = 'The owner hid the purchase price: this check does not compare with it. A price below it is held back when written, until a separate consent.';
        }

        return $result;
    }

    /**
     * Check of a new base price of a product or an offer whose id is already verified.
     *
     * @param bool $final true when the price is about to be written (see shownWarnings())
     */
    public static function checkTarget(int $targetId, float $price, string $currency, bool $final = false): array
    {
        $current = PriceService::readBasePrices([$targetId])[$targetId] ?? null;
        $priceCurrency = $current['currency'] ?? $currency;
        $purchase = PriceService::purchaseIn(self::readPurchase([$targetId])[$targetId] ?? null, $priceCurrency);

        return self::describe($current['price'] ?? null, round($price, 2), $purchase, $priceCurrency, $final);
    }
}
