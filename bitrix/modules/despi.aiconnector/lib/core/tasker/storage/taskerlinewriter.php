<?php


namespace Despi\Aiconnector\Core\Tasker\Storage;

use Bitrix\Main\ArgumentException;
use Bitrix\Main\InvalidOperationException;
use Bitrix\Main\Type\DateTime;

use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Core\Tasker\Lock\TaskerLineLease;
use Despi\Aiconnector\Core\Tasker\Storage\Transition\TaskTransition;
use Despi\Aiconnector\Core\Tasker\Storage\Transition\TransitionApplier;
use Despi\Aiconnector\Core\Tasker\Support\Cast;

final class TaskerLineWriter
{
    
    private const RECLAIM_ERROR_MESSAGE = 'Task reclaimed by timeout (PHP died while PROCESSING)';

    
    private const TTL_EXPIRED_MESSAGE = 'Task expired (TTL): payload is stale';

    private readonly TaskerReader $reader;

    private function __construct(private readonly TaskerLineLease $lease)
    {
        $this->reader = new TaskerReader($lease->getLineId());
    }

    




    public static function for(TaskerLineLease $lease): self
    {
        return new self($lease);
    }

    public function getLineId(): string
    {
        return $this->lease->getLineId();
    }

    








    public function markProcessingBatch(array $taskIds): array
    {
        $this->assertLeaseHeld();

        $ids = Cast::positiveInts($taskIds);

        if ($ids === []) {
            return [];
        }

        $pendingIds = $this->reader->getIds([
            '@ID' => $ids,
            '=STATUS' => TaskerItem::STATUS_PENDING,
        ]);

        if ($pendingIds === []) {
            return [];
        }

        TaskerTable::updateMulti($pendingIds, [
            'STATUS' => TaskerItem::STATUS_PROCESSING,
            'IS_LOCKED' => true,
            'UPDATED_AT' => new DateTime(),
        ], true);

        return $pendingIds;
    }

    








    public function releaseBatch(array $taskIds): int
    {
        $this->assertLeaseHeld();

        $ids = Cast::positiveInts($taskIds);

        if ($ids === []) {
            return 0;
        }

        TaskerTable::updateMulti($ids, [
            'STATUS' => TaskerItem::STATUS_PENDING,
            'IS_LOCKED' => false,
            'STARTED_AT' => null,
            'FINISHED_AT' => null,
            'NEXT_RETRY_AT' => null,
            'UPDATED_AT' => new DateTime(),
        ], true);

        return count($ids);
    }

    




    public function markStarted(int $taskId): bool
    {
        $this->assertLeaseHeld();

        if ($taskId <= 0) {
            return false;
        }

        return TaskerTable::update($taskId, [
            'STARTED_AT' => new DateTime(),
        ])->isSuccess();
    }

    






    public function complete(TaskerItem $task, ?array $resultData = null): bool
    {
        $this->assertLeaseHeld();

        $taskId = $this->taskIdOf($task);
        if ($taskId <= 0) {
            return false;
        }

        return TransitionApplier::apply(
            $taskId,
            $task->get('ATTEMPTS_LOG'),
            TaskTransition::completed(
                $resultData,
                $this->taskAttempt($task),
                $this->attemptDurationMs($task, new DateTime())
            )
        );
    }

    






    public function fail(TaskerItem $task, string $errorMessage, ?int $retryDelaySeconds = null): string
    {
        $this->assertLeaseHeld();

        $taskId = $this->taskIdOf($task);
        if ($taskId <= 0) {
            throw new ArgumentException('Task has no valid ID', 'task');
        }

        $transition = TaskTransition::failOutcome(
            $this->taskAttempt($task) + 1,
            Cast::toInt($task->get('MAX_ATTEMPTS')),
            $errorMessage,
            $retryDelaySeconds
        );

        TransitionApplier::apply($taskId, $task->get('ATTEMPTS_LOG'), $transition);

        return $transition->status;
    }

    






    public function failFatal(TaskerItem $task, string $errorMessage): bool
    {
        $this->assertLeaseHeld();

        $taskId = $this->taskIdOf($task);
        if ($taskId <= 0) {
            throw new ArgumentException('Task has no valid ID', 'task');
        }

        return TransitionApplier::apply(
            $taskId,
            $task->get('ATTEMPTS_LOG'),
            TaskTransition::fatal($this->taskAttempt($task) + 1, $errorMessage)
        );
    }

    




