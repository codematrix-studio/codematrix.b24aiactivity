<?php



namespace Despi\Aiconnector\Main\App;

use Bitrix\Main\Loader;
use Despi\Aiconnector\Main\Enum\EntityType;




final class SourceSectionTree
{
    
    public const LIMIT = 2000;

    
    private const CHUNK_SIZE = 500;

    
    private bool $truncated = false;

    



    public function build(EntityType $entityType, int $iblockId, array $matchingIds): array
    {
        $this->truncated = false;
        if ($iblockId <= 0) {
            return [];
        }
        Loader::includeModule('iblock');

        $nodes = $this->loadSections($iblockId);
        if ($nodes === [] || $matchingIds === []) {
            return array_values($nodes);
        }

        $bindings = match ($entityType) {
            EntityType::IblockElement => $this->elementBindings($matchingIds),
            EntityType::IblockSection => $this->sectionBindings($nodes, $matchingIds),
            EntityType::HlblockElement => [],
        };

        foreach ($bindings as $sectionIds) {
            $counted = [];
            foreach ($sectionIds as $sectionId) {
                if (!isset($nodes[$sectionId])) {
                    continue;
                }
                $nodes[$sectionId]['COUNT']++;
                
                for ($id = $sectionId; $id > 0 && isset($nodes[$id]) && !isset($counted[$id]); $id = $nodes[$id]['PARENT_ID']) {
                    $counted[$id] = true;
                    $nodes[$id]['TOTAL']++;
                }
            }
        }

        return array_values($nodes);
    }

    



    public function isTruncated(): bool
    {
        return $this->truncated;
    }

    




    private function loadSections(int $iblockId): array
    {
        $nodes = [];
        
        $result = \CIBlockSection::GetList(
            ['LEFT_MARGIN' => 'ASC'],
            ['IBLOCK_ID' => $iblockId],
            false,
            ['ID', 'NAME', 'DEPTH_LEVEL', 'IBLOCK_SECTION_ID'],
            ['nTopCount' => self::LIMIT + 1],
        );
        while ($row = $result->Fetch()) {
            if (count($nodes) >= self::LIMIT) {
                $this->truncated = true;
                break;
            }
            $id = self::toInt($row['ID'] ?? null);
            if ($id <= 0) {
                continue;
            }
            $nodes[$id] = [
                'ID' => $id,
                'NAME' => is_scalar($row['NAME'] ?? null) ? (string)$row['NAME'] : '',
                'DEPTH' => max(1, self::toInt($row['DEPTH_LEVEL'] ?? null)),
                'PARENT_ID' => self::toInt($row['IBLOCK_SECTION_ID'] ?? null),
                'COUNT' => 0,
                'TOTAL' => 0,
            ];
        }
        return $nodes;
    }

    





    private function elementBindings(array $elementIds): array
    {
        $bindings = [];
        foreach (array_chunk($elementIds, self::CHUNK_SIZE) as $chunk) {
            
            $result = \CIBlockElement::GetElementGroups($chunk, true, ['ID', 'IBLOCK_ELEMENT_ID']);
            while ($row = $result->Fetch()) {
                $elementId = self::toInt($row['IBLOCK_ELEMENT_ID'] ?? null);
                $sectionId = self::toInt($row['ID'] ?? null);
                if ($elementId > 0 && $sectionId > 0) {
                    $bindings[$elementId][] = $sectionId;
                }
            }
        }
        return $bindings;
    }

    






    private function sectionBindings(array $nodes, array $sectionIds): array
    {
        $bindings = [];
        foreach ($sectionIds as $id) {
            $parentId = $nodes[$id]['PARENT_ID'] ?? 0;
            if ($parentId > 0) {
                $bindings[$id] = [$parentId];
            }
        }
        return $bindings;
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int)$value : 0;
    }
}
