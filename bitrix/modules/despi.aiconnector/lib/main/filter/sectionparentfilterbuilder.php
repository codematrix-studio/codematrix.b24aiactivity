<?php


namespace Despi\Aiconnector\Main\Filter;

use Bitrix\Main\Loader;

final class SectionParentFilterBuilder
{
    



    public function build(int $iblockId, array $sections): ?array
    {
        if ($iblockId <= 0 || $sections === []) {
            return null;
        }

        [$withSub, $withoutSub] = $this->partition($sections);

        if ($withSub === [] && $withoutSub === []) {
            return null;
        }

        Loader::includeModule('iblock');

        $collected = [];

        if ($withSub !== []) {
            foreach ($this->expandSubtreeIds($iblockId, $withSub) as $id) {
                $collected[$id] = true;
            }
        }

        if ($withoutSub !== []) {
            foreach ($this->fetchDirectChildrenIds($iblockId, $withoutSub) as $id) {
                $collected[$id] = true;
            }
        }

        if ($collected === []) {
            
            
            return ['ID' => [0]];
        }

        return ['ID' => array_keys($collected)];
    }

    



    private function partition(array $sections): array
    {
        $withSub = [];
        $withoutSub = [];
        foreach ($sections as $row) {
            if ($row['id'] <= 0) {
                continue;
            }
            if ($row['withSubsections']) {
                $withSub[$row['id']] = true;
            } else {
                $withoutSub[$row['id']] = true;
            }
        }
        return [array_keys($withSub), array_keys($withoutSub)];
    }

    






    private function expandSubtreeIds(int $iblockId, array $rootIds): array
    {
        if ($rootIds === []) {
            return [];
        }

        $margins = [];
        
        $rs = \CIBlockSection::GetList(
            [],
            [
                'IBLOCK_ID' => $iblockId,
                'ID' => $rootIds,
                'CHECK_PERMISSIONS' => 'N',
            ],
            false,
            ['ID', 'LEFT_MARGIN', 'RIGHT_MARGIN'],
        );
        
        $row = $rs->Fetch();
        while ($row !== false) {
            $margins[] = [
                'id' => (int)($row['ID'] ?? 0),
                'left' => (int)($row['LEFT_MARGIN'] ?? 0),
                'right' => (int)($row['RIGHT_MARGIN'] ?? 0),
            ];
            $row = $rs->Fetch();
        }

        if ($margins === []) {
            return [];
        }

        $collected = [];
        foreach ($margins as $margin) {
            if ($margin['id'] <= 0 || $margin['left'] <= 0 || $margin['right'] <= 0) {
                continue;
            }
            
            
            $children = \CIBlockSection::GetList(
                [],
                [
                    'IBLOCK_ID' => $iblockId,
                    '>=LEFT_MARGIN' => $margin['left'],
                    '<=RIGHT_MARGIN' => $margin['right'],
                    'CHECK_PERMISSIONS' => 'N',
                ],
                false,
                ['ID'],
            );
            
            $child = $children->Fetch();
            while ($child !== false) {
                $childId = (int)($child['ID'] ?? 0);
                if ($childId > 0) {
                    $collected[$childId] = true;
                }
                $child = $children->Fetch();
            }
        }

        return array_keys($collected);
    }

    






    private function fetchDirectChildrenIds(int $iblockId, array $parentIds): array
    {
        if ($parentIds === []) {
            return [];
        }

        $collected = [];
        
        $rs = \CIBlockSection::GetList(
            [],
            [
                'IBLOCK_ID' => $iblockId,
                'SECTION_ID' => $parentIds,
                'CHECK_PERMISSIONS' => 'N',
            ],
            false,
            ['ID'],
        );
        
        $row = $rs->Fetch();
        while ($row !== false) {
            $id = (int)($row['ID'] ?? 0);
            if ($id > 0) {
                $collected[$id] = true;
            }
            $row = $rs->Fetch();
        }

        return array_keys($collected);
    }
}
