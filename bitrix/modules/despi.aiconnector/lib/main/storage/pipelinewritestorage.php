<?php


namespace Despi\Aiconnector\Main\Storage;

use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\PipelineWriteStatus;
use Despi\Aiconnector\Main\Enum\TargetTextType;
use Despi\Aiconnector\Main\Enum\WriteMode;
use Despi\Aiconnector\Main\Storage\Orm\PipelineWriteTable;

class PipelineWriteStorage
{
    





    public function createApplied(
        int $profileId,
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        string $targetField,
        string $appliedValue,
        string $previousValue,
        WriteMode $effectiveWriteMode,
        int $sourcePipelineResultId,
        string $sourceStepCode = '',
        string $pipelineRunId = '',
        string $appliedBy = 'agent',
        TargetTextType $effectiveTextType = TargetTextType::Auto,
        ?string $previousTextType = null,
    ): int {
        if ($sourcePipelineResultId <= 0) {
            throw new \InvalidArgumentException(
                'sourcePipelineResultId is required and must be > 0'
            );
        }

        $now = new DateTime();
        $by = $appliedBy !== '' ? $appliedBy : 'agent';
        $addResult = PipelineWriteTable::add([
            'PROFILE_ID' => $profileId,
            'ENTITY_TYPE' => $entityType->value,
            'ENTITY_TYPE_ID' => $entityTypeId,
            'ENTITY_ID' => $entityId,
            'TARGET_FIELD' => $targetField,
            'PIPELINE_RUN_ID' => $pipelineRunId,
            'SOURCE_PIPELINE_RESULT_ID' => $sourcePipelineResultId,
            'SOURCE_STEP_CODE' => $sourceStepCode,
            'EFFECTIVE_WRITE_MODE' => $effectiveWriteMode->value,
            'EFFECTIVE_TEXT_TYPE' => $effectiveTextType->value,
            'PROPOSED_VALUE' => $appliedValue,
            'APPLIED_VALUE' => $appliedValue,
            'PREVIOUS_VALUE' => $previousValue,
            'PREVIOUS_TEXT_TYPE' => $previousTextType,
            'STATUS' => PipelineWriteStatus::Applied->value,
            'REJECT_REASON' => '',
            'CREATED_AT' => $now,
            'APPLIED_AT' => $now,
            'APPLIED_BY' => $by,
            'HISTORY' => [
                $this->makeHistoryEvent('applied', $now, $by, [
                    'source' => 'agent_auto',
                ]),
            ],
            'UPDATED_AT' => $now,
        ]);

        if (!$addResult->isSuccess()) {
            throw new \RuntimeException(
                'Failed to create applied pipeline write: ' . implode(', ', $addResult->getErrorMessages())
            );
        }

        return (int) $addResult->getId();
    }

    




    public function createPending(
        int $profileId,
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        string $targetField,
        string $proposedValue,
        WriteMode $effectiveWriteMode,
        int $sourcePipelineResultId,
        string $sourceStepCode = '',
        string $pipelineRunId = '',
        TargetTextType $effectiveTextType = TargetTextType::Auto,
    ): int {
        if ($sourcePipelineResultId <= 0) {
            throw new \InvalidArgumentException(
                'sourcePipelineResultId is required and must be > 0'
            );
        }

        $now = new DateTime();
        $addResult = PipelineWriteTable::add([
            'PROFILE_ID' => $profileId,
            'ENTITY_TYPE' => $entityType->value,
            'ENTITY_TYPE_ID' => $entityTypeId,
            'ENTITY_ID' => $entityId,
            'TARGET_FIELD' => $targetField,
            'PIPELINE_RUN_ID' => $pipelineRunId,
            'SOURCE_PIPELINE_RESULT_ID' => $sourcePipelineResultId,
            'SOURCE_STEP_CODE' => $sourceStepCode,
            'EFFECTIVE_WRITE_MODE' => $effectiveWriteMode->value,
            'EFFECTIVE_TEXT_TYPE' => $effectiveTextType->value,
            'PROPOSED_VALUE' => $proposedValue,
            'APPLIED_VALUE' => '',
            'PREVIOUS_VALUE' => '',
            'STATUS' => PipelineWriteStatus::PendingReview->value,
            'REJECT_REASON' => '',
            'APPLIED_BY' => '',
            'CREATED_AT' => $now,
            'HISTORY' => [
                $this->makeHistoryEvent('created', $now, 'agent', [
                    'source' => 'agent_auto',
                ]),
            ],
            'UPDATED_AT' => $now,
        ]);

        if (!$addResult->isSuccess()) {
            throw new \RuntimeException(
                'Failed to create pending pipeline write: ' . implode(', ', $addResult->getErrorMessages())
            );
        }

        return (int) $addResult->getId();
    }

    


