<?php


namespace Despi\Aiconnector\Main\Storage;

use Bitrix\Main\Application;
use Bitrix\Main\DB\Connection;
use Bitrix\Main\DB\SqlQueryException;
use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Storage\Orm\EntityStateTable;









final class EntityStateStorage
{
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    
    private const CHUNK_SIZE = 500;

    









    public function recordFinal(
        int $profileId,
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        int $taskId,
        string $status,
        int $attempt,
        string $error,
        DateTime $at,
    ): void {
        $status = self::normalizeStatus($status);

        if ($this->updateIfNotOlder($profileId, $entityType, $entityTypeId, $entityId, $taskId, $status, $attempt, $error, $at)) {
            return;
        }
        if ($this->exists($profileId, $entityType, $entityId)) {
            
            return;
        }

        try {
            $this->insert($profileId, $entityType, $entityTypeId, $entityId, $taskId, $status, $attempt, $error, $at, 1);
        } catch (SqlQueryException $e) {
            
            if (!$this->exists($profileId, $entityType, $entityId)) {
                throw $e;
            }
            $this->updateIfNotOlder($profileId, $entityType, $entityTypeId, $entityId, $taskId, $status, $attempt, $error, $at);
        }
    }

    






    public function byEntities(int $profileId, EntityType $entityType, array $entityIds): array
    {
        $out = [];
        foreach (array_chunk(self::normalizeIds($entityIds), self::CHUNK_SIZE) as $chunk) {
            $rows = EntityStateTable::getList([
                'select' => ['ENTITY_ID', 'LAST_STATUS', 'LAST_TASK_ID', 'LAST_ATTEMPT', 'LAST_ERROR', 'RUN_COUNT', 'FINISHED_AT'],
                'filter' => [
                    '=PROFILE_ID' => $profileId,
                    '=ENTITY_TYPE' => $entityType->value,
                    '@ENTITY_ID' => $chunk,
                ],
            ]);

            while ($row = $rows->fetch()) {
                $entityId = is_numeric($row['ENTITY_ID'] ?? null) ? (int)$row['ENTITY_ID'] : 0;
                if ($entityId <= 0) {
                    continue;
                }
                $finishedAt = $row['FINISHED_AT'] ?? null;
                $out[$entityId] = [
                    'status' => is_string($row['LAST_STATUS'] ?? null) ? $row['LAST_STATUS'] : '',
                    'taskId' => is_numeric($row['LAST_TASK_ID'] ?? null) ? (int)$row['LAST_TASK_ID'] : 0,
                    'attempt' => is_numeric($row['LAST_ATTEMPT'] ?? null) ? (int)$row['LAST_ATTEMPT'] : 0,
                    'error' => is_string($row['LAST_ERROR'] ?? null) ? $row['LAST_ERROR'] : '',
                    'runCount' => is_numeric($row['RUN_COUNT'] ?? null) ? (int)$row['RUN_COUNT'] : 0,
                    'finishedAt' => $finishedAt instanceof DateTime ? $finishedAt->format('Y-m-d H:i:s') : '',
                ];
            }
        }

        return $out;
    }

    


    public function deleteForEntity(EntityType $entityType, int $entityTypeId, int $entityId): int
    {
        $rows = EntityStateTable::getList([
            'select' => ['ID'],
            'filter' => [
                '=ENTITY_TYPE' => $entityType->value,
                '=ENTITY_TYPE_ID' => $entityTypeId,
                '=ENTITY_ID' => $entityId,
            ],
        ]);

        $deleted = 0;
        while ($row = $rows->fetch()) {
            $id = is_numeric($row['ID'] ?? null) ? (int)$row['ID'] : 0;
            if ($id > 0 && EntityStateTable::delete($id)->isSuccess()) {
                $deleted++;
            }
        }

        return $deleted;
    }

    






    public function backfillFromQueue(int $profileId, EntityType $entityType, int $entityTypeId): int
    {
        $candidates = [];
        foreach (GenerationQueueReader::forProfile($profileId)->latestTerminalByLine() as $entityId => $task) {
            if ($task['entityMissing']
                || $task['entityType'] !== $entityType->value
                || $task['entityTypeId'] !== $entityTypeId
            ) {
                continue;
            }
            $candidates[$entityId] = $task;
        }
        if ($candidates === []) {
            return 0;
        }

        $existing = $this->byEntities($profileId, $entityType, array_keys($candidates));
        $inserted = 0;
        foreach ($candidates as $entityId => $task) {
            if (isset($existing[$entityId])) {
                continue;
            }
            $status = $task['status'] === TaskerItem::STATUS_FAILED ? self::STATUS_FAILED : self::STATUS_COMPLETED;
            try {
                $this->insert(
                    $profileId,
                    $entityType,
                    $entityTypeId,
                    $entityId,
                    $task['id'],
                    $status,
                    $task['attempt'],
                    $status === self::STATUS_FAILED ? $task['lastError'] : '',
                    $task['finishedAt'] ?? new DateTime(),
                    max(1, $task['terminalCount'])
                );
                $inserted++;
            } catch (SqlQueryException) {
                
            }
        }

        return $inserted;
    }

    




