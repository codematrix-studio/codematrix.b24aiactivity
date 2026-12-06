<?php


namespace Despi\Aiconnector\Main\Iblock\Section;

use Despi\Aiconnector\Core\Services\System\UfLoaderService;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;

final class UserFieldRegistry
{
    
    private static array $cache = [];

    


    public function getUserFields(int $iblockId): array
    {
        if (isset(self::$cache[$iblockId])) {
            return self::$cache[$iblockId];
        }

        $entityId = 'IBLOCK_' . $iblockId . '_SECTION';
        $fields = UfLoaderService::getUserFields('iblock', $entityId);

        self::$cache[$iblockId] = $fields;
        return $fields;
    }

    




    public function findByIdent(int $iblockId, string $ident): ?array
    {
        $fields = $this->getUserFields($iblockId);

        $byId = ctype_digit($ident) ? (int) $ident : 0;

        $candidates = [$ident];
        if (!str_starts_with($ident, 'UF_')) {
            $candidates[] = 'UF_' . $ident;
        }

        foreach ($fields as $name => $field) {
            if ($byId > 0 && ValueFormatter::asInt($field['ID'] ?? null) === $byId) {
                return $field;
            }
            if (in_array($name, $candidates, true)) {
                return $field;
            }
        }

        return null;
    }

    


    public function findById(int $iblockId, int $userFieldId): ?array
    {
        foreach ($this->getUserFields($iblockId) as $field) {
            if (ValueFormatter::asInt($field['ID'] ?? null) === $userFieldId) {
                return $field;
            }
        }
        return null;
    }

    public function reset(): void
    {
        self::$cache = [];
    }
}
