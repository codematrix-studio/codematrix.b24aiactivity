<?php


namespace Despi\Aiconnector\Main\Filter;

use Bitrix\Main\Loader;

final class SectionFilterBuilder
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

        if ($withSub === []) {
            return ['SECTION_ID' => $this->compactIdValue($withoutSub)];
        }

        if ($withoutSub === []) {
            return [
                'SECTION_ID' => $this->compactIdValue($withSub),
                'INCLUDE_SUBSECTIONS' => 'Y',
            ];
        }

        $expandedFromSub = $this->expandSubsectionIds($iblockId, $withSub);
        $merged = array_values(array_unique(array_merge($expandedFromSub, $withoutSub)));

        return ['SECTION_ID' => $merged];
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

    



    private function compactIdValue(array $ids): int|array
    {
        return count($ids) === 1 ? $ids[0] : $ids;
    }

    



    private function expandSubsectionIds(int $iblockId, array $rootIds): array
    {
        if ($rootIds === []) {
            return [];
        }

        Loader::includeModule('iblock');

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
                'left' => (int)($row['LEFT_MARGIN'] ?? 0),
                'right' => (int)($row['RIGHT_MARGIN'] ?? 0),
            ];
            $row = $rs->Fetch();
        }

        $collected = array_fill_keys($rootIds, true);
        foreach ($margins as $margin) {
            if ($margin['left'] <= 0 || $margin['right'] <= 0) {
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
                $collected[(int)$child['ID']] = true;
                $child = $children->Fetch();
            }
        }

        return array_keys($collected);
    }
}
