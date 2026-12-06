<?php


namespace Despi\Aiconnector\Main\Storage;

use Bitrix\Main\ORM\Fields\ExpressionField;
use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Main\Enum\EntityRunState;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\StepRunStatus;
use Despi\Aiconnector\Main\Storage\Orm\PipelineStepRunTable;














final class EntityRunStateReader
{
    
    public const CHUNK_SIZE = 500;

    








    public function statesByEntities(int $profileId, EntityType $type, int $entityTypeId, array $entityIds): array
    {
        $ids = array_values(array_unique(array_filter($entityIds, static fn (int $id): bool => $id > 0)));
        if ($profileId <= 0 || $ids === []) {
            return [];
        }

        $activeValues = array_map(static fn (StepRunStatus $status): string => $status->value, StepRunStatus::active());

        
        $statusesByEntity = [];
        foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
            $statusesByEntity += $this->lastRunActiveStatuses($profileId, $type, $entityTypeId, $chunk, $activeValues);
        }

        $states = [];
        foreach ($statusesByEntity as $entityId => $statuses) {
            $state = EntityRunState::fromActiveStatuses($statuses);
            if ($state !== null) {
                $states[$entityId] = $state;
            }
        }

        return $states;
    }

    







    private function lastRunActiveStatuses(int $profileId, EntityType $type, int $entityTypeId, array $chunk, array $activeValues): array
    {
        $activeByEntity = $this->activeStatusesByRun($profileId, $type, $entityTypeId, $chunk, $activeValues);
        if ($activeByEntity === []) {
            return [];
        }

        $statusesByEntity = [];
        $lastRuns = $this->lastRunsByEntities($profileId, $type, $entityTypeId, array_keys($activeByEntity));
        foreach ($lastRuns as $runId => $entityId) {
            $statuses = $activeByEntity[$entityId][$runId] ?? [];
            if ($statuses !== []) {
                $statusesByEntity[$entityId] = $statuses;
            }
        }

        return $statusesByEntity;
    }

    






    private function activeStatusesByRun(int $profileId, EntityType $type, int $entityTypeId, array $chunk, array $activeValues): array
    {
        $activeByEntity = [];
        $result = PipelineStepRunTable::getList([
            'select' => ['ENTITY_ID', 'PIPELINE_RUN_ID', 'STATUS'],
            'filter' => [
                '=PROFILE_ID' => $profileId,
                '=ENTITY_TYPE' => $type->value,
                '=ENTITY_TYPE_ID' => $entityTypeId,
                '@ENTITY_ID' => $chunk,
                '@STATUS' => $activeValues,
            ],
            'group' => ['ENTITY_ID', 'PIPELINE_RUN_ID', 'STATUS'],
        ]);
        while ($row = $result->fetch()) {
            $entityId = self::toInt($row['ENTITY_ID'] ?? null);
            $runId = is_string($row['PIPELINE_RUN_ID'] ?? null) ? $row['PIPELINE_RUN_ID'] : '';
            $status = StepRunStatus::tryFrom(is_string($row['STATUS'] ?? null) ? $row['STATUS'] : '');
            if ($entityId <= 0 || $runId === '' || $status === null) {
                continue;
            }
            $activeByEntity[$entityId][$runId][] = $status;
        }

        return $activeByEntity;
    }

    





    public function latestRunForEntity(int $profileId, EntityType $type, int $entityTypeId, int $entityId): ?array
    {
        if ($profileId <= 0 || $entityId <= 0) {
            return null;
        }

        $last = PipelineStepRunTable::getList([
            'select' => ['PIPELINE_RUN_ID', 'TASK_ID'],
            'filter' => [
                '=PROFILE_ID' => $profileId,
                '=ENTITY_TYPE' => $type->value,
                '=ENTITY_TYPE_ID' => $entityTypeId,
                '=ENTITY_ID' => $entityId,
            ],
            'order' => ['ID' => 'DESC'],
            'limit' => 1,
        ])->fetch();
        if (!is_array($last)) {
            return null;
        }
        $runId = is_string($last['PIPELINE_RUN_ID'] ?? null) ? $last['PIPELINE_RUN_ID'] : '';
        if ($runId === '') {
            return null;
        }
        $taskId = is_numeric($last['TASK_ID'] ?? null) ? (int)$last['TASK_ID'] : 0;

        $steps = [];
        $result = PipelineStepRunTable::getList([
            'select' => ['ID', 'STEP_ORDER', 'STATUS', 'ATTEMPT', 'SENT_AT', 'NEXT_POLL_AT', 'DEADLINE_AT', 'ERROR'],
            'filter' => ['=PIPELINE_RUN_ID' => $runId],
            'order' => ['STEP_ORDER' => 'ASC', 'ID' => 'ASC'],
        ]);
        while ($row = $result->fetch()) {
            $step = self::normalizeStep($row);
            $steps[$step['STEP_ORDER']] = $step;
        }
        ksort($steps);

        return ['runId' => $runId, 'taskId' => $taskId, 'steps' => $steps];
    }

    








    public function stepsProgressByEntities(int $profileId, EntityType $type, int $entityTypeId, array $entityIds): array
    {
        $ids = array_values(array_unique(array_filter($entityIds, static fn (int $id): bool => $id > 0)));
        if ($profileId <= 0 || $ids === []) {
            return [];
        }

        $progress = [];
        foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
            $entityByRun = $this->lastRunsByEntities($profileId, $type, $entityTypeId, $chunk);
            if ($entityByRun !== []) {
                $progress += $this->countRunSteps($entityByRun);
            }
        }

        return $progress;
    }

    





    private function lastRunsByEntities(int $profileId, EntityType $type, int $entityTypeId, array $entityIds): array
    {
        $lastRowIds = [];
        $result = PipelineStepRunTable::getList([
            'select' => ['ENTITY_ID', 'LAST_ID'],
            'filter' => [
                '=PROFILE_ID' => $profileId,
                '=ENTITY_TYPE' => $type->value,
                '=ENTITY_TYPE_ID' => $entityTypeId,
                '@ENTITY_ID' => $entityIds,
            ],
            'group' => ['ENTITY_ID'],
            'runtime' => [new ExpressionField('LAST_ID', 'MAX(%s)', 'ID')],
        ]);
        while ($row = $result->fetch()) {
            $lastId = self::toInt($row['LAST_ID'] ?? null);
            if ($lastId > 0) {
                $lastRowIds[] = $lastId;
            }
        }
        if ($lastRowIds === []) {
            return [];
        }

        $entityByRun = [];
        $result = PipelineStepRunTable::getList([
            'select' => ['ENTITY_ID', 'PIPELINE_RUN_ID'],
            'filter' => ['@ID' => $lastRowIds],
        ]);
        while ($row = $result->fetch()) {
            $runId = is_string($row['PIPELINE_RUN_ID'] ?? null) ? $row['PIPELINE_RUN_ID'] : '';
            $entityId = self::toInt($row['ENTITY_ID'] ?? null);
            if ($runId !== '' && $entityId > 0) {
                $entityByRun[$runId] = $entityId;
            }
        }

        return $entityByRun;
    }

    





    private function countRunSteps(array $entityByRun): array
    {
        $doneValues = [StepRunStatus::Completed->value, StepRunStatus::Skipped->value, StepRunStatus::ItemSkipped->value];
        $progress = [];
        $result = PipelineStepRunTable::getList([
            'select' => ['PIPELINE_RUN_ID', 'STATUS'],
            'filter' => ['@PIPELINE_RUN_ID' => array_keys($entityByRun)],
        ]);
        while ($row = $result->fetch()) {
            $entityId = $entityByRun[is_string($row['PIPELINE_RUN_ID'] ?? null) ? $row['PIPELINE_RUN_ID'] : ''] ?? 0;
            if ($entityId <= 0) {
                continue;
            }
            $progress[$entityId] ??= ['done' => 0, 'total' => 0];
            $progress[$entityId]['total']++;
            if (in_array($row['STATUS'] ?? null, $doneValues, true)) {
                $progress[$entityId]['done']++;
            }
        }

        return $progress;
    }

    



    private static function normalizeStep(array $row): array
    {
        return [
            'ID' => self::toInt($row['ID'] ?? null),
            'STEP_ORDER' => self::toInt($row['STEP_ORDER'] ?? null),
            'STATUS' => is_scalar($row['STATUS'] ?? null) ? (string)$row['STATUS'] : '',
            'ATTEMPT' => self::toInt($row['ATTEMPT'] ?? null),
            'SENT_AT' => self::toDate($row['SENT_AT'] ?? null),
            'NEXT_POLL_AT' => self::toDate($row['NEXT_POLL_AT'] ?? null),
            'DEADLINE_AT' => self::toDate($row['DEADLINE_AT'] ?? null),
            'ERROR' => is_scalar($row['ERROR'] ?? null) ? (string)$row['ERROR'] : '',
        ];
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int)$value : 0;
    }

    private static function toDate(mixed $value): ?DateTime
    {
        return $value instanceof DateTime ? $value : null;
    }
}
