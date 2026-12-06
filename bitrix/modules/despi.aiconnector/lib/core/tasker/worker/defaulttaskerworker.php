<?php


namespace Despi\Aiconnector\Core\Tasker\Worker;

use Bitrix\Main\Result;
use Bitrix\Main\Error;
use Bitrix\Main\Type\DateTime;

use Despi\Aiconnector\Core\Tasker\Lock\TaskerLineLease;
use Despi\Aiconnector\Core\Tasker\Lock\TaskerLineLock;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerAdminOps;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerLineWriter;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerReader;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerTable;
use Despi\Aiconnector\Core\Tasker\Support\Cast;
use Despi\Aiconnector\Core\Tasker\Entity\TaskerCollection;
use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;

abstract class DefaultTaskerWorker
{
    
    public const RESULT_KEY_DEFERRED = 'deferred';
    public const RESULT_KEY_RETRY_AFTER = 'retry_after';

    
    public const RESULT_KEY_FATAL = 'fatal';

    
    public const RESULT_KEY_SKIPPED = 'skipped';
    public const RESULT_KEY_REASON = 'reason';
    public const REASON_LINE_BUSY = 'line_busy';

    
    private const CORRUPTED_DATA_MESSAGE = 'Task DATA is not valid JSON (truncated or corrupted payload); failed without processing';

    
    protected string $lineId = '';

    
    protected int $batchLimit = 10;

    



    protected array $additionalFilter = [];

    



    protected array $orderBy = ['ATTEMPT' => 'ASC', 'ID' => 'ASC'];

    




    protected ?int $finalizedRetentionSeconds = null;

    






    protected array $finalizedRetentionByStatus = [];

    
    protected int $cleanupBatchLimit = 5000;

    




    protected bool $reclaimStale = true;

    
    protected int $errorThreshold = 1000;

    
    protected int $errorThresholdWindowSeconds = 3600;

    
    protected int $retryBaseDelaySeconds = 0;

    
    protected float $retryMultiplier = 2.0;

    
    protected int $retryMaxDelaySeconds = 0;

    
    protected float $retryJitter = 0.1;

    
    protected bool $queueAbortRequested = false;

    
    protected string $queueAbortReason = '';

    



    protected array $queueAbortMessages = [];

    
    protected int $timeBudgetSeconds = 0;

    
    protected int $runStartedAt = 0;

    
    protected int $deferLimit = 0;

    protected TaskerCollection $taskerCollection;

    public function __construct()
    {
        $this->initializeWorker();
    }

    public function execute(): Result
    {
        
        $this->runStartedAt = time();

        
        
        
        if ($this->lineId === '') {
            $result = new Result();
            $result->addError(new Error('Worker line id is not configured'));
            return $result;
        }

        try {

            $this->validateProcess();
            $this->beforeRun();

            $result = $this->processTasksQueue();
            $this->finalizeProcess($result);
            $this->cleanupFinalizedTasks();

            return $result;

        } catch (\Throwable $e) {

            $result = new Result();
            $result->addError(new Error('Exception during executing tasks: ' . $e->getMessage()));
            $this->handleProcessException($e, $result);
            return $result;

        }
    }

    protected function processTasksQueue(): Result
    {
        
        
        
        $lease = TaskerLineLock::tryAcquire($this->lineId);
        if ($lease === null) {
            $skipped = new Result();
            $skipped->setData([
                self::RESULT_KEY_SKIPPED => true,
                self::RESULT_KEY_REASON => self::REASON_LINE_BUSY,
                'message' => 'Queue tick skipped: line is busy (leased by another run)',
            ]);
            return $skipped;
        }

        try {
            return $this->runLeasedQueue($lease);
        } finally {
            $lease->release();
        }
    }

    




