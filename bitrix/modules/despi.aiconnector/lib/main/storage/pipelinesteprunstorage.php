<?php


namespace Despi\Aiconnector\Main\Storage;

use Bitrix\Main\Application;
use Bitrix\Main\DB\Connection;
use Bitrix\Main\DB\SqlHelper;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\Web\Json;
use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerTable;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\StepRunStatus;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Storage\Orm\PipelineStepRunTable;










































final class PipelineStepRunStorage
{
    
    public const RETENTION_DAYS = 7;

    



    private const JSON_OPTIONS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;

    
    private const TRANSITION_FIELDS = [
        'CONFIG_HASH' => 'string',
        'PIPELINE_STEP_CONFIG_ID' => 'int',
        'ATTEMPT' => 'int',
        'PROVIDER' => 'string',
        'MODEL' => 'string',
        'OPERATION_ID' => 'string',
        'OPERATION_DATA' => 'json',
        'SENT_AT' => 'datetime',
        'NEXT_POLL_AT' => 'datetime',
        'DEADLINE_AT' => 'datetime',
        'POLL_COUNT' => 'int',
        'RESPONSE_DATA' => 'json',
        'CANCEL_SENT_AT' => 'datetime',
        'PIPELINE_RESULT_ID' => 'nullable_int',
        'ERROR' => 'string',
        'ERROR_SCOPE' => 'string',
    ];

    





    public function createRun(
        int $profileId,
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        int $taskId,
        array $stepOrders,
    ): string {
        if ($stepOrders === []) {
            throw new \InvalidArgumentException(LangMsg::get('PIPELINE_STEP_RUN_STORAGE_EMPTY_STEPS'));
        }

        $runId = self::uuid4();
        $now = new DateTime();
        $connection = $this->connection();
        $connection->startTransaction();
        try {
            foreach ($stepOrders as $stepOrder) {
                $result = PipelineStepRunTable::add([
                    'PROFILE_ID' => $profileId,
                    'ENTITY_TYPE' => $entityType->value,
                    'ENTITY_TYPE_ID' => $entityTypeId,
                    'ENTITY_ID' => $entityId,
                    'TASK_ID' => $taskId,
                    'PIPELINE_RUN_ID' => $runId,
                    'STEP_ORDER' => $stepOrder,
                    'PIPELINE_STEP_CONFIG_ID' => 0,
                    'CONFIG_HASH' => '',
                    'STATUS' => StepRunStatus::Pending->value,
                    'ATTEMPT' => 1,
                    'PROVIDER' => '',
                    'MODEL' => '',
                    'OPERATION_ID' => '',
                    'POLL_COUNT' => 0,
                    'ERROR' => '',
                    'ERROR_SCOPE' => '',
                    'CREATED_AT' => $now,
                    'UPDATED_AT' => $now,
                ]);
                if (!$result->isSuccess()) {
                    throw new \RuntimeException(LangMsg::get('PIPELINE_STEP_RUN_STORAGE_CREATE_FAILED', [
                        '#STEP_ORDER#' => $stepOrder,
                        '#RUN_ID#' => $runId,
                        '#ERROR#' => implode(', ', $result->getErrorMessages()),
                    ]));
                }
            }
            $connection->commitTransaction();
        } catch (\Throwable $e) {
            $connection->rollbackTransaction();
            throw $e;
        }

        return $runId;
    }

    





    public function findRunByTask(int $taskId): ?array
    {
        if ($taskId <= 0) {
            return null;
        }

        $last = PipelineStepRunTable::getList([
            'select' => ['PIPELINE_RUN_ID'],
            'filter' => ['=TASK_ID' => $taskId],
            'order' => ['ID' => 'DESC'],
            'limit' => 1,
        ])->fetch();
        $runId = is_array($last) && is_string($last['PIPELINE_RUN_ID'] ?? null) ? $last['PIPELINE_RUN_ID'] : '';
        if ($runId === '') {
            return null;
        }

        return ['runId' => $runId, 'steps' => $this->findRunById($runId)];
    }

    





    public function findRunById(string $runId): array
    {
        if ($runId === '') {
            return [];
        }

        $steps = [];
        foreach ($this->fetchRows([
            'filter' => ['=PIPELINE_RUN_ID' => $runId],
            'order' => ['STEP_ORDER' => 'ASC', 'ID' => 'ASC'],
        ]) as $row) {
            $steps[$row['STEP_ORDER']] = $row;
        }

        return $steps;
    }

    


