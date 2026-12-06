<?php


namespace Despi\Aiconnector\Main\Iblock\Element;

use Bitrix\Main\Loader;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;

final class PropertyRegistry
{
    
    private static array $cache = [];

    


    public function getProperties(int $iblockId): array
    {
        if (isset(self::$cache[$iblockId])) {
            return self::$cache[$iblockId];
        }

        Loader::includeModule('iblock');

        
        $list = [];
        $rs = \CIBlockProperty::GetList(
            ['SORT' => 'ASC'],
            ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y'],
        );
        while ($row = $rs->Fetch()) {
            $list[] = $row;
        }

        self::$cache[$iblockId] = $list;
        return $list;
    }

    





    public function findByIdent(int $iblockId, string $ident): ?array
    {
        $clean = $ident;
        if (str_starts_with($clean, 'PROPERTY_')) {
            $clean = substr($clean, 9);
        }

        $byId = ctype_digit($clean) ? (int) $clean : 0;

        foreach ($this->getProperties($iblockId) as $prop) {
            if ($byId > 0 && ValueFormatter::asInt($prop['ID'] ?? null) === $byId) {
                return $prop;
            }
            if (ValueFormatter::asString($prop['CODE'] ?? null) === $clean) {
                return $prop;
            }
        }

        return null;
    }

    


    public function findById(int $iblockId, int $propertyId): ?array
    {
        foreach ($this->getProperties($iblockId) as $prop) {
            if (ValueFormatter::asInt($prop['ID'] ?? null) === $propertyId) {
                return $prop;
            }
        }
        return null;
    }

    


    public function reset(): void
    {
        self::$cache = [];
    }
}