    private function runLeasedQueue(TaskerLineLease $lease): Result
    {
        $result = new Result();

        
        
        $writer = TaskerLineWriter::for($lease);

        
        
        $this->reclaimStaleTasks($writer);

        if ($this->errorThreshold > 0) {
            $existingFailed = $this->countFailedTasks();
            if ($existingFailed >= $this->errorThreshold) {
                $result->setData([
                    'processed_count' => 0,
                    'success_count' => 0,
                    'error_count' => $existingFailed,
                    'aborted' => true,
                    'abort_reason' => 'error_threshold',
                    'message' => 'Queue aborted: error threshold reached before processing',
                ]);
                $this->handleErrorThresholdAbort($existingFailed, $this->errorThreshold);
                return $result;
            }
        }

        $this->taskerCollection = TaskerCollection::createForActiveItems(
            $this->lineId,
            $this->additionalFilter
        )->orderBy($this->orderBy)->limit($this->batchLimit);

        $loadResult = $this->taskerCollection->load();
        if (!$loadResult->isSuccess()) {
            $result->addErrors($loadResult->getErrors());
            return $result;
        }

        if (count($this->taskerCollection) === 0) {
            $result->setData([
                'processed_count' => 0,
                'success_count' => 0,
                'error_count' => 0,
                'message' => 'Empty tasks for processing'
            ]);
            $this->handleEmptyTasks();
            return $result;
        }

        
        
        $canProcess = $this->checkCanProcess();
        if (!$canProcess->isSuccess()) {
            $gateData = $canProcess->getData();
            $reason = isset($gateData['abort_reason']) && is_string($gateData['abort_reason'])
                ? $gateData['abort_reason']
                : 'preflight';

            $result->setData([
                'processed_count' => 0,
                'success_count' => 0,
                'error_count' => 0,
                'aborted' => true,
                'abort_reason' => $reason,
                'message' => 'Queue aborted: preflight check failed',
            ]);
            $result->addErrors($canProcess->getErrors());
            $this->handleQueueAbort($reason, array_values($canProcess->getErrorMessages()));
            return $result;
        }

        return $this->processTasks($writer);
    }

    protected function processTasks(TaskerLineWriter $writer): Result
    {
        $result = new Result();

        
        
        $batchIds = $this->collectBatchIds();

        
        
        $markedIds = $writer->markProcessingBatch($batchIds);
        $markedSet = array_flip($markedIds);

        
        
        $batchIds = array_values(array_filter(
            $batchIds,
            static fn (int $id): bool => isset($markedSet[$id])
        ));

        
        
        
        $remainingIds = $batchIds;

        $baseFailedCount = $this->errorThreshold > 0 ? $this->countFailedTasks() : 0;
        $batchFailedCount = 0;
        $aborted = false;
        $timeBudgetExhausted = false;
        $released = 0;

        foreach ($this->taskerCollection as $task) {

            
            $taskId = Cast::toInt($task->getId());
            if ($taskId <= 0) {
                continue;
            }

            
            
            if (!isset($markedSet[$taskId])) {
                continue;
            }

            
            
            
            $expiresAt = $task->get('EXPIRES_AT');
            if ($expiresAt instanceof DateTime && $expiresAt->getTimestamp() < time()) {
                $writer->cancelExpired($task);
                $this->syncTaskState($task, TaskerItem::STATUS_CANCELLED, false);
                $remainingIds = $this->withoutId($remainingIds, $taskId);
                continue;
            }

            
            
            if ($this->timeBudgetSeconds > 0 && (time() - $this->runStartedAt) >= $this->timeBudgetSeconds) {
                $released = $this->releaseRemainingTail($writer, $remainingIds);
                $timeBudgetExhausted = true;
                break;
            }

            $finalStatus = $this->processOneTask($writer, $task);

            
            
            
            if ($finalStatus !== null) {
                $this->syncTaskState($task, $finalStatus, false);
            }

            
            
            if ($finalStatus === TaskerItem::STATUS_COMPLETED || $finalStatus === TaskerItem::STATUS_FAILED) {
                $this->notifyTaskFinalized($task, $finalStatus);
            }

            
            
            $remainingIds = $this->withoutId($remainingIds, $taskId);

            if ($this->errorThreshold > 0 && $finalStatus === TaskerItem::STATUS_FAILED) {
                $batchFailedCount++;

                if (($baseFailedCount + $batchFailedCount) >= $this->errorThreshold) {
                    $aborted = true;
                    $released = $this->releaseRemainingTail($writer, $remainingIds);
                    break;
                }
            }

            
            
            if ($this->queueAbortRequested) {
                $released = $this->releaseRemainingTail($writer, $remainingIds);
                break;
            }
        }

        if ($this->queueAbortRequested) {
            $this->mergeResultData($result, [
                'aborted' => true,
                'abort_reason' => $this->queueAbortReason,
                'released_count' => $released,
                'message' => 'Queue aborted: fatal error during processing',
            ]);

            $this->handleQueueAbort($this->queueAbortReason, $this->queueAbortMessages);
            return $result;
        }

        if ($aborted) {
            $totalFailed = $baseFailedCount + $batchFailedCount;
            $this->mergeResultData($result, [
                'aborted' => true,
                'abort_reason' => 'error_threshold',
                'error_count' => $totalFailed,
                'released_count' => $released,
                'message' => 'Queue aborted: error threshold reached during processing',
            ]);

            $this->handleErrorThresholdAbort($totalFailed, $this->errorThreshold);
            return $result;
        }

        if ($timeBudgetExhausted) {
            
            
            $this->mergeResultData($result, [
                'time_budget_exhausted' => true,
                'released_count' => $released,
            ]);
            return $result;
        }

        return $result;
    }

    