    public function getById(int $id): ?array
    {
        $row = PipelineWriteTable::getById($id)->fetch();
        return is_array($row) ? $row : null;
    }

    







    public function markAcceptedCas(
        int $id,
        string $appliedValue,
        string $previousValue,
        string $appliedBy,
        bool $overridden = false,
        ?string $previousTextType = null,
    ): bool {
        $now = new DateTime();
        $by = $appliedBy !== '' ? $appliedBy : 'agent';

        $extra = [
            'APPLIED_VALUE' => $appliedValue,
            'PREVIOUS_VALUE' => $previousValue,
            'APPLIED_BY' => $by,
            'APPLIED_AT' => $now,
        ];
        if ($previousTextType !== null) {
            $extra['PREVIOUS_TEXT_TYPE'] = $previousTextType;
        }

        $applied = $this->transitionCas(
            $id,
            PipelineWriteStatus::PendingReview,
            PipelineWriteStatus::Applied,
            $extra,
        );

        if ($applied) {
            $this->appendHistoryEvent($id, $this->makeHistoryEvent('applied', $now, $by, [
                'source' => 'operator',
                'overridden' => $overridden,
            ]));
        }

        return $applied;
    }

    



    public function markRejectedCas(int $id, string $reason, string $rejectedBy): bool
    {
        $now = new DateTime();
        $by = $rejectedBy !== '' ? $rejectedBy : 'agent';

        $rejected = $this->transitionCas(
            $id,
            PipelineWriteStatus::PendingReview,
            PipelineWriteStatus::Rejected,
            [
                'REJECT_REASON' => $reason,
                'APPLIED_BY' => $by,
                'APPLIED_AT' => $now,
            ],
        );

        if ($rejected) {
            $this->appendHistoryEvent($id, $this->makeHistoryEvent('rejected', $now, $by, [
                'reason' => $reason,
            ]));
        }

        return $rejected;
    }

    







    public function markReappliedCas(
        int $id,
        string $appliedValue,
        string $appliedBy,
        bool $overridden = false,
        ?string $previousValue = null,
    ): bool {
        $now = new DateTime();
        $by = $appliedBy !== '' ? $appliedBy : 'operator';

        $extra = [
            'APPLIED_VALUE' => $appliedValue,
            'APPLIED_BY' => $by,
            'APPLIED_AT' => $now,
        ];
        if ($previousValue !== null) {
            
            $extra['PREVIOUS_VALUE'] = $previousValue;
        }

        $reapplied = $this->transitionCas(
            $id,
            PipelineWriteStatus::RolledBack,
            PipelineWriteStatus::Applied,
            $extra,
        );

        if ($reapplied) {
            $this->appendHistoryEvent($id, $this->makeHistoryEvent('reapplied', $now, $by, [
                'source' => 'operator',
                'overridden' => $overridden,
            ]));
        }

        return $reapplied;
    }

    




