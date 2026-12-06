<?php


namespace Despi\Aiconnector\Main\Storage;

use Bitrix\Main\ORM\Fields\ExpressionField;
use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\PipelineWriteStatus;
use Despi\Aiconnector\Main\Storage\Orm\PipelineResultTable;
use Despi\Aiconnector\Main\Storage\Orm\PipelineWriteTable;

class EntityOverviewStorage
{
    























    public function aggregateForEntities(
        int $profileId,
        EntityType $entityType,
        array $entityIds,
    ): array {
        $entityIds = $this->normalizeEntityIds($entityIds);
        if ($entityIds === []) {
            return [];
        }

        $out = [];
        foreach ($this->aggregateEntities($profileId, $entityType, $entityIds) as $row) {
            $out[$row['entityId']] = [
                'pipelineCount' => $row['pipelineCount'],
                'writeCount' => $row['writeCount'],
                'pendingReviewCount' => $row['pendingReviewCount'],
                'appliedCount' => $row['appliedCount'],
                'taskCount' => $row['taskCount'],
                'lastActivityAt' => $row['lastActivityAt'],
                'lastTaskStatus' => $row['lastTaskStatus'],
                'lastAttempt' => $row['lastAttempt'],
            ];
        }
        return $out;
    }

    







    public function lastStatusByEntities(int $profileId, EntityType $entityType, array $entityIds): array
    {
        $entityIds = $this->normalizeEntityIds($entityIds);
        if ($entityIds === []) {
            return [];
        }

        $latest = GenerationQueueReader::forProfile($profileId)->latestByEntities($entityIds);
        $states = (new EntityStateStorage())->byEntities($profileId, $entityType, $entityIds);

        $out = [];
        foreach ($entityIds as $entityId) {
            $merged = self::mergeStatus($latest[$entityId] ?? null, $states[$entityId] ?? null);
            if ($merged !== null) {
                $out[$entityId] = $merged;
            }
        }
        return $out;
    }

    










    public static function mergeStatus(?array $queue, ?array $state): ?array
    {
        if ($queue !== null && ($state === null || $queue['id'] >= $state['taskId'])) {
            return [
                'status' => $queue['status'],
                'attempt' => $queue['attempt'],
                'isLocked' => $queue['isLocked'],
            ];
        }
        if ($state === null) {
            return null;
        }

        return [
            'status' => $state['status'] === EntityStateStorage::STATUS_FAILED
                ? TaskerItem::STATUS_FAILED
                : TaskerItem::STATUS_COMPLETED,
            'attempt' => $state['attempt'],
            'isLocked' => false,
        ];
    }

    















    private function aggregateEntities(
        int $profileId,
        EntityType $entityType,
        array $entityIds,
    ): array {
        $baseFilter = [
            '=PROFILE_ID' => $profileId,
            '=ENTITY_TYPE' => $entityType->value,
            '=ENTITY_ID' => $entityIds,
        ];

        $pipelineRows = $this->aggregatePipelineResults($baseFilter);
        $writeBuckets = $this->aggregateWrites($baseFilter);
        $queue = GenerationQueueReader::forProfile($profileId);
        $taskerStats = $queue->taskStatsByEntities($entityIds);
        $latest = $queue->latestByEntities($entityIds);
        $states = (new EntityStateStorage())->byEntities($profileId, $entityType, $entityIds);

        $entityIdSet = [];
        foreach ($pipelineRows as $item) {
            $entityIdSet[$item[0]] = true;
        }
        foreach ($writeBuckets['total'] as $entityId => $_) {
            $entityIdSet[$entityId] = true;
        }
        foreach ($taskerStats as $entityId => $_) {
            $entityIdSet[$entityId] = true;
        }
        foreach ($states as $entityId => $_) {
            $entityIdSet[$entityId] = true;
        }

        $pipelineMap = $this->indexAggregate($pipelineRows);

        $out = [];
        foreach (array_keys($entityIdSet) as $entityId) {
            [$pipelineCount, $pipelineTs] = $pipelineMap[$entityId] ?? [0, ''];
            [$writeCount, $writeTs] = $writeBuckets['total'][$entityId] ?? [0, ''];
            $pendingReviewCount = $writeBuckets['pending'][$entityId] ?? 0;
            $appliedCount = $writeBuckets['applied'][$entityId] ?? 0;
            $stats = $taskerStats[$entityId] ?? ['taskCount' => 0, 'activeCount' => 0, 'lastCreatedAt' => ''];
            $state = $states[$entityId] ?? null;
            $merged = self::mergeStatus($latest[$entityId] ?? null, $state);

            
            
            $taskCount = $state !== null
                ? max($state['runCount'], 0) + $stats['activeCount']
                : $stats['taskCount'];

            $lastActivity = '';
            foreach ([$pipelineTs, $writeTs, $stats['lastCreatedAt'], $state['finishedAt'] ?? ''] as $ts) {
                $lastActivity = $this->maxTimestamp($lastActivity, $ts);
            }

            $out[] = [
                'entityId' => $entityId,
                'pipelineCount' => $pipelineCount,
                'writeCount' => $writeCount,
                'pendingReviewCount' => $pendingReviewCount,
                'appliedCount' => $appliedCount,
                'taskCount' => $taskCount,
                'lastActivityAt' => $lastActivity,
                'lastTaskStatus' => $merged['status'] ?? '',
                'lastAttempt' => $merged['attempt'] ?? 0,
            ];
        }

        return $out;
    }

    



