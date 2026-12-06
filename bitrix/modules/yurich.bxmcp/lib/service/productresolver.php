<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlockElement;

/**
 * Finds a catalog product by ID, symbolic code, article number or exact name.
 */
class ProductResolver
{
    /**
     * Resolve a product inside an allowed infoblock.
     *
     * @param int $iblockId Infoblock the product belongs to
     * @param int|string $identifier ID, CODE, ARTNUMBER property value or exact NAME
     * @return array{id: int, name: string}
     * @throws SystemException When the infoblock is restricted, the product is missing or ambiguous
     */
    public static function resolve(int $iblockId, $identifier): array
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('Module iblock is not installed.');
        }

        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted.");
        }

        if (is_numeric($identifier) && (int)$identifier > 0) {
            $res = CIBlockElement::GetList(
                [],
                ['IBLOCK_ID' => $iblockId, '=ID' => (int)$identifier],
                false,
                ['nTopCount' => 1],
                ['ID', 'NAME']
            );
            if ($row = $res->Fetch()) {
                return ['id' => (int)$row['ID'], 'name' => (string)$row['NAME']];
            }
            throw new SystemException("Product '{$identifier}' not found in infoblock #{$iblockId}.");
        }

        $str = trim((string)$identifier);
        if ($str === '') {
            throw new SystemException('Product identifier is empty.');
        }

        $any = ['LOGIC' => 'OR', ['=CODE' => $str], ['=NAME' => $str]];
        if (!HiddenService::isHidden($iblockId, 'ARTNUMBER')) {
            $any[] = ['=PROPERTY_ARTNUMBER' => $str]; // appended: a "+" union would drop it on the numeric key 0
        }
        $res = CIBlockElement::GetList(
            ['ID' => 'ASC'],
            ['IBLOCK_ID' => $iblockId, $any],
            false,
            ['nTopCount' => 5],
            ['ID', 'NAME']
        );
        $matches = [];
        while ($row = $res->Fetch()) {
            $matches[] = $row;
        }
        if (count($matches) > 1) {
            $list = implode('; ', array_map(fn($m) => "#{$m['ID']} {$m['NAME']}", $matches));
            throw new SystemException("Several products match '{$str}': {$list}. Specify the product ID.");
        }
        if (!$matches) {
            // Nothing matched exactly: offer similar names instead of a dead end
            $similar = [];
            $likeRes = CIBlockElement::GetList(
                ['ID' => 'ASC'],
                ['IBLOCK_ID' => $iblockId, '%NAME' => $str],
                false,
                ['nTopCount' => 5],
                ['ID', 'NAME']
            );
            while ($row = $likeRes->Fetch()) {
                $similar[] = "#{$row['ID']} {$row['NAME']}";
            }
            $hint = $similar ? ' Similar products: ' . implode('; ', $similar) . '. Specify the product ID.' : '';
            throw new SystemException("Product '{$str}' not found in infoblock #{$iblockId}.{$hint}");
        }

        return ['id' => (int)$matches[0]['ID'], 'name' => (string)$matches[0]['NAME']];
    }
}
