<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Bitrix\Main\Loader;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Pipeline\PipelineStepsParser;
use Despi\Aiconnector\Main\Iblock\DataSourceService;
use Despi\Aiconnector\Main\App\ElementListNarrower;
use Despi\Aiconnector\Main\App\ElementStatusCounter;
use Despi\Aiconnector\Main\App\SourceSectionTree;
use Despi\Aiconnector\Main\App\EntityRunProgress;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Storage\EntityOverviewStorage;
use Despi\Aiconnector\Main\Storage\EntityRunStateReader;






class ElementActions
{
    public const ACTION_MAP = [
        'getFilteredElements' => [
            'params' => [
                'profileId' => 'int',
                'limit' => 'int',
                'offset' => 'int',
            ],
        ],
        'getFilteredElementsWithStatus' => [
            'params' => [
                'profileId' => 'int',
                'limit' => 'int',
                'offset' => 'int',
                'queueStatus' => 'string',
                'search' => 'string',
                'sectionId' => 'int',
                'withSubsections' => 'int',
                'idsOnly' => 'int',
            ],
        ],
        'getSourceSections' => [
            'params' => [
                'profileId' => 'int',
            ],
        ],
        'getEntityRunProgress' => [
            'params' => [
                'profileId' => 'int',
                'entityId' => 'int',
            ],
        ],
    ];


    









