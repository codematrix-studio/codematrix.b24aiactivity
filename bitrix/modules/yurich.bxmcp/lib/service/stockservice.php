<?php
namespace Mcp\Gateway\Service;

use Bitrix\Catalog\Model\Product;
use Bitrix\Catalog\ProductTable;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;

class StockService
{
    private static function checkModule(): void
    {
        if (!Loader::includeModule('catalog')) {
            throw new SystemException('Module catalog (trade catalog) is not installed.');
        }
    }

    /**
     * Read the stock record of a catalog product.
     *
     * @return array{product_id: int, quantity: float, quantity_reserved: float, available: ?bool, exists: bool}
     */
    public static function readStock(int $productId): array
    {
        self::checkModule();

        $select = ['ID', 'QUANTITY'];
        foreach (['QUANTITY_RESERVED', 'AVAILABLE'] as $optional) {
            if (ProductTable::getEntity()->hasField($optional)) {
                $select[] = $optional;
            }
        }

        $row = ProductTable::getList([
            'select' => $select,
            'filter' => ['=ID' => $productId],
            'limit' => 1,
        ])->fetch();

        if (!$row) {
            return [
                'product_id' => $productId,
                'quantity' => 0.0,
                'quantity_reserved' => 0.0,
                'available' => null,
                'exists' => false,
            ];
        }

        return [
            'product_id' => $productId,
            'quantity' => (float)$row['QUANTITY'],
            'quantity_reserved' => (float)($row['QUANTITY_RESERVED'] ?? 0),
            'available' => isset($row['AVAILABLE']) ? ($row['AVAILABLE'] === 'Y') : null,
            'exists' => true,
        ];
    }

    /**
     * Write the total quantity of a catalog product (creates the catalog record if absent).
     */
    public static function writeQuantity(int $productId, float $quantity): void
    {
        self::checkModule();

        if ($quantity < 0 || !is_finite($quantity)) {
            throw new SystemException('Quantity must be a non-negative number.');
        }

        $current = ProductTable::getList([
            'select' => ['ID'],
            'filter' => ['=ID' => $productId],
            'limit' => 1,
        ])->fetch();

        if ($current) {
            $result = Product::update($productId, ['fields' => ['QUANTITY' => $quantity]]);
        } else {
            $result = Product::add(['fields' => ['ID' => $productId, 'QUANTITY' => $quantity]]);
        }

        if (!$result->isSuccess()) {
            throw new SystemException(
                'Failed to update stock of product #' . $productId . ': ' . implode('; ', $result->getErrorMessages())
            );
        }

        // With warehouse accounting Bitrix recalculates the total from the warehouses and silently
        // discards the value; report that instead of claiming success.
        $saved = self::readStock($productId)['quantity'];
        if (abs($saved - $quantity) > 0.0001) {
            throw new SystemException(
                "Stock of product #{$productId} was not changed: quantity is calculated from warehouses on this site (now {$saved})."
            );
        }
    }

    /**
     * Get stock of a product by ID, code, article or exact name.
     */
    public static function getStock(int $iblockId, $productIdentifier): array
    {
        $product = ProductResolver::resolve($iblockId, $productIdentifier);
        $stock = self::readStock($product['id']);
        $stock['product_name'] = $product['name'];

        return $stock;
    }

    /**
     * Set the absolute stock quantity of a product.
     */
    public static function setStock(int $iblockId, $productIdentifier, float $quantity): array
    {
        if ($quantity < 0 || !is_finite($quantity)) {
            throw new SystemException('Quantity must be a non-negative number.');
        }

        $product = ProductResolver::resolve($iblockId, $productIdentifier);
        $before = self::readStock($product['id']);
        self::writeQuantity($product['id'], $quantity);

        ElementService::clearIblockTaggedCache($iblockId);

        $result = [
            'product_id' => $product['id'],
            'product_name' => $product['name'],
            'old_quantity' => $before['quantity'],
            'new_quantity' => $quantity,
            'message' => "Stock of '{$product['name']}' (#{$product['id']}) changed from {$before['quantity']} to {$quantity}.",
        ];
        if ($before['quantity'] !== null) {
            $result['undo'] = UndoService::make(
                [['action' => 'set_stock', 'params' => ['iblock_id' => $iblockId, 'product' => $product['id'], 'quantity' => (float)$before['quantity']]]],
                ["stock:{$product['id']}"]
            );
        }

        return $result;
    }
}