    public function getById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return $this->fetchRows(['filter' => ['=ID' => $id], 'limit' => 1])[0] ?? null;
    }

    











    public function transition(int $id, StepRunStatus|array $from, StepRunStatus $to, array $fields = []): bool
    {
        $fromList = $from instanceof StepRunStatus ? [$from] : $from;
        if ($fromList === []) {
            throw new \InvalidArgumentException(LangMsg::get('PIPELINE_STEP_RUN_STORAGE_EMPTY_FROM', ['#ID#' => $id]));
        }

        $connection = $this->connection();
        $helper = $connection->getSqlHelper();
        $set = [
            $helper->quote('STATUS') . ' = ' . $this->quoteString($helper, $to->value),
            $helper->quote('UPDATED_AT') . ' = ' . $helper->convertToDbDateTime(new DateTime()),
        ];
        foreach ($fields as $column => $value) {
            $column = (string)$column;
            $valueSql = $this->transitionValueSql($helper, $column, $value);
            $set[] = $helper->quote($column) . ' = ' . $valueSql;
        }

        $connection->queryExecute(
            'UPDATE ' . $helper->quote(PipelineStepRunTable::getTableName())
            . ' SET ' . implode(', ', $set)
            . ' WHERE ' . $helper->quote('ID') . ' = ' . $id
            . ' AND ' . $helper->quote('STATUS') . ' IN (' . $this->statusListSql($helper, $fromList) . ')'
        );
        if ($connection->getAffectedRowsCount() > 0) {
            return true;
        }

        
        
        
        if (in_array($to, $fromList, true)) {
            $row = $this->getById($id);

            return $row !== null && $row['STATUS'] === $to->value;
        }

        return false;
    }

    



    public function markCancelSent(int $id): bool
    {
        $connection = $this->connection();
        $helper = $connection->getSqlHelper();
        $now = $helper->convertToDbDateTime(new DateTime());

        $connection->queryExecute(
            'UPDATE ' . $helper->quote(PipelineStepRunTable::getTableName())
            . ' SET ' . $helper->quote('CANCEL_SENT_AT') . ' = ' . $now
            . ', ' . $helper->quote('UPDATED_AT') . ' = ' . $now
            . ' WHERE ' . $helper->quote('ID') . ' = ' . $id
            . ' AND ' . $helper->quote('STATUS') . ' = ' . $this->quoteString($helper, StepRunStatus::Cancelled->value)
            . ' AND ' . $helper->quote('CANCEL_SENT_AT') . ' IS NULL'
        );

        return $connection->getAffectedRowsCount() > 0;
    }

    




    public function findLiveOperation(string $runId, int $stepOrder): ?array
    {
        return $this->fetchRows([
            'filter' => [
                '=PIPELINE_RUN_ID' => $runId,
                '=STEP_ORDER' => $stepOrder,
                '=STATUS' => StepRunStatus::Sent->value,
            ],
            'limit' => 1,
        ])[0] ?? null;
    }

    




    public function findActiveForEntity(int $profileId, EntityType $entityType, int $entityTypeId, int $entityId): array
    {
        return $this->fetchRows([
            'filter' => [
                '=PROFILE_ID' => $profileId,
                '=ENTITY_TYPE' => $entityType->value,
                '=ENTITY_TYPE_ID' => $entityTypeId,
                '=ENTITY_ID' => $entityId,
                '@STATUS' => self::statusValues(StepRunStatus::active()),
            ],
            'order' => ['ID' => 'ASC'],
        ]);
    }

    





    public function selectDueForPoll(int $profileId, DateTime $now, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        return $this->fetchRows([
            'filter' => [
                '=PROFILE_ID' => $profileId,
                '=STATUS' => StepRunStatus::Sent->value,
                '<=NEXT_POLL_AT' => $now,
            ],
            'order' => ['NEXT_POLL_AT' => 'ASC', 'ID' => 'ASC'],
            'limit' => $limit,
        ]);
    }

    





    public function selectCancelPending(int $profileId, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        return $this->fetchRows([
            'filter' => [
                '=PROFILE_ID' => $profileId,
                '=STATUS' => StepRunStatus::Cancelled->value,
                '!=OPERATION_ID' => '',
                '=CANCEL_SENT_AT' => null,
            ],
            'order' => ['ID' => 'ASC'],
            'limit' => $limit,
        ]);
    }

    








    public function selectOrphanRuns(int $profileId, string $lineId, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        $connection = $this->connection();
        $helper = $connection->getSqlHelper();
        $run = static fn (string $column): string => 'r.' . $helper->quote($column);
        $task = static fn (string $column): string => 't.' . $helper->quote($column);
        $liveStatuses = $this->quoteString($helper, TaskerItem::STATUS_PENDING)
            . ', ' . $this->quoteString($helper, TaskerItem::STATUS_PROCESSING);

        $result = $connection->query(
            'SELECT ' . $run('PIPELINE_RUN_ID') . ' AS RUN_ID, MAX(' . $run('TASK_ID') . ') AS TASK_ID'
            . ' FROM ' . $helper->quote(PipelineStepRunTable::getTableName()) . ' r'
            . ' LEFT JOIN ' . $helper->quote(TaskerTable::getTableName()) . ' t'
            . ' ON ' . $task('ID') . ' = ' . $run('TASK_ID')
            . ' AND ' . $task('LINE_ID') . ' = ' . $this->quoteString($helper, $lineId)
            . ' AND ' . $task('STATUS') . ' IN (' . $liveStatuses . ')'
            . ' WHERE ' . $run('PROFILE_ID') . ' = ' . $profileId
            . ' AND ' . $run('STATUS') . ' IN (' . $this->statusListSql($helper, StepRunStatus::active()) . ')'
            . ' AND ' . $task('ID') . ' IS NULL'
            . ' GROUP BY ' . $run('PIPELINE_RUN_ID')
            . ' ORDER BY MIN(' . $run('ID') . ')'
            . ' LIMIT ' . $limit
        );

        $runs = [];
        while ($row = $result->fetch()) {
            $runId = self::toString($row['RUN_ID'] ?? null);
            if ($runId !== '') {
                $runs[] = ['runId' => $runId, 'taskId' => self::toInt($row['TASK_ID'] ?? null)];
            }
        }

        return $runs;
    }

    
    public function nextPollAt(string $runId): ?DateTime
    {
        $row = PipelineStepRunTable::getList([
            'select' => ['NEXT_POLL_AT'],
            'filter' => [
                '=PIPELINE_RUN_ID' => $runId,
                '=STATUS' => StepRunStatus::Sent->value,
                '!=NEXT_POLL_AT' => null,
            ],
            'order' => ['NEXT_POLL_AT' => 'ASC'],
            'limit' => 1,
        ])->fetch();

        return is_array($row) && ($row['NEXT_POLL_AT'] ?? null) instanceof DateTime ? $row['NEXT_POLL_AT'] : null;
    }

    



    public function cancelActive(PipelineStepRunFilter $filter, string $reason): int
    {
        $connection = $this->connection();
        $helper = $connection->getSqlHelper();

        $where = $this->filterSql($helper, $filter);
        $where[] = $helper->quote('STATUS') . ' IN (' . $this->statusListSql($helper, StepRunStatus::active()) . ')';

        $connection->queryExecute(
            'UPDATE ' . $helper->quote(PipelineStepRunTable::getTableName())
            . ' SET ' . $helper->quote('STATUS') . ' = ' . $this->quoteString($helper, StepRunStatus::Cancelled->value)
            . ', ' . $helper->quote('ERROR') . ' = ' . $this->quoteString($helper, $reason)
            . ', ' . $helper->quote('UPDATED_AT') . ' = ' . $helper->convertToDbDateTime(new DateTime())
            . ' WHERE ' . implode(' AND ', $where)
        );

        return $connection->getAffectedRowsCount();
    }

    
    public function deleteForProfile(int $profileId): int
    {
        $connection = $this->connection();
        $helper = $connection->getSqlHelper();

        $connection->queryExecute(
            'DELETE FROM ' . $helper->quote(PipelineStepRunTable::getTableName())
            . ' WHERE ' . $helper->quote('PROFILE_ID') . ' = ' . $profileId
        );

        return $connection->getAffectedRowsCount();
    }

    




    public function cleanupFinished(?DateTime $olderThan = null, int $limit = 500): int
    {
        if ($limit <= 0) {
            return 0;
        }
        if ($olderThan === null) {
            $olderThan = (new DateTime())->add('-' . self::RETENTION_DAYS . ' days');
        }

        $connection = $this->connection();
        $helper = $connection->getSqlHelper();
        $table = $helper->quote(PipelineStepRunTable::getTableName());
        $runColumn = $helper->quote('PIPELINE_RUN_ID');
        $statusColumn = $helper->quote('STATUS');

        $result = $connection->query(
            'SELECT ' . $runColumn . ' AS RUN_ID FROM ' . $table
            . ' GROUP BY ' . $runColumn
            . ' HAVING SUM(CASE WHEN ' . $statusColumn . ' IN ('
            . $this->statusListSql($helper, StepRunStatus::active()) . ') THEN 1 ELSE 0 END) = 0'
            . ' AND MAX(' . $helper->quote('UPDATED_AT') . ') < ' . $helper->convertToDbDateTime($olderThan)
            . ' ORDER BY MIN(' . $helper->quote('ID') . ')'
            . ' LIMIT ' . $limit
        );
        $runIds = [];
        while ($row = $result->fetch()) {
            if (is_string($row['RUN_ID'] ?? null) && $row['RUN_ID'] !== '') {
                $runIds[] = $this->quoteString($helper, $row['RUN_ID']);
            }
        }
        if ($runIds === []) {
            return 0;
        }

        
        $connection->queryExecute(
            'DELETE FROM ' . $table
            . ' WHERE ' . $runColumn . ' IN (' . implode(', ', $runIds) . ')'
            . ' AND ' . $statusColumn . ' IN (' . $this->statusListSql($helper, StepRunStatus::terminal()) . ')'
        );

        return $connection->getAffectedRowsCount();
    }

    



    private function fetchRows(array $params): array
    {
        $params['select'] = ['*'];
        $result = PipelineStepRunTable::getList($params);

        $rows = [];
        while ($row = $result->fetch()) {
            $rows[] = $this->normalizeRow($row);
        }

        return $rows;
    }

    



    private function normalizeRow(array $row): array
    {
        return [
            'ID' => self::toInt($row['ID'] ?? null),
            'PROFILE_ID' => self::toInt($row['PROFILE_ID'] ?? null),
            'ENTITY_TYPE' => self::toString($row['ENTITY_TYPE'] ?? null),
            'ENTITY_TYPE_ID' => self::toInt($row['ENTITY_TYPE_ID'] ?? null),
            'ENTITY_ID' => self::toInt($row['ENTITY_ID'] ?? null),
            'TASK_ID' => self::toInt($row['TASK_ID'] ?? null),
            'PIPELINE_RUN_ID' => self::toString($row['PIPELINE_RUN_ID'] ?? null),
            'STEP_ORDER' => self::toInt($row['STEP_ORDER'] ?? null),
            'PIPELINE_STEP_CONFIG_ID' => self::toInt($row['PIPELINE_STEP_CONFIG_ID'] ?? null),
            'CONFIG_HASH' => self::toString($row['CONFIG_HASH'] ?? null),
            'STATUS' => self::toString($row['STATUS'] ?? null),
            'ATTEMPT' => self::toInt($row['ATTEMPT'] ?? null),
            'PROVIDER' => self::toString($row['PROVIDER'] ?? null),
            'MODEL' => self::toString($row['MODEL'] ?? null),
            'OPERATION_ID' => self::toString($row['OPERATION_ID'] ?? null),
            'OPERATION_DATA' => self::decodeJson($row['OPERATION_DATA'] ?? null),
            'SENT_AT' => self::toDate($row['SENT_AT'] ?? null),
            'NEXT_POLL_AT' => self::toDate($row['NEXT_POLL_AT'] ?? null),
            'DEADLINE_AT' => self::toDate($row['DEADLINE_AT'] ?? null),
            'POLL_COUNT' => self::toInt($row['POLL_COUNT'] ?? null),
            'RESPONSE_DATA' => self::decodeJson($row['RESPONSE_DATA'] ?? null),
            'CANCEL_SENT_AT' => self::toDate($row['CANCEL_SENT_AT'] ?? null),
            'PIPELINE_RESULT_ID' => is_numeric($row['PIPELINE_RESULT_ID'] ?? null) ? (int)$row['PIPELINE_RESULT_ID'] : null,
            'ERROR' => self::toString($row['ERROR'] ?? null),
            'ERROR_SCOPE' => self::toString($row['ERROR_SCOPE'] ?? null),
            'CREATED_AT' => self::toDate($row['CREATED_AT'] ?? null),
            'UPDATED_AT' => self::toDate($row['UPDATED_AT'] ?? null),
        ];
    }

    


    private function transitionValueSql(SqlHelper $helper, string $column, mixed $value): string
    {
        $type = self::TRANSITION_FIELDS[$column] ?? null;
        if ($type === null) {
            throw new \InvalidArgumentException(LangMsg::get('PIPELINE_STEP_RUN_STORAGE_UNKNOWN_FIELD', [
                '#FIELD#' => $column,
            ]));
        }

        switch ($type) {
            case 'int':
                if (is_int($value)) {
                    return (string)$value;
                }
                break;
            case 'nullable_int':
                if ($value === null) {
                    return 'NULL';
                }
                if (is_int($value)) {
                    return (string)$value;
                }
                break;
            case 'string':
                if (is_string($value)) {
                    return $this->quoteString($helper, $value);
                }
                break;
            case 'datetime':
                if ($value === null) {
                    return 'NULL';
                }
                if ($value instanceof DateTime) {
                    return $helper->convertToDbDateTime($value);
                }
                break;
            case 'json':
                if ($value === null) {
                    return 'NULL';
                }
                if (is_array($value)) {
                    $json = Json::encode($value, self::JSON_OPTIONS);
                    if (is_string($json)) {
                        return $this->quoteString($helper, $json);
                    }
                }
                break;
        }

        throw new \InvalidArgumentException(LangMsg::get('PIPELINE_STEP_RUN_STORAGE_INVALID_VALUE', [
            '#FIELD#' => $column,
            '#EXPECTED#' => $type,
        ]));
    }

    




    private function filterSql(SqlHelper $helper, PipelineStepRunFilter $filter): array
    {
        $where = [];
        if ($filter->runId !== null) {
            $where[] = $helper->quote('PIPELINE_RUN_ID') . ' = ' . $this->quoteString($helper, $filter->runId);
        }
        if ($filter->taskId !== null) {
            $where[] = $helper->quote('TASK_ID') . ' = ' . $filter->taskId;
        }
        if ($filter->profileId !== null) {
            $where[] = $helper->quote('PROFILE_ID') . ' = ' . $filter->profileId;
        }
        if ($filter->entityType !== null) {
            $where[] = $helper->quote('ENTITY_TYPE') . ' = ' . $this->quoteString($helper, $filter->entityType->value);
        }
        if ($filter->entityTypeId !== null) {
            $where[] = $helper->quote('ENTITY_TYPE_ID') . ' = ' . $filter->entityTypeId;
        }
        if ($filter->entityId !== null) {
            $where[] = $helper->quote('ENTITY_ID') . ' = ' . $filter->entityId;
        }

        return $where;
    }

    


    private function statusListSql(SqlHelper $helper, array $statuses): string
    {
        return implode(', ', array_map(
            fn (StepRunStatus $status): string => $this->quoteString($helper, $status->value),
            $statuses
        ));
    }

    



    private static function statusValues(array $statuses): array
    {
        return array_map(static fn (StepRunStatus $status): string => $status->value, $statuses);
    }

    private function quoteString(SqlHelper $helper, string $value): string
    {
        return "'" . $helper->forSql($value) . "'";
    }

    private function connection(): Connection
    {
        $connection = Application::getConnection();
        if (!$connection instanceof Connection) {
            throw new \RuntimeException(LangMsg::get('PIPELINE_STEP_RUN_STORAGE_NO_CONNECTION', [
                '#CLASS#' => get_class($connection),
            ]));
        }

        return $connection;
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int)$value : 0;
    }

    private static function toString(mixed $value): string
    {
        return is_scalar($value) ? (string)$value : '';
    }

    private static function toDate(mixed $value): ?DateTime
    {
        return $value instanceof DateTime ? $value : null;
    }

    


    private static function decodeJson(mixed $value): ?array
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        try {
            $decoded = Json::decode($value);
        } catch (\Throwable) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    private static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
