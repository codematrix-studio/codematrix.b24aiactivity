<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use WD\AI\Bitrix\Catalog;
use WD\AI\Command\CommandException;
use WD\AI\Localization\Loc;

/**
 * Resolves the offer-to-product link property.
 */
final class OfferParent
{
	private function __construct()
	{
	}

	/**
	 * Return the property code that links an offer to its parent product.
	 *
	 * @throws CommandException
	 */
	public static function resolvePropertyCode(int $offerIblockId, int $parentId): string
	{
		$catalog = Catalog::getCatalog($offerIblockId);
		$productIblockId = (int)($catalog['PRODUCT_IBLOCK_ID'] ?? 0);
		$propertyId = (int)($catalog['SKU_PROPERTY_ID'] ?? 0);

		if ($productIblockId <= 0 || $propertyId <= 0) {
			throw new CommandException(self::loc('ERROR_NOT_OFFER'));
		}

		$parent = IblockData::getElement($parentId);

		if ($parent === null || (int)($parent['IBLOCK_ID'] ?? 0) !== $productIblockId) {
			throw new CommandException(self::loc('ERROR_PARENT', ['#ID#' => $parentId]));
		}

		$property = PropertyValues::findPropertyById($offerIblockId, $propertyId);

		return (string)($property['CODE'] ?? '');
	}

	/**
	 * @param array<string, mixed>|null $replace
	 */
	private static function loc(string $key, ?array $replace = null): string
	{
		return (string)Loc::getMessage($key, $replace, class: self::class);
	}
}