    public function getFilteredElements(int $limit = 20, int $offset = 0): array
    {
        $limit = max(1, $limit);
        $offset = max(0, $offset);

        $service = new DataSourceService();
        $entityType = $service->resolveEntityType();
        $iblockId = $service->resolveEntitySourceId();
        $total = $service->countMatching();
        $ids = $service->getMatchingIds($limit, $offset);

        $items = $ids === [] ? [] : $this->loadSlim($entityType, $iblockId, $ids);

        return [
            'items' => $items,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    

















































    public function getFilteredElementsWithStatus(
        int $limit = 20,
        int $offset = 0,
        string $queueStatus = '',
        string $search = '',
        int $sectionId = 0,
        int $withSubsections = 1,
        int $idsOnly = 0,
    ): array {
        $limit = max(1, $limit);
        $offset = max(0, $offset);

        try {
            $counter = new ElementStatusCounter();
            
            ElementStatusCounter::resolveAllowedTaskStatuses($queueStatus);
            $profileId = ProfileManager::getInstance()->getProfileId();

            $service = new DataSourceService();
            $entityType = $service->resolveEntityType();
            $iblockId = $service->resolveEntitySourceId();
            $allIds = (new ElementListNarrower())->narrow(
                $entityType,
                $iblockId,
                $service->getMatchingIds(),
                $search,
                $sectionId,
                $withSubsections !== 0,
            );

            if ($allIds === []) {
                return [
                    'success' => true,
                    'items' => [],
                    'total' => 0,
                    'counts' => ElementStatusCounter::emptyCounts(),
                    'limit' => $limit,
                    'offset' => $offset,
                    'queueStatus' => $queueStatus,
                ];
            }

            $aggregates = (new EntityOverviewStorage())->aggregateForEntities(
                $profileId,
                $entityType,
                $allIds,
            );

            $runStates = (new EntityRunStateReader())->statesByEntities($profileId, $entityType, $iblockId, $allIds);

            $filteredIds = $counter->filterIds($allIds, $aggregates, $queueStatus, $runStates);
            $total = count($filteredIds);
            $counts = $counter->count($allIds, $aggregates, $runStates);

            if ($idsOnly !== 0) {
                return [
                    'success' => true,
                    'items' => [],
                    'ids' => $filteredIds,
                    'total' => $total,
                    'counts' => $counts,
                    'limit' => $limit,
                    'offset' => $offset,
                    'queueStatus' => $queueStatus,
                ];
            }

            $pageIds = array_slice($filteredIds, $offset, $limit);
            if ($pageIds === []) {
                return [
                    'success' => true,
                    'items' => [],
                    'total' => $total,
                    'counts' => $counts,
                    'limit' => $limit,
                    'offset' => $offset,
                    'queueStatus' => $queueStatus,
                ];
            }

            $slim = $this->loadSlim($entityType, $iblockId, $pageIds);
            $steps = (new EntityRunStateReader())->stepsProgressByEntities(
                $profileId,
                $entityType,
                $iblockId,
                $pageIds,
            );

            
            $slimById = [];
            foreach ($slim as $row) {
                $slimById[$row['ID']] = [
                    'NAME' => $row['NAME'],
                    'PATH_TO_SECTION' => $row['PATH_TO_SECTION'],
                ];
            }

            $items = [];
            foreach ($pageIds as $id) {
                if (!isset($slimById[$id])) {
                    continue;
                }
                $aggregate = $aggregates[$id] ?? [
                    'pipelineCount' => 0,
                    'writeCount' => 0,
                    'pendingReviewCount' => 0,
                    'appliedCount' => 0,
                    'taskCount' => 0,
                    'lastActivityAt' => '',
                    'lastTaskStatus' => '',
                    'lastAttempt' => 0,
                ];
                $items[] = [
                    'ID' => $id,
                    'NAME' => $slimById[$id]['NAME'],
                    'PATH_TO_SECTION' => $slimById[$id]['PATH_TO_SECTION'],
                    'queueStatus' => ElementStatusCounter::resolveQueueStatus(
                        $aggregate['lastTaskStatus'],
                        $runStates[$id] ?? null,
                    ),
                    'attempt' => $aggregate['lastAttempt'],
                    'pipelineResults' => $aggregate['pipelineCount'],
                    'pendingReview' => $aggregate['pendingReviewCount'],
                    'applied' => $aggregate['appliedCount'],
                    'lastActivityAt' => $aggregate['lastActivityAt'],
                    'stepsDone' => $steps[$id]['done'] ?? 0,
                    'stepsTotal' => $steps[$id]['total'] ?? 0,
                ];
            }

            return [
                'success' => true,
                'items' => $items,
                'total' => $total,
                'counts' => $counts,
                'limit' => $limit,
                'offset' => $offset,
                'queueStatus' => $queueStatus,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'items' => [],
                'total' => 0,
                'counts' => ElementStatusCounter::emptyCounts(),
                'limit' => $limit,
                'offset' => $offset,
                'queueStatus' => $queueStatus,
                'error' => LangMsg::get('ELEMENT_ACTIONS_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    








    public function getSourceSections(): array
    {
        try {
            $service = new DataSourceService();
            $matchingIds = $service->getMatchingIds();
            $tree = new SourceSectionTree();
            $items = $tree->build(
                $service->resolveEntityType(),
                $service->resolveEntitySourceId(),
                $matchingIds,
            );

            return [
                'success' => true,
                'items' => $items,
                'total' => count($matchingIds),
                'truncated' => $tree->isTruncated(),
                'limit' => SourceSectionTree::LIMIT,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'items' => [],
                'total' => 0,
                'error' => LangMsg::get('ELEMENT_ACTIONS_FATAL_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    







    public function getEntityRunProgress(int $entityId = 0): array
    {
        if ($entityId <= 0) {
            return [
                'success' => false,
                'run' => null,
                'error' => LangMsg::get('ELEMENT_ACTIONS_INVALID_ENTITY_ID'),
            ];
        }

        try {
            $profileId = ProfileManager::getInstance()->getProfileId();
            $service = new DataSourceService();

            $run = (new EntityRunStateReader())->latestRunForEntity(
                $profileId,
                $service->resolveEntityType(),
                $service->resolveEntitySourceId(),
                $entityId,
            );

            return [
                'success' => true,
                'run' => (new EntityRunProgress())->build(
                    $run,
                    $run === null ? [] : PipelineStepsParser::parseWithRaw(),
                ),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'run' => null,
                'error' => LangMsg::get('ELEMENT_ACTIONS_RUN_PROGRESS_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ]),
            ];
        }
    }

    









    private function loadSlim(EntityType $entityType, int $iblockId, array $ids): array
    {
        return match ($entityType) {
            EntityType::IblockElement => $this->loadSlimElements($iblockId, $ids),
            EntityType::IblockSection => $this->loadSlimSections($iblockId, $ids),
            EntityType::HlblockElement => throw new \LogicException(
                "loadSlim() is not implemented for entity type '{$entityType->value}'"
            ),
        };
    }

    



    private function loadSlimElements(int $iblockId, array $ids): array
    {
        Loader::includeModule('iblock');

        
        $rowsById = [];
        
        $sectionIdSet = [];

        
        $result = \CIBlockElement::GetList(
            [],
            ['IBLOCK_ID' => $iblockId, 'ID' => $ids],
            false,
            false,
            ['ID', 'NAME', 'IBLOCK_SECTION_ID'],
        );
        while ($row = $result->Fetch()) {
            $id = (int)($row['ID'] ?? 0);
            if ($id === 0) {
                continue;
            }
            $sectionId = (int)($row['IBLOCK_SECTION_ID'] ?? 0);
            $rowsById[$id] = [
                'NAME' => (string)($row['NAME'] ?? ''),
                'SECTION_ID' => $sectionId,
            ];
            if ($sectionId > 0) {
                $sectionIdSet[$sectionId] = true;
            }
        }

        $sectionPaths = $this->buildSectionPathsForSections(array_keys($sectionIdSet));

        $items = [];
        foreach ($ids as $id) {
            if (!isset($rowsById[$id])) {
                continue;
            }
            $row = $rowsById[$id];
            $items[] = [
                'ID' => $id,
                'NAME' => $row['NAME'],
                'PATH_TO_SECTION' => $sectionPaths[$row['SECTION_ID']] ?? '',
            ];
        }
        return $items;
    }

    







    private function loadSlimSections(int $iblockId, array $ids): array
    {
        Loader::includeModule('iblock');

        
        $rowsById = [];
        
        $parentIdSet = [];

        
        $rs = \CIBlockSection::GetList(
            [],
            ['IBLOCK_ID' => $iblockId, 'ID' => $ids],
            false,
            ['ID', 'NAME', 'IBLOCK_SECTION_ID'],
        );
        while ($row = $rs->Fetch()) {
            $id = (int)($row['ID'] ?? 0);
            if ($id === 0) {
                continue;
            }
            $parentId = (int)($row['IBLOCK_SECTION_ID'] ?? 0);
            $rowsById[$id] = [
                'NAME' => (string)($row['NAME'] ?? ''),
                'PARENT_ID' => $parentId,
            ];
            if ($parentId > 0) {
                $parentIdSet[$parentId] = true;
            }
        }

        $parentPaths = $this->buildSectionPathsForSections(array_keys($parentIdSet));

        $items = [];
        foreach ($ids as $id) {
            if (!isset($rowsById[$id])) {
                continue;
            }
            $row = $rowsById[$id];
            $items[] = [
                'ID' => $id,
                'NAME' => $row['NAME'],
                'PATH_TO_SECTION' => $parentPaths[$row['PARENT_ID']] ?? '',
            ];
        }
        return $items;
    }

    






    private function buildSectionPathsForSections(array $sectionIds): array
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
                $names[] = (string)($row['NAME'] ?? '');
            }
            $paths[$sectionId] = implode('/', $names);
        }
        return $paths;
    }
}
