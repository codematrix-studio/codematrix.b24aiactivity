<?php


namespace Despi\Aiconnector\Main\Storage;

use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Services\Module\LangMsg;






final class PipelineStepRunFilter
{
    private function __construct(
        public readonly ?string $runId = null,
        public readonly ?int $taskId = null,
        public readonly ?int $profileId = null,
        public readonly ?EntityType $entityType = null,
        public readonly ?int $entityTypeId = null,
        public readonly ?int $entityId = null,
    ) {
    }

    
    public static function byRun(string $runId): self
    {
        if (trim($runId) === '') {
            throw new \InvalidArgumentException(LangMsg::get('PIPELINE_STEP_RUN_FILTER_EMPTY_RUN'));
        }

        return new self(runId: $runId);
    }

    
    public static function byTask(int $taskId): self
    {
        self::assertPositive('taskId', $taskId);

        return new self(taskId: $taskId);
    }

    
    public static function byEntity(int $profileId, EntityType $entityType, int $entityTypeId, int $entityId): self
    {
        self::assertPositive('profileId', $profileId);
        self::assertPositive('entityId', $entityId);

        return new self(
            profileId: $profileId,
            entityType: $entityType,
            entityTypeId: $entityTypeId,
            entityId: $entityId,
        );
    }

    
    public static function byProfile(int $profileId): self
    {
        self::assertPositive('profileId', $profileId);

        return new self(profileId: $profileId);
    }

    private static function assertPositive(string $field, int $value): void
    {
        if ($value <= 0) {
            throw new \InvalidArgumentException(LangMsg::get('PIPELINE_STEP_RUN_FILTER_INVALID_ID', [
                '#FIELD#' => $field,
                '#VALUE#' => $value,
            ]));
        }
    }
}
