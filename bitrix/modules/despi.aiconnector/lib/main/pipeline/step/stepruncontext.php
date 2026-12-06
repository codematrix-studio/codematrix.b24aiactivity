<?php


namespace Despi\Aiconnector\Main\Pipeline\Step;

use Despi\Aiconnector\Main\Enum\EntityType;

final class StepRunContext
{
    public function __construct(
        public readonly int $profileId,
        public readonly ?EntityType $entityType,
        public readonly int $entityTypeId,
        public readonly int $entityId,
        public readonly string $runId,
        public readonly int $stepOrder,
        public readonly int $taskId,
        public readonly bool $hasDependents = false,
    ) {}

    



    public static function detached(int $stepOrder): self
    {
        return new self(0, null, 0, 0, '', $stepOrder, 0);
    }
}
