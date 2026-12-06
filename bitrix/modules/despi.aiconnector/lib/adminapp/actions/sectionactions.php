<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Bitrix\Main\Loader;
use Despi\Aiconnector\Main\Iblock\DataSourceService;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class SectionActions
{
    public const ACTION_MAP = [
        'getSections' => [
            'params' => [
                'iblockId' => 'int',
                'sectionId' => 'int',
            ]
        ],
        'getFilteredSections' => [
            'params' => [
                'profileId' => 'int',
                'limit' => 'int',
                'offset' => 'int',
            ],
        ],
    ];

    





    public function getSections(int $iblockId, int $sectionId = 0): array
    {
        Loader::includeModule('iblock');

        $filter = [
            'IBLOCK_ID' => $iblockId,
            'SECTION_ID' => $sectionId === 0 ? false : $sectionId,
        ];

        
        $rs = \CIBlockSection::GetList(
            ['SORT' => 'ASC', 'NAME' => 'ASC'],
            $filter,
            true,
            ['ID', 'NAME', 'CODE', 'SORT', 'DEPTH_LEVEL', 'ACTIVE'],
        );

        $sectionIds = [];
        $rows = [];

        
        $row = $rs->Fetch();
        while ($row !== false) {
            $sectionIds[] = self::toInt($row['ID']);
            $rows[] = $row;
            $row = $rs->Fetch();
        }

        $childMap = $this->getChildSectionExistence($iblockId, $sectionIds);

        $items = [];
        foreach ($rows as $row) {
            $id = self::toInt($row['ID']);
            $items[] = [
                'id' => $id,
                'name' => self::toString($row['NAME']),
                'code' => self::toString($row['CODE'] ?? ''),
                'sort' => self::toInt($row['SORT']),
                'elementCount' => self::toInt($row['ELEMENT_CNT'] ?? 0),
                'hasChildren' => $childMap[$id] ?? false,
                'depthLevel' => self::toInt($row['DEPTH_LEVEL']),
                'active' => $row['ACTIVE'] === 'Y',
            ];
        }

        return ['items' => $items];
    }

    













    public function getFilteredSections(int $limit = 20, int $offset = 0): array
    {
        $limit = max(1, $limit);
        $offset = max(0, $offset);

        try {
            $service = new DataSourceService();
            $iblockId = $service->resolveEntitySourceId();
            $total = $service->countMatching();
            $ids = $service->getMatchingIds($limit, $offset);

            $items = $ids === [] ? [] : $this->loadSlim($iblockId, $ids);

            return [
                'success' => true,
                'items' => $items,
                'total' => $total,
                'limit' => $limit,
                'offset' => $offset,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'items' => [],
                'total' => 0,
                'limit' => $limit,
                'offset' => $offset,
                'error' => LangMsg::get('SECTION_ACTIONS_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    





    private function getChildSectionExistence(int $iblockId, array $sectionIds): array
    {
        if ($sectionIds === []) {
            return [];
        }

        $result = array_fill_keys($sectionIds, false);

        
        $rs = \CIBlockSection::GetList(
            [],
            [
                'IBLOCK_ID' => $iblockId,
                'SECTION_ID' => $sectionIds,
            ],
            false,
            ['ID', 'IBLOCK_SECTION_ID'],
        );

        
        $row = $rs->Fetch();
        while ($row !== false) {
            $parentId = self::toInt($row['IBLOCK_SECTION_ID']);
            if (isset($result[$parentId])) {
                $result[$parentId] = true;
            }
            $row = $rs->Fetch();
        }

        return $result;
    }

    



    private function loadSlim(int $iblockId, array $ids): array
    {
        Loader::includeModule('iblock');

        
        $nameById = [];
        
        $rs = \CIBlockSection::GetList(
            [],
            ['IBLOCK_ID' => $iblockId, 'ID' => $ids],
            false,
            ['ID', 'NAME'],
        );
        while ($row = $rs->Fetch()) {
            $id = self::toInt($row['ID'] ?? 0);
            if ($id > 0) {
                $nameById[$id] = self::toString($row['NAME'] ?? '');
            }
        }

        $paths = $this->buildSectionPaths($ids);

        $items = [];
        foreach ($ids as $id) {
            if (!isset($nameById[$id])) {
                continue;
            }
            $items[] = [
                'ID' => $id,
                'NAME' => $nameById[$id],
                'PATH' => $paths[$id] ?? '',
            ];
        }
        return $items;
    }

    



    private function buildSectionPaths(array $sectionIds): array
    {
        if ($sectionIds === []) {
            return [];
        }
        Loader::includeModule('iblock');

        $paths = [];
        foreach ($sectionIds as $sectionId) {
            if ($sectionId <= 0) {
                continue;
            }
            $names = [];
            
            $nav = \CIBlockSection::GetNavChain(0, $sectionId, ['NAME']);
            while ($row = $nav->Fetch()) {
                $names[] = self::toString($row['NAME'] ?? '');
            }
            $paths[$sectionId] = implode('/', $names);
        }
        return $paths;
    }

    



    private static function toInt(mixed $value): int
    {
        return is_scalar($value) ? (int)$value : 0;
    }

    



    private static function toString(mixed $value): string
    {
        return is_scalar($value) ? (string)$value : '';
    }
}