    private function updateIfNotOlder(
        int $profileId,
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        int $taskId,
        string $status,
        int $attempt,
        string $error,
        DateTime $at,
    ): bool {
        $connection = Application::getConnection();
        if (!$connection instanceof Connection) {
            throw new \RuntimeException(LangMsg::get('ENTITY_STATE_STORAGE_RECORD_FAILED', [
                '#ENTITY_ID#' => $entityId,
                '#PROFILE_ID#' => $profileId,
                '#TASK_ID#' => $taskId,
                '#ERROR#' => get_class($connection),
            ]));
        }
        $helper = $connection->getSqlHelper();
        $q = static fn (string $name): string => $helper->quote($name);

        $sql = 'UPDATE ' . $q(EntityStateTable::getTableName()) . ' SET '
            . $q('RUN_COUNT') . ' = ' . $q('RUN_COUNT') . ' + CASE WHEN ' . $q('LAST_TASK_ID') . ' < ' . $taskId . ' THEN 1 ELSE 0 END, '
            . $q('ENTITY_TYPE_ID') . ' = ' . $entityTypeId . ', '
            . $q('LAST_STATUS') . " = '" . $helper->forSql($status) . "', "
            . $q('LAST_ATTEMPT') . ' = ' . $attempt . ', '
            . $q('LAST_ERROR') . " = '" . $helper->forSql($error) . "', "
            . $q('FINISHED_AT') . ' = ' . $helper->convertToDbDateTime($at) . ', '
            . $q('LAST_TASK_ID') . ' = ' . $taskId
            . ' WHERE ' . $q('PROFILE_ID') . ' = ' . $profileId
            . ' AND ' . $q('ENTITY_TYPE') . " = '" . $helper->forSql($entityType->value) . "'"
            . ' AND ' . $q('ENTITY_ID') . ' = ' . $entityId
            . ' AND ' . $q('LAST_TASK_ID') . ' <= ' . $taskId;

        $connection->queryExecute($sql);

        return $connection->getAffectedRowsCount() > 0;
    }

    private function exists(int $profileId, EntityType $entityType, int $entityId): bool
    {
        return is_array(EntityStateTable::getList([
            'select' => ['ID'],
            'filter' => [
                '=PROFILE_ID' => $profileId,
                '=ENTITY_TYPE' => $entityType->value,
                '=ENTITY_ID' => $entityId,
            ],
            'limit' => 1,
        ])->fetch());
    }

    


    private function insert(
        int $profileId,
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        int $taskId,
        string $status,
        int $attempt,
        string $error,
        DateTime $at,
        int $runCount,
    ): void {
        $result = EntityStateTable::add([
            'PROFILE_ID' => $profileId,
            'ENTITY_TYPE' => $entityType->value,
            'ENTITY_TYPE_ID' => $entityTypeId,
            'ENTITY_ID' => $entityId,
            'LAST_STATUS' => $status,
            'LAST_TASK_ID' => $taskId,
            'LAST_ATTEMPT' => $attempt,
            'LAST_ERROR' => $error,
            'RUN_COUNT' => $runCount,
            'FINISHED_AT' => $at,
        ]);

        if (!$result->isSuccess()) {
            throw new \RuntimeException(LangMsg::get('ENTITY_STATE_STORAGE_RECORD_FAILED', [
                '#ENTITY_ID#' => $entityId,
                '#PROFILE_ID#' => $profileId,
                '#TASK_ID#' => $taskId,
                '#ERROR#' => implode('; ', $result->getErrorMessages()),
            ]));
        }
    }

    private static function normalizeStatus(string $status): string
    {
        $normalized = strtolower(trim($status));
        if ($normalized !== self::STATUS_COMPLETED && $normalized !== self::STATUS_FAILED) {
            throw new \InvalidArgumentException(LangMsg::get('ENTITY_STATE_STORAGE_INVALID_STATUS', [
                '#STATUS#' => $status,
            ]));
        }
        return $normalized;
    }

    



    private static function normalizeIds(array $entityIds): array
    {
        $out = [];
        foreach ($entityIds as $id) {
            if (is_numeric($id) && (int)$id > 0) {
                $out[(int)$id] = (int)$id;
            }
        }
        return array_values($out);
    }
}
