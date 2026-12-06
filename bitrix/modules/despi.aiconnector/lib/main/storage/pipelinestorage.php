<?php


namespace Despi\Aiconnector\Main\Storage;

use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Main\Dto\PipelineResult;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Storage\Orm\PipelineResultTable;

class PipelineStorage
{
    private PipelineResultCostStorage $costStorage;

    
    private ?ModuleFileBindingStorage $fileBindings;

    public function __construct(?PipelineResultCostStorage $costStorage = null, ?ModuleFileBindingStorage $fileBindings = null)
    {
        $this->costStorage = $costStorage ?? new PipelineResultCostStorage();
        $this->fileBindings = $fileBindings;
    }

    public function save(
        int $profileId,
        EntityType $entityType,
        int $entityTypeId,
        int $entityId,
        int $pipelineStepConfigId,
        int $stepIndex,
        PipelineResult $result,
        string $pipelineRunId = '',
        int $taskerTaskId = 0,
        string $configHash = '',
    ): int {
        $addResult = PipelineResultTable::add([
            'PROFILE_ID' => $profileId,
            'ENTITY_TYPE' => $entityType->value,
            'ENTITY_TYPE_ID' => $entityTypeId,
            'ENTITY_ID' => $entityId,
            'PIPELINE_RUN_ID' => $pipelineRunId,
            'TASKER_TASK_ID' => max(0, $taskerTaskId),
            'PIPELINE_STEP_CONFIG_ID' => $pipelineStepConfigId,
            'CONFIG_HASH' => $configHash,
            'STEP_INDEX' => $stepIndex,
            'ATTEMPT' => $result->attempt,
            'STEP_TYPE' => $result->stepType->value,
            'INPUT_TEMPLATE' => self::encodeJson($result->inputTemplate),
            'RAW_RESPONSE' => $result->rawResponse,
            'OUTPUT_TEXT' => $result->outputText,
            'OUTPUT_MEDIA' => self::encodeJson($result->outputMedia),
            'GENERATION_ID' => $result->generationId,
            'ERROR' => $result->error,
            'CREATED_AT' => new DateTime(),
            'UPDATED_AT' => new DateTime(),
        ]);

        if (!$addResult->isSuccess()) {
            throw new \RuntimeException(
                'Failed to save pipeline result: ' . implode(', ', $addResult->getErrorMessages())
            );
        }

        $pipelineResultId = (int)$addResult->getId();

        if ($result->costData !== []) {
            $this->costStorage->save($profileId, $pipelineResultId, $result->costData);
        }

        if ($result->stepType === StepType::Image) {
            $this->bindImageFiles($result, $pipelineResultId);
        }

        return $pipelineResultId;
    }

    



    private function bindImageFiles(PipelineResult $result, int $pipelineResultId): void
    {
        $fileIds = [];
        foreach ($result->outputMedia as $media) {
            $fileId = $media['file_id'] ?? null;
            if (is_int($fileId) && $fileId > 0) {
                $fileIds[] = $fileId;
            } elseif (is_string($fileId) && ctype_digit($fileId) && (int)$fileId > 0) {
                $fileIds[] = (int)$fileId;
            }
        }
        if ($fileIds === []) {
            return;
        }

        if ($this->fileBindings === null) {
            $this->fileBindings = new ModuleFileBindingStorage();
        }
        $this->fileBindings->bindToResult($fileIds, $pipelineResultId);
    }

    