    private function releaseRemainingTail(TaskerLineWriter $writer, array $remainingIds): int
    {
        if ($remainingIds === []) {
            return 0;
        }

        $released = $writer->releaseBatch($remainingIds);

        $remainingSet = array_flip($remainingIds);
        foreach ($this->taskerCollection as $task) {
            
            $id = Cast::toInt($task->getId());
            if (isset($remainingSet[$id])) {
                $this->syncTaskState($task, TaskerItem::STATUS_PENDING, false);
            }
        }

        return $released;
    }

    




    private function collectBatchIds(): array
    {
        $batchIds = [];
        foreach ($this->taskerCollection as $task) {
            
            $id = Cast::toInt($task->getId());
            if ($id > 0) {
                $batchIds[] = $id;
            }
        }

        return $batchIds;
    }

    





    private function processOneTask(TaskerLineWriter $writer, TaskerItem $task): ?string
    {
        $taskId = Cast::toInt($task->getId());

        
        
        $this->syncTaskState($task, TaskerItem::STATUS_PROCESSING, true);

        
        
        
        $writer->markStarted($taskId);
        $task->set('STARTED_AT', new DateTime());

        
        
        
        
        if (TaskerTable::isPayloadCorrupted($task->get('DATA'))) {
            return $writer->failFatal($task, self::CORRUPTED_DATA_MESSAGE)
                ? TaskerItem::STATUS_FAILED
                : null;
        }

        $finalStatus = null;

        try {

            $processingResult = $this->processTask($task);

            if ($processingResult->isSuccess()) {
                $data = $processingResult->getData();

                if (($data[self::RESULT_KEY_DEFERRED] ?? false) === true) {
                    
                    
                    
                    
                    $deferCountRaw = $task->get('DEFER_COUNT');
                    $deferCount = Cast::toInt($deferCountRaw);

                    if ($this->deferLimit > 0 && $deferCount >= $this->deferLimit) {
                        
                        $finalStatus = $writer->fail(
                            $task,
                            'Defer limit exceeded (' . $deferCount . ' of ' . $this->deferLimit . ')',
                            $this->getRetryDelaySeconds($task)
                        );
                    } else {
                        $retryAfterRaw = $data[self::RESULT_KEY_RETRY_AFTER] ?? 0;
                        $retryAfter = max(0, Cast::toInt($retryAfterRaw));

                        if ($writer->defer($task, $retryAfter)) {
                            $finalStatus = TaskerItem::STATUS_PENDING;
                        }
                    }
                } elseif ($writer->complete($task, $data ?: null)) {
                    $finalStatus = TaskerItem::STATUS_COMPLETED;
                }
            } else {
                $errorMessage = $processingResult->getErrorMessages()[0] ?? 'Unknown error processing';
                $data = $processingResult->getData();

                if (($data[self::RESULT_KEY_FATAL] ?? false) === true) {
                    
                    $finalStatus = $writer->failFatal($task, $errorMessage)
                        ? TaskerItem::STATUS_FAILED
                        : null;
                } else {
                    $finalStatus = $writer->fail($task, $errorMessage, $this->getRetryDelaySeconds($task));
                }
            }

        } catch (\Throwable $e) {

            
            
            $finalStatus = $e instanceof FatalTaskException
                ? ($writer->failFatal($task, $e->getMessage()) ? TaskerItem::STATUS_FAILED : null)
                : $writer->fail($task, $e->getMessage(), $this->getRetryDelaySeconds($task));

        }

        return $finalStatus;
    }

    



