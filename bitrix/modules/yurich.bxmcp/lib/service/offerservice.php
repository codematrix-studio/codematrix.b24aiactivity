<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlockElement;

/**
 * Trade offers (SKU): sizes, colors and other variants of a product with their own price and stock.
 */
class OfferService
{
    /** Maximum number of offers returned for one product. */
    public const OFFERS_LIMIT = 200;

    private static function checkModules(): void
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('Module iblock is not installed.');
        }
        if (!Loader::includeModule('catalog')) {
            throw new SystemException('Module catalog (trade catalog) is not installed.');
        }
    }

    /**
     * Find the offers infoblock linked to a product infoblock.
     */
    private static function getOffersIblockId(int $productIblockId): int
    {
        $info = \CCatalogSKU::GetInfoByProductIBlock($productIblockId);
        if (!is_array($info) || empty($info['IBLOCK_ID'])) {
            throw new SystemException("Infoblock #{$productIblockId} has no trade offers (SKU).");
        }

        $offersIblockId = (int)$info['IBLOCK_ID'];
        if (!IblockService::isIblockAllowed($offersIblockId)) {
            throw new SystemException("Access to the offers infoblock #{$offersIblockId} is restricted.");
        }

        return $offersIblockId;
    }

    /**
     * Offers of a single product as [offerId => ['ID', 'NAME', 'ACTIVE']].
     *
     * @return array<int, array<string, mixed>>
     */
    private static function fetchOffers(int $productIblockId, int $productId): array
    {
        $all = \CCatalogSKU::getOffersList([$productId], $productIblockId, [], ['ID', 'NAME', 'ACTIVE']);
        $offers = is_array($all) ? ($all[$productId] ?? []) : [];

        if (count($offers) > self::OFFERS_LIMIT) {
            $offers = array_slice($offers, 0, self::OFFERS_LIMIT, true);
        }

        return $offers;
    }

    /**
     * Human-readable properties of an offer (size, color...).
     *
     * @return array<string, string>
     */
    private static function readOfferProperties(int $offersIblockId, int $offerId): array
    {
        $result = [];
        $res = CIBlockElement::GetProperty($offersIblockId, $offerId, ['sort' => 'asc'], ['EMPTY' => 'N']);
        while ($prop = $res->Fetch()) {
            $code = (string)($prop['CODE'] ?? '');
            if ($code === '' || $code === 'CML2_LINK' || $prop['PROPERTY_TYPE'] === 'F') {
                continue;
            }
            if (HiddenService::isHidden($offersIblockId, (int)$prop['ID'])) {
                continue; // hidden by the owner in the module settings
            }
            $value = (string)($prop['VALUE_ENUM'] ?? '') !== '' ? $prop['VALUE_ENUM'] : $prop['VALUE'];
            if (is_array($value)) {
                continue;
            }
            $value = trim((string)$value);
            if ($value === '') {
                continue;
            }
            $result[$code] = isset($result[$code]) ? $result[$code] . ', ' . $value : $value;
        }

        return $result;
    }

    /**
     * List offers of a product with their prices and stock.
     */
    public static function listOffers(int $iblockId, $productIdentifier): array
    {
        self::checkModules();

        $product = ProductResolver::resolve($iblockId, $productIdentifier);
        $offersIblockId = self::getOffersIblockId($iblockId);
        $offers = self::fetchOffers($iblockId, $product['id']);

        $prices = self::readPrices(array_keys($offers));

        $items = [];
        foreach ($offers as $offerId => $offer) {
            $offerId = (int)$offerId;
            $stock = StockService::readStock($offerId);
            $items[] = [
                'offer_id' => $offerId,
                'name' => (string)($offer['NAME'] ?? ''),
                'active' => (($offer['ACTIVE'] ?? 'Y') === 'Y'),
                'price' => $prices[$offerId]['price'] ?? null,
                'currency' => $prices[$offerId]['currency'] ?? null,
                'quantity' => $stock['quantity'],
                'quantity_reserved' => $stock['quantity_reserved'],
                'properties' => self::readOfferProperties($offersIblockId, $offerId),
            ];
        }

        return [
            'product_id' => $product['id'],
            'product_name' => $product['name'],
            'offers_iblock_id' => $offersIblockId,
            'count' => count($items),
            'offers' => $items,
        ] + (HiddenService::hasHidden($offersIblockId)
            ? ['hidden_by_owner' => HiddenService::marker(count(HiddenService::properties($offersIblockId)))]
            : []);
    }

    /**
     * @param int[] $ids
     * @return array<int, array{id: int, price: float, currency: string}>
     */
    private static function readPrices(array $ids): array
    {
        return PriceService::readBasePrices(array_map('intval', $ids));
    }

    /**
     * One offer of a product, checked to belong to it: ['id' => int, 'name' => string].
     *
     * @throws SystemException When the offer is not an offer of this product
     */
    public static function offerOf(int $iblockId, int $productId, int $offerId): array
    {
        self::checkModules();
        self::getOffersIblockId($iblockId);
        $offers = self::fetchOffers($iblockId, $productId);
        if (!isset($offers[$offerId])) {
            $known = implode(', ', array_map('intval', array_keys($offers)));
            throw new SystemException(
                "Offer #{$offerId} does not belong to product #{$productId}. Offers of this product: " . ($known ?: 'none') . '.'
            );
        }

        return ['id' => $offerId, 'name' => (string)($offers[$offerId]['NAME'] ?? '')];
    }

    /**
     * Change price and/or stock of one offer of a product.
     *
     * A price that looks like a mistake (PriceGuard) is written only with $allowSuspicious.
     */
    public static function updateOffer(
        int $iblockId,
        $productIdentifier,
        int $offerId,
        ?float $price,
        ?float $quantity,
        ?string $currency = null,
        bool $allowSuspicious = false
    ): array {
        self::checkModules();

        if ($price === null && $quantity === null) {
            throw new SystemException("Specify 'price' and/or 'quantity' to change.");
        }
        if ($price !== null && ($price < 0 || !is_finite($price))) {
            throw new SystemException('Price must be a non-negative number.');
        }
        if ($quantity !== null && ($quantity < 0 || !is_finite($quantity))) {
            throw new SystemException('Quantity must be a non-negative number.');
        }

        $product = ProductResolver::resolve($iblockId, $productIdentifier);
        $offersIblockId = self::getOffersIblockId($iblockId);
        $offers = self::fetchOffers($iblockId, $product['id']);

        if (!isset($offers[$offerId])) {
            $known = implode(', ', array_map('intval', array_keys($offers)));
            throw new SystemException(
                "Offer #{$offerId} does not belong to product #{$product['id']}. Offers of this product: " . ($known ?: 'none') . '.'
            );
        }

        $result = [
            'product_id' => $product['id'],
            'product_name' => $product['name'],
            'offer_id' => $offerId,
            'offer_name' => (string)($offers[$offerId]['NAME'] ?? ''),
        ];

        // an undo puts back what was there: it must not be stopped by the guard
        $undoParams = ['iblock_id' => $iblockId, 'product' => $product['id'], 'offer_id' => $offerId, 'include_suspicious' => true];
        $undoTargets = [];
        if ($price !== null) {
            // the price stays in the currency it is stored in; without one stored, the given or the base currency
            $currency = PriceService::writeCurrency($offerId, $currency);
            $check = PriceGuard::checkTarget($offerId, $price, $currency, true);
            PriceGuard::enforce($check, $allowSuspicious);
            if ($check['purchase_price'] !== null) {
                $result += ['purchase_price' => $check['purchase_price'], 'margin_before' => $check['margin_before'], 'margin_after' => $check['margin_after']];
            }
            if ($check['warnings']) {
                $result['warnings'] = $check['warnings'];
            }
            $before = PriceService::readBasePrices([$offerId])[$offerId] ?? null;
            $priceCurrency = $currency;
            PriceService::setBasePrice($offerId, $price, $priceCurrency);
            $result['old_price'] = $before['price'] ?? null;
            $result['new_price'] = $price;
            $result['currency'] = $priceCurrency;
            if ($before !== null) {
                $undoParams['price'] = $before['price'];
                $undoParams['currency'] = $before['currency'];
                $undoTargets[] = "price:{$offerId}";
            }
        }

        if ($quantity !== null) {
            $stockBefore = StockService::readStock($offerId);
            StockService::writeQuantity($offerId, $quantity);
            $result['old_quantity'] = $stockBefore['quantity'];
            $result['new_quantity'] = $quantity;
            if ($stockBefore['quantity'] !== null) {
                $undoParams['quantity'] = (float)$stockBefore['quantity'];
                $undoTargets[] = "stock:{$offerId}";
            }
        }

        ElementService::clearIblockTaggedCache($iblockId);
        ElementService::clearIblockTaggedCache($offersIblockId);

        if ($undoTargets) {
            $result['undo'] = UndoService::make([['action' => 'update_offer', 'params' => $undoParams]], $undoTargets);
        }
        $result['message'] = "Offer '{$result['offer_name']}' (#{$offerId}) of product '{$product['name']}' updated.";

        return $result;
    }
}