    private function indexAggregate(array $rows): array
    {
        $out = [];
        foreach ($rows as [$entityId, $count, $ts]) {
            $out[$entityId] = [$count, $ts];
        }
        return $out;
    }

    







    private function aggregatePipelineResults(array $filter): array
    {
        $rows = PipelineResultTable::getList([
            'select' => ['ENTITY_ID', 'SUCCESS_CNT', 'LAST_AT'],
            'filter' => $filter,
            'group' => ['ENTITY_ID'],
            'runtime' => [
                new ExpressionField(
                    'SUCCESS_CNT',
                    "SUM(CASE WHEN %s IS NULL OR %s = '' THEN 1 ELSE 0 END)",
                    ['ERROR', 'ERROR']
                ),
                new ExpressionField('LAST_AT', 'MAX(%s)', ['CREATED_AT']),
            ],
        ])->fetchAll();

        $out = [];
        foreach ($rows as $row) {
            $entityId = isset($row['ENTITY_ID']) && is_numeric($row['ENTITY_ID']) ? (int)$row['ENTITY_ID'] : 0;
            if ($entityId <= 0) {
                continue;
            }
            $count = isset($row['SUCCESS_CNT']) && is_numeric($row['SUCCESS_CNT']) ? (int)$row['SUCCESS_CNT'] : 0;
            $lastAt = $this->stringifyDate($row['LAST_AT'] ?? null);
            $out[] = [$entityId, $count, $lastAt];
        }
        return $out;
    }

    











    private function aggregateWrites(array $filter): array
    {
        $rows = PipelineWriteTable::getList([
            'select' => ['ENTITY_ID', 'STATUS', 'CNT', 'LAST_AT'],
            'filter' => $filter,
            'group' => ['ENTITY_ID', 'STATUS'],
            'runtime' => [
                new ExpressionField('CNT', 'COUNT(*)'),
                new ExpressionField('LAST_AT', 'MAX(%s)', ['CREATED_AT']),
            ],
        ])->fetchAll();

        $pendingReviewStatus = PipelineWriteStatus::PendingReview->value;
        $appliedStatus = PipelineWriteStatus::Applied->value;

        $total = [];
        $pending = [];
        $applied = [];

        foreach ($rows as $row) {
            $entityId = isset($row['ENTITY_ID']) && is_numeric($row['ENTITY_ID']) ? (int)$row['ENTITY_ID'] : 0;
            if ($entityId <= 0) {
                continue;
            }
            $count = isset($row['CNT']) && is_numeric($row['CNT']) ? (int)$row['CNT'] : 0;
            $lastAt = $this->stringifyDate($row['LAST_AT'] ?? null);
            $status = isset($row['STATUS']) && is_string($row['STATUS']) ? $row['STATUS'] : '';

            [$prevCount, $prevTs] = $total[$entityId] ?? [0, ''];
            $total[$entityId] = [$prevCount + $count, $this->maxTimestamp($prevTs, $lastAt)];

            if ($status === $pendingReviewStatus) {
                $pending[$entityId] = ($pending[$entityId] ?? 0) + $count;
            } elseif ($status === $appliedStatus) {
                $applied[$entityId] = ($applied[$entityId] ?? 0) + $count;
            }
        }

        return [
            'total' => $total,
            'pending' => $pending,
            'applied' => $applied,
        ];
    }

    


    private function normalizeEntityIds(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $id) {
            if (is_numeric($id) && (int)$id > 0) {
                $out[] = (int)$id;
            }
        }
        return $out;
    }

    private function maxTimestamp(string $a, string $b): string
    {
        if ($a === '') {
            return $b;
        }
        if ($b === '') {
            return $a;
        }
        return strcmp($a, $b) >= 0 ? $a : $b;
    }

    private function stringifyDate(mixed $value): string
    {
        if ($value instanceof DateTime) {
            return $value->format('Y-m-d H:i:s');
        }
        if ($value instanceof \Bitrix\Main\Type\Date) {
            return $value->format('Y-m-d H:i:s');
        }
        if (is_string($value)) {
            return $value;
        }
        return '';
    }
}