    public function markAppliedFromRejectedCas(
        int $id,
        string $appliedValue,
        string $previousValue,
        string $appliedBy,
    ): bool {
        $now = new DateTime();
        $by = $appliedBy !== '' ? $appliedBy : 'operator';

        $applied = $this->transitionCas(
            $id,
            PipelineWriteStatus::Rejected,
            PipelineWriteStatus::Applied,
            [
                'APPLIED_VALUE' => $appliedValue,
                'PREVIOUS_VALUE' => $previousValue,
                'APPLIED_BY' => $by,
                'APPLIED_AT' => $now,
            ],
        );

        if ($applied) {
            $this->appendHistoryEvent($id, $this->makeHistoryEvent('reapplied', $now, $by, [
                'source' => 'operator',
                'from' => PipelineWriteStatus::Rejected->value,
            ]));
        }

        return $applied;
    }

    






    public function getRejectedForField(
        int $profileId,
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        string $targetField,
    ): array {
        $rows = PipelineWriteTable::getList([
            'select' => ['ID', 'PROPOSED_VALUE'],
            'filter' => [
                '=PROFILE_ID' => $profileId,
                '=ENTITY_TYPE' => $entityType->value,
                '=ENTITY_TYPE_ID' => $entityTypeId,
                '=ENTITY_ID' => $entityId,
                '=TARGET_FIELD' => $targetField,
                '=STATUS' => PipelineWriteStatus::Rejected->value,
            ],
            'order' => ['APPLIED_AT' => 'DESC', 'ID' => 'DESC'],
        ]);

        $result = [];
        while ($row = $rows->fetch()) {
            $result[] = [
                'ID' => is_numeric($row['ID'] ?? null) ? (int) $row['ID'] : 0,
                'PROPOSED_VALUE' => is_string($row['PROPOSED_VALUE'] ?? null) ? $row['PROPOSED_VALUE'] : '',
            ];
        }

        return $result;
    }

    



    public function markRolledBack(int $id, string $rolledBackBy): bool
    {
        $now = new DateTime();
        $by = $rolledBackBy !== '' ? $rolledBackBy : 'agent';

        $rolled = $this->transitionCas(
            $id,
            PipelineWriteStatus::Applied,
            PipelineWriteStatus::RolledBack,
            [
                'APPLIED_BY' => $by,
                'APPLIED_AT' => $now,
            ],
        );

        if ($rolled) {
            $this->appendHistoryEvent($id, $this->makeHistoryEvent('rolled_back', $now, $by, []));
        }

        return $rolled;
    }

    




    public function getLastAppliedForField(EntityType $entityType, int $entityId, string $targetField): ?array
    {
        $row = PipelineWriteTable::getList([
            'filter' => [
                '=ENTITY_TYPE' => $entityType->value,
                '=ENTITY_ID' => $entityId,
                '=TARGET_FIELD' => $targetField,
                '=STATUS' => PipelineWriteStatus::Applied->value,
            ],
            'order' => ['ID' => 'DESC'],
            'limit' => 1,
        ])->fetch();

        return is_array($row) ? $row : null;
    }

    






    public function findBySourceResult(int $sourcePipelineResultId, string $targetField): ?array
    {
        if ($sourcePipelineResultId <= 0) {
            return null;
        }

        $row = PipelineWriteTable::getList([
            'filter' => [
                '=SOURCE_PIPELINE_RESULT_ID' => $sourcePipelineResultId,
                '=TARGET_FIELD' => $targetField,
            ],
            'select' => ['ID', 'STATUS'],
            'order' => ['ID' => 'DESC'],
            'limit' => 1,
        ])->fetch();

        return is_array($row) ? $row : null;
    }

    




    public function getList(array $filter, int $limit = 50, int $offset = 0, array $order = ['ID' => 'DESC']): array
    {
        $rows = PipelineWriteTable::getList([
            'filter' => $filter,
            'order' => $order,
            'limit' => $limit,
            'offset' => $offset,
        ])->fetchAll();

        return $this->formatRows(array_values($rows));
    }

    


    public function getCount(array $filter): int
    {
        return (int) PipelineWriteTable::getList([
            'filter' => $filter,
            'count_total' => true,
            'limit' => 0,
        ])->getCount();
    }

    



