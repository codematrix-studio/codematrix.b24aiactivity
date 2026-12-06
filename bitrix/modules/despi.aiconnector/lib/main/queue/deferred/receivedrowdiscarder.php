<?php


namespace Despi\Aiconnector\Main\Queue\Deferred;

use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\StepRunStatus;
use Despi\Aiconnector\Main\Storage\PipelineStepRunFilter;
use Despi\Aiconnector\Main\Storage\PipelineStepRunStorage;




final class ReceivedRowDiscarder
{
    private PipelineStepRunStorage $storage;

    private DiscardedReceivedSaver $saver;

    public function __construct(?PipelineStepRunStorage $storage = null, ?DiscardedReceivedSaver $saver = null)
    {
        $this->storage = $storage ?? new PipelineStepRunStorage();
        $this->saver = $saver ?? new DiscardedReceivedSaver();
    }

    









    public function discardReceived(iterable $rows, string $reason, array &$failures = []): int
    {
        $moved = 0;
        foreach ($rows as $row) {
            if ($row['STATUS'] !== StepRunStatus::Received->value) {
                continue;
            }
            if (!$this->storage->transition($row['ID'], StepRunStatus::Received, StepRunStatus::Cancelled, ['ERROR' => $reason])) {
                continue;
            }
            $moved++;

            try {
                $this->saver->saveFromRow($row, $reason);
            } catch (\Throwable $e) {
                $failures[$row['ID']] = $e->getMessage();
            }
        }

        return $moved;
    }

    






    public function cancelTask(int $taskId, string $reason): int
    {
        $run = $this->storage->findRunByTask($taskId);
        $moved = $run !== null ? $this->discardReceived($run['steps'], $reason) : 0;

        return $moved + $this->storage->cancelActive(PipelineStepRunFilter::byTask($taskId), $reason);
    }

    





    public function cancelEntity(int $profileId, EntityType $entityType, int $entityTypeId, int $entityId, string $reason): int
    {
        $moved = $this->discardReceived(
            $this->storage->findActiveForEntity($profileId, $entityType, $entityTypeId, $entityId),
            $reason,
        );

        return $moved + $this->storage->cancelActive(
            PipelineStepRunFilter::byEntity($profileId, $entityType, $entityTypeId, $entityId),
            $reason,
        );
    }
}