    public function getRowsByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static function (int $id): bool {
            return $id > 0;
        })));
        if ($ids === []) {
            return [];
        }

        $rows = PipelineResultTable::getList([
            'select' => [
                'ID', 'PIPELINE_RUN_ID', 'PIPELINE_STEP_CONFIG_ID', 'CONFIG_HASH', 'STEP_INDEX', 'ATTEMPT', 'STEP_TYPE',
                'INPUT_TEMPLATE', 'RAW_RESPONSE', 'OUTPUT_TEXT', 'OUTPUT_MEDIA', 'GENERATION_ID', 'ERROR',
            ],
            'filter' => ['@ID' => $ids],
            'order' => ['ID' => 'ASC'],
        ])->fetchAll();

        $byId = [];
        foreach ($rows as $row) {
            $id = isset($row['ID']) && is_numeric($row['ID']) ? (int)$row['ID'] : 0;
            if ($id > 0) {
                $byId[$id] = $row;
            }
        }

        return $byId;
    }

    





    public function buildResultFromRow(array $row): PipelineResult
    {
        $stepTypeRaw = isset($row['STEP_TYPE']) && is_string($row['STEP_TYPE']) ? $row['STEP_TYPE'] : '';

        $inputTemplate = [];
        foreach (self::decodeJson($row['INPUT_TEMPLATE'] ?? null) as $key => $value) {
            if (is_scalar($value)) {
                $inputTemplate[(string)$key] = (string)$value;
            }
        }

        $outputMedia = [];
        foreach (self::decodeJson($row['OUTPUT_MEDIA'] ?? null) as $media) {
            if (is_array($media)) {
                $item = [];
                foreach ($media as $mediaKey => $mediaValue) {
                    $item[(string)$mediaKey] = $mediaValue;
                }
                $outputMedia[] = $item;
            }
        }

        return new PipelineResult(
            stepIndex: isset($row['STEP_INDEX']) && is_numeric($row['STEP_INDEX']) ? (int)$row['STEP_INDEX'] : 0,
            attempt: isset($row['ATTEMPT']) && is_numeric($row['ATTEMPT']) ? (int)$row['ATTEMPT'] : 0,
            stepType: StepType::tryFrom($stepTypeRaw) ?? StepType::Text,
            rawResponse: isset($row['RAW_RESPONSE']) && is_string($row['RAW_RESPONSE']) ? $row['RAW_RESPONSE'] : '',
            outputText: isset($row['OUTPUT_TEXT']) && is_string($row['OUTPUT_TEXT']) ? $row['OUTPUT_TEXT'] : '',
            inputTemplate: $inputTemplate,
            outputMedia: $outputMedia,
            generationId: isset($row['GENERATION_ID']) && is_string($row['GENERATION_ID']) ? $row['GENERATION_ID'] : '',
        );
    }

    


    public function getByEntity(EntityType $entityType, int $entityId, int $profileId = 0): array
    {
        $filter = [
            'ENTITY_TYPE' => $entityType->value,
            'ENTITY_ID' => $entityId,
        ];

        if ($profileId > 0) {
            $filter['PROFILE_ID'] = $profileId;
        }

        return array_values(PipelineResultTable::getList([
            'filter' => $filter,
            'order' => ['STEP_INDEX' => 'ASC', 'ATTEMPT' => 'DESC'],
        ])->fetchAll());
    }

    


    public function getByProfile(int $profileId, int $limit = 100): array
    {
        return array_values(PipelineResultTable::getList([
            'filter' => ['PROFILE_ID' => $profileId],
            'order' => ['ID' => 'DESC'],
            'limit' => $limit,
        ])->fetchAll());
    }

    



    public function deleteOlderThan(int $days): int
    {
        $threshold = new DateTime();
        $threshold->add("-{$days} days");

        return $this->deleteRows(['<CREATED_AT' => $threshold]);
    }

    


    public function deleteByProfile(int $profileId): int
    {
        if ($profileId <= 0) {
            return 0;
        }
        return $this->deleteRows(['=PROFILE_ID' => $profileId]);
    }

    




    public function getList(array $filter, int $limit = 50, int $offset = 0, array $order = ['ID' => 'DESC']): array
    {
        $rows = PipelineResultTable::getList([
            'filter' => $filter,
            'order' => $order,
            'limit' => $limit,
            'offset' => $offset,
        ])->fetchAll();

        return $this->formatRows(array_values($rows));
    }

    


    public function getCount(array $filter): int
    {
        return (int) PipelineResultTable::getList([
            'filter' => $filter,
            'count_total' => true,
            'limit' => 0,
        ])->getCount();
    }

    


    private function deleteRows(array $filter): int
    {
        $rows = PipelineResultTable::getList([
            'filter' => $filter,
            'select' => ['ID'],
        ])->fetchAll();

        $ids = [];
        foreach ($rows as $row) {
            $id = isset($row['ID']) && is_numeric($row['ID']) ? (int)$row['ID'] : 0;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        if ($ids === []) {
            return 0;
        }

        $this->costStorage->deleteByResultIds($ids);

        $deleted = 0;
        foreach ($ids as $id) {
            $result = PipelineResultTable::delete($id);
            if ($result->isSuccess()) {
                $deleted++;
            }
        }
        return $deleted;
    }

    



    private function formatRows(array $rows): array
    {
        foreach ($rows as &$row) {
            if (isset($row['CREATED_AT']) && $row['CREATED_AT'] instanceof DateTime) {
                $row['CREATED_AT'] = $row['CREATED_AT']->toString();
            }
            if (isset($row['UPDATED_AT']) && $row['UPDATED_AT'] instanceof DateTime) {
                $row['UPDATED_AT'] = $row['UPDATED_AT']->toString();
            }
        }
        unset($row);

        return $rows;
    }

    




    private static function decodeJson(mixed $value): array
    {
        if (!is_string($value) || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    


    private static function encodeJson(array $value): string
    {
        if ($value === []) {
            return '';
        }
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