    public function deleteOlderThan(int $days, string $status = ''): int
    {
        $threshold = new DateTime();
        $threshold->add("-{$days} days");

        $filter = ['<CREATED_AT' => $threshold];
        if ($status !== '') {
            $filter['=STATUS'] = $status;
        }

        $rows = PipelineWriteTable::getList([
            'filter' => $filter,
            'select' => ['ID'],
        ])->fetchAll();

        $deleted = 0;
        foreach ($rows as $row) {
            $id = isset($row['ID']) && is_numeric($row['ID']) ? (int)$row['ID'] : 0;
            if ($id <= 0) {
                continue;
            }
            $result = PipelineWriteTable::delete($id);
            if ($result->isSuccess()) {
                $deleted++;
            }
        }

        return $deleted;
    }

    


    public function deleteByProfile(int $profileId): int
    {
        if ($profileId <= 0) {
            return 0;
        }

        $rows = PipelineWriteTable::getList([
            'filter' => ['=PROFILE_ID' => $profileId],
            'select' => ['ID'],
        ])->fetchAll();

        $deleted = 0;
        foreach ($rows as $row) {
            $id = isset($row['ID']) && is_numeric($row['ID']) ? (int)$row['ID'] : 0;
            if ($id <= 0) {
                continue;
            }
            $result = PipelineWriteTable::delete($id);
            if ($result->isSuccess()) {
                $deleted++;
            }
        }

        return $deleted;
    }

    


    private function transitionCas(
        int $id,
        PipelineWriteStatus $from,
        PipelineWriteStatus $to,
        array $extraFields,
    ): bool {
        $tableName = PipelineWriteTable::getTableName();
        
        $connection = \Bitrix\Main\Application::getConnection();
        $helper = $connection->getSqlHelper();

        $setParts = [
            $helper->quote('STATUS') . " = '" . $helper->forSql($to->value) . "'",
            $helper->quote('UPDATED_AT') . ' = ' . $helper->getCurrentDateTimeFunction(),
        ];

        foreach ($extraFields as $column => $value) {
            $quotedCol = $helper->quote((string) $column);
            if ($value instanceof DateTime) {
                $setParts[] = $quotedCol . " = '" . $helper->forSql($value->format('Y-m-d H:i:s')) . "'";
            } elseif (is_int($value)) {
                $setParts[] = $quotedCol . ' = ' . $value;
            } elseif (is_string($value)) {
                $setParts[] = $quotedCol . " = '" . $helper->forSql($value) . "'";
            } else {
                $setParts[] = $quotedCol . " = ''";
            }
        }

        $sql = 'UPDATE ' . $helper->quote($tableName)
            . ' SET ' . implode(', ', $setParts)
            . ' WHERE ' . $helper->quote('ID') . ' = ' . $id
            . " AND " . $helper->quote('STATUS') . " = '" . $helper->forSql($from->value) . "'";

        $connection->queryExecute($sql);
        $affected = $connection->getAffectedRowsCount();

        return $affected > 0;
    }

    



    private function formatRows(array $rows): array
    {
        foreach ($rows as &$row) {
            foreach (['CREATED_AT', 'UPDATED_AT', 'APPLIED_AT'] as $field) {
                if (isset($row[$field]) && $row[$field] instanceof DateTime) {
                    $row[$field] = $row[$field]->toString();
                }
            }
        }
        unset($row);

        return $rows;
    }

    





    private function makeHistoryEvent(string $event, DateTime $at, string $by, array $extra): array
    {
        $base = [
            'event' => $event,
            'at' => $at->format('Y-m-d H:i:s'),
            'by' => $by,
        ];
        return $extra === [] ? $base : array_merge($base, $extra);
    }

    








    private function appendHistoryEvent(int $id, array $event): void
    {
        $row = PipelineWriteTable::getList([
            'filter' => ['=ID' => $id],
            'select' => ['ID', 'HISTORY'],
            'limit' => 1,
        ])->fetch();

        if (!is_array($row)) {
            return;
        }

        $current = $row['HISTORY'] ?? null;
        $history = is_array($current) ? array_values($current) : [];
        $history[] = $event;

        PipelineWriteTable::update($id, ['HISTORY' => $history]);
    }
}