    private function notifyTaskFinalized(TaskerItem $task, string $finalStatus): void
    {
        try {
            $this->onTaskFinalized($task, $finalStatus);
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    






    protected function onTaskFinalized(TaskerItem $task, string $finalStatus): void
    {
        unset($task, $finalStatus);
    }

    



    private function syncTaskState(TaskerItem $task, string $status, bool $locked): void
    {
        $task->set('STATUS', $status);
        $task->set('IS_LOCKED', $locked ? 'Y' : 'N');
    }

    





    private function withoutId(array $ids, int $id): array
    {
        return array_values(array_filter(
            $ids,
            static fn (int $current): bool => $current !== $id
        ));
    }

    




    private function mergeResultData(Result $result, array $extra): void
    {
        $data = $result->getData();
        foreach ($extra as $key => $value) {
            $data[$key] = $value;
        }
        $result->setData($data);
    }

    protected function countFailedTasks(): int
    {
        try {
            $filter = ['=STATUS' => TaskerItem::STATUS_FAILED];

            if ($this->errorThresholdWindowSeconds > 0) {
                $filter['>UPDATED_AT'] = DateTime::createFromTimestamp(time() - $this->errorThresholdWindowSeconds);
            }

            return (new TaskerReader($this->lineId))->getCount($filter);
        } catch (\Throwable $e) {
            unset($e);
            return 0;
        }
    }

    





    private function reclaimStaleTasks(TaskerLineWriter $writer): void
    {
        if (!$this->reclaimStale) {
            return;
        }

        $stats = $writer->reclaimStaleProcessing();
        if ($stats['released'] > 0 || $stats['reclaimed'] > 0) {
            $this->onStaleTasksReclaimed($stats['released'], $stats['reclaimed']);
        }
    }

    




    protected function onStaleTasksReclaimed(int $released, int $reclaimed): void
    {
        unset($released, $reclaimed);
    }

    






    private function cleanupFinalizedTasks(): void
    {
        $retentionByStatus = $this->resolveFinalizedRetention();
        if ($retentionByStatus === []) {
            return;
        }

        $adminOps = new TaskerAdminOps($this->lineId);
        $deletedByStatus = [];

        foreach ($retentionByStatus as $status => $retentionSeconds) {
            try {
                $deleted = $adminOps->deleteFinalizedOlderThan(
                    $status,
                    $retentionSeconds,
                    $this->cleanupBatchLimit
                );
            } catch (\Throwable $e) {
                unset($e);
                continue;
            }

            if ($deleted > 0) {
                $deletedByStatus[$status] = $deleted;
            }
        }

        if ($deletedByStatus !== []) {
            $this->onFinalizedTasksCleaned($deletedByStatus);
        }
    }

    







    private function resolveFinalizedRetention(): array
    {
        $statuses = [
            TaskerItem::STATUS_COMPLETED,
            TaskerItem::STATUS_FAILED,
            TaskerItem::STATUS_CANCELLED,
        ];

        $resolved = [];
        foreach ($statuses as $status) {
            $retention = array_key_exists($status, $this->finalizedRetentionByStatus)
                ? $this->finalizedRetentionByStatus[$status]
                : $this->finalizedRetentionSeconds;

            if ($retention !== null) {
                $resolved[$status] = $retention;
            }
        }

        return $resolved;
    }

    





    protected function onFinalizedTasksCleaned(array $deletedByStatus): void
    {
        unset($deletedByStatus);
    }

    




    protected function getRetryDelaySeconds(TaskerItem $task): ?int
    {
        if ($this->retryBaseDelaySeconds < 1) {
            return null;
        }

        $attemptRaw = $task->get('ATTEMPT');
        $attempt = Cast::toInt($attemptRaw);
        $failedAttempt = $attempt + 1; 

        return RetryBackoff::exponential(
            $failedAttempt,
            $this->retryBaseDelaySeconds,
            $this->retryMultiplier,
            $this->retryMaxDelaySeconds,
            $this->retryJitter
        );
    }

    




    protected function handleErrorThresholdAbort(int $errorCount, int $threshold): void
    {
        unset($errorCount, $threshold);
    }

    





    protected function checkCanProcess(): Result
    {
        return new Result();
    }

    






    protected function requestQueueAbort(string $reason, array $messages = []): void
    {
        $this->queueAbortRequested = true;
        $this->queueAbortReason = $reason;
        $this->queueAbortMessages = $messages;
    }

    







    protected function handleQueueAbort(string $reason, array $messages): void
    {
        unset($reason, $messages);
    }

    




    protected function initializeWorker(): void
    {
    }

    




    protected function validateProcess(): void
    {
    }

    



    protected function beforeRun(): void
    {
    }

    





    abstract protected function processTask(TaskerItem $task): Result;

    



    protected function finalizeProcess(Result $result): void
    {
        unset($result);
    }

    




    protected function handleProcessException(\Throwable $e, Result $result): void
    {
        unset($e, $result);
    }

    



    protected function handleEmptyTasks(): void
    {
    }
}