    public function defer(TaskerItem $task, int $retryAfterSeconds = 0): bool
    {
        $this->assertLeaseHeld();

        $taskId = $this->taskIdOf($task);
        if ($taskId <= 0) {
            throw new ArgumentException('Task has no valid ID', 'task');
        }

        return TransitionApplier::apply(
            $taskId,
            $task->get('ATTEMPTS_LOG'),
            TaskTransition::deferred(
                Cast::toInt($task->get('DEFER_COUNT')) + 1,
                $this->taskAttempt($task),
                $retryAfterSeconds
            )
        );
    }

    





    public function cancelExpired(TaskerItem $task): bool
    {
        $this->assertLeaseHeld();

        $taskId = $this->taskIdOf($task);
        if ($taskId <= 0) {
            throw new ArgumentException('Task has no valid ID', 'task');
        }

        return TransitionApplier::apply(
            $taskId,
            $task->get('ATTEMPTS_LOG'),
            TaskTransition::cancelled(self::TTL_EXPIRED_MESSAGE, 'expire', $this->taskAttempt($task))
        );
    }

    








    public function reclaimStaleProcessing(): array
    {
        $this->assertLeaseHeld();

        $rows = TaskerTable::getList([
            'select' => ['ID', 'ATTEMPT', 'MAX_ATTEMPTS', 'TIMEOUT_SECONDS', 'STARTED_AT', 'RECLAIM_COUNT', 'LAST_ERROR', 'ATTEMPTS_LOG'],
            'filter' => [
                '=LINE_ID' => $this->getLineId(),
                '=STATUS' => TaskerItem::STATUS_PROCESSING,
            ],
        ]);

        $now = time();
        $released = 0;
        $reclaimed = 0;

        while ($row = $rows->fetch()) {
            $id = Cast::toInt($row['ID'] ?? null);
            if ($id <= 0) {
                continue;
            }

            $startedAt = $row['STARTED_AT'] ?? null;
            $verdict = self::classifyStale(
                $startedAt instanceof DateTime ? $startedAt : null,
                Cast::toInt($row['TIMEOUT_SECONDS'] ?? null),
                $now
            );

            if ($verdict === StaleVerdict::Keep) {
                continue;
            }

            $reclaimCount = Cast::toInt($row['RECLAIM_COUNT'] ?? null);
            $attempt = Cast::toInt($row['ATTEMPT'] ?? null);

            
            
            $rawLog = $row['ATTEMPTS_LOG'] ?? null;

            if ($verdict === StaleVerdict::Release) {
                TransitionApplier::apply($id, $rawLog, TaskTransition::released($reclaimCount + 1, $attempt));
                $released++;
                continue;
            }

            
            
            $prevError = isset($row['LAST_ERROR']) && is_string($row['LAST_ERROR']) ? $row['LAST_ERROR'] : '';
            $message = self::RECLAIM_ERROR_MESSAGE . ($prevError !== '' ? '; previous: ' . $prevError : '');

            TransitionApplier::apply($id, $rawLog, TaskTransition::reclaimOutcome(
                $attempt + 1,
                Cast::toInt($row['MAX_ATTEMPTS'] ?? null),
                $message,
                $reclaimCount + 1
            ));
            $reclaimed++;
        }

        return ['released' => $released, 'reclaimed' => $reclaimed];
    }

    




    public static function classifyStale(?DateTime $startedAt, int $timeoutSeconds, int $now): StaleVerdict
    {
        if (!$startedAt instanceof DateTime) {
            return StaleVerdict::Release;
        }

        return $startedAt->getTimestamp() + $timeoutSeconds < $now
            ? StaleVerdict::Reclaim
            : StaleVerdict::Keep;
    }

    
    private function taskIdOf(TaskerItem $task): int
    {
        return Cast::toInt($task->getId());
    }

    
    private function taskAttempt(TaskerItem $task): int
    {
        return Cast::toInt($task->get('ATTEMPT'));
    }

    






    private function attemptDurationMs(TaskerItem $task, DateTime $finishedAt): ?int
    {
        $startedAt = $task->get('STARTED_AT');
        if (!$startedAt instanceof DateTime) {
            return null;
        }

        $seconds = $finishedAt->getTimestamp() - $startedAt->getTimestamp();

        return ($seconds > 0 ? $seconds : 0) * 1000;
    }

    
    private function assertLeaseHeld(): void
    {
        if (!$this->lease->isHeld()) {
            throw new InvalidOperationException(
                "Lease for line '{$this->getLineId()}' is already released; writer must not outlive its lease"
            );
        }
    }
}
