<?php



namespace Despi\Aiconnector\Main\App;

use Bitrix\Main\Loader;
use Despi\Aiconnector\Main\Enum\EntityType;

final class ElementListNarrower
{
    
    public const CHUNK_SIZE = 500;

    



    public function narrow(
        EntityType $entityType,
        int $iblockId,
        array $ids,
        string $search,
        int $sectionId,
        bool $withSubsections = true,
    ): array {
        $search = trim($search);
        $sectionId = max(0, $sectionId);
        if ($ids === [] || ($search === '' && $sectionId === 0)) {
            return $ids;
        }

        $found = match ($entityType) {
            EntityType::IblockElement => $this->matchElements($iblockId, $ids, $search, $sectionId, $withSubsections),
            EntityType::IblockSection => $this->matchSections($iblockId, $ids, $search, $sectionId, $withSubsections),
            EntityType::HlblockElement => throw new \LogicException(
                "narrow() is not implemented for entity type '{$entityType->value}'"
            ),
        };

        return array_values(array_filter($ids, static fn (int $id): bool => isset($found[$id])));
    }

    



    private function matchElements(int $iblockId, array $ids, string $search, int $sectionId, bool $withSubsections): array
    {
        Loader::includeModule('iblock');

        $filter = ['IBLOCK_ID' => $iblockId];
        if ($search !== '') {
            $filter[] = $this->searchCondition($search);
        }
        if ($sectionId > 0) {
            $filter['SECTION_ID'] = $sectionId;
            $filter['INCLUDE_SUBSECTIONS'] = $withSubsections ? 'Y' : 'N';
            
            
            $filter['SECTION_SCOPE'] = 'IBLOCK';
        }

        $found = [];
        foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
            
            $result = \CIBlockElement::GetList([], $filter + ['ID' => $chunk], false, false, ['ID']);
            while ($row = $result->Fetch()) {
                $found[(int)($row['ID'] ?? 0)] = true;
            }
        }
        return $found;
    }

    



    private function matchSections(int $iblockId, array $ids, string $search, int $sectionId, bool $withSubsections): array
    {
        Loader::includeModule('iblock');

        
        $filter = ['IBLOCK_ID' => $iblockId];
        if ($sectionId > 0 && !$withSubsections) {
            
            $filter['SECTION_ID'] = $sectionId;
        } elseif ($sectionId > 0) {
            
            $parentResult = \CIBlockSection::GetList(
                [],
                ['IBLOCK_ID' => $iblockId, 'ID' => $sectionId],
                false,
                ['ID', 'LEFT_MARGIN', 'RIGHT_MARGIN'],
            );
            $parent = $parentResult->Fetch();
            if (!is_array($parent) || !is_numeric($parent['LEFT_MARGIN'] ?? null) || !is_numeric($parent['RIGHT_MARGIN'] ?? null)) {
                return [];
            }
            
            
            $filter['LEFT_MARGIN'] = (int)$parent['LEFT_MARGIN'] + 1;
            $filter['RIGHT_MARGIN'] = (int)$parent['RIGHT_MARGIN'] - 1;
        }

        $found = [];
        foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
            
            $result = \CIBlockSection::GetList([], $filter + ['ID' => $chunk], false, ['ID', 'NAME']);
            while ($row = $result->Fetch()) {
                $id = (int)($row['ID'] ?? 0);
                if ($search === '' || $this->nameMatches($id, (string)($row['NAME'] ?? ''), $search)) {
                    $found[$id] = true;
                }
            }
        }
        return $found;
    }

    
    private function nameMatches(int $id, string $name, string $search): bool
    {
        if (ctype_digit($search) && $id === (int)$search) {
            return true;
        }
        return mb_stripos($name, $search) !== false;
    }

    




    private function searchCondition(string $search): array
    {
        if (ctype_digit($search)) {
            return ['LOGIC' => 'OR', ['=ID' => (int)$search], ['%NAME' => $search]];
        }
        return ['%NAME' => $search];
    }
}
