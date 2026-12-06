<?php


namespace Despi\Aiconnector\Main\Queue\Deferred;

use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Core\Debug\Logging;
use Despi\Aiconnector\Core\Journal\Core\JournalAction;
use Despi\Aiconnector\Core\Journal\JournalManager;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerTable;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Enum\StepRunStatus;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredGenerationAwareInterface;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredOperation;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredPollResult;
use Despi\Aiconnector\Main\Provider\ProviderConfigFactory;
use Despi\Aiconnector\Main\Provider\ProviderFactory;
use Despi\Aiconnector\Main\Provider\ProviderInterface;
use Despi\Aiconnector\Main\Queue\GenerationTasker;
use Despi\Aiconnector\Main\Queue\GenerationWorker;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\Map\GeneralSettings;
use Despi\Aiconnector\Main\Settings\SettingsUtils;
use Despi\Aiconnector\Main\Storage\PipelineStepRunFilter;
use Despi\Aiconnector\Main\Storage\PipelineStepRunStorage;







final class DeferredResultCollector
{
    use Logging;

    
    public const MAX_POLLS = 30;
    
    public const MAX_SECONDS = 20;
    
    public const CANCEL_SWEEP_LIMIT = 20;
    
    public const ORPHAN_RUN_LIMIT = 20;

    
    public const JOURNAL_ACTION = 'deferred_collect';

    
    private const HINT_MIN_SECONDS = 5;
    private const HINT_MAX_SECONDS = 600;
    
    private const BACKOFF_BASE_SECONDS = 30;
    private const BACKOFF_MAX_EXPONENT = 5;
    private const BACKOFF_MAX_SECONDS = 600;

    private PipelineStepRunStorage $storage;

    private DeferredCollectLock $lock;

    private DiscardedReceivedSaver $discardedSaver;

    private int $maxPolls;

    private int $maxSeconds;

    
    private bool $providerResolved = false;

    private ?ProviderInterface $provider = null;

    private float $startedAt = 0.0;

    private int $polled = 0;
    private int $ready = 0;
    private int $pending = 0;
    private int $transient = 0;
    private int $failed = 0;
    private int $expired = 0;
    private int $cancelled = 0;
    private int $cancelSent = 0;
    private bool $limitReached = false;

    




    public function __construct(
        ?PipelineStepRunStorage $storage = null,
        private readonly ?ProviderInterface $providerOverride = null,
        ?DeferredCollectLock $lock = null,
        int $maxPolls = self::MAX_POLLS,
        int $maxSeconds = self::MAX_SECONDS,
        ?DiscardedReceivedSaver $discardedSaver = null,
    ) {
        $this->storage = $storage ?? new PipelineStepRunStorage();
        $this->lock = $lock ?? new DeferredCollectLock();
        $this->maxPolls = max(0, $maxPolls);
        $this->maxSeconds = max(0, $maxSeconds);
        $this->discardedSaver = $discardedSaver ?? new DiscardedReceivedSaver();
    }

    
    public function collect(int $profileId): DeferredCollectStats
    {
        $this->reset();

        if (!$this->lock->acquire($profileId)) {
            $this->addInfoMessage(LangMsg::get('DEFERRED_RESULT_COLLECTOR_LOCK_BUSY', ['#PROFILE_ID#' => $profileId]));

            return DeferredCollectStats::lockBusy();
        }

        try {
            
            
            $this->pollDue($profileId);
            $this->sweepOrphanRuns($profileId);
            $this->sweepCancelled($profileId);
        } catch (\Throwable $e) {
            $this->addErrorMessage(LangMsg::get('DEFERRED_RESULT_COLLECTOR_FATAL', [
                '#PROFILE_ID#' => $profileId,
                '#MESSAGE#' => $e->getMessage(),
            ]));
        } finally {
            $this->lock->release($profileId);
        }

        $stats = $this->buildStats();
        $this->report($profileId, $stats);

        return $stats;
    }

    private function reset(): void
    {
        $this->providerResolved = false;
        $this->provider = null;
        $this->startedAt = microtime(true);
        $this->polled = 0;
        $this->ready = 0;
        $this->pending = 0;
        $this->transient = 0;
        $this->failed = 0;
        $this->expired = 0;
        $this->cancelled = 0;
        $this->cancelSent = 0;
        $this->limitReached = false;
    }

    



    private function pollDue(int $profileId): void
    {
        if ($this->maxPolls <= 0) {
            return;
        }

        $now = new DateTime();
        $rows = $this->storage->selectDueForPoll($profileId, $now, $this->maxPolls + 1);
        if ($rows === []) {
            return;
        }

        $liveTasks = $this->liveTaskIds($profileId, $rows);

        foreach ($rows as $row) {
            if ($this->polled >= $this->maxPolls || $this->timeIsUp()) {
                $this->limitReached = true;
                break;
            }

            try {
                $this->processRow($row, $liveTasks, $profileId);
            } catch (\Throwable $e) {
                $this->addWarningMessage(LangMsg::get('DEFERRED_RESULT_COLLECTOR_ROW_EXCEPTION', [
                    '#ID#' => $row['ID'],
                    '#MESSAGE#' => $e->getMessage(),
                ]));
            }
        }
    }

    





    private function liveTaskIds(int $profileId, array $rows): array
    {
        $taskIds = [];
        foreach ($rows as $row) {
            if ($row['TASK_ID'] > 0) {
                $taskIds[$row['TASK_ID']] = $row['TASK_ID'];
            }
        }
        if ($taskIds === []) {
            return [];
        }

        $result = TaskerTable::getList([
            'select' => ['ID'],
            'filter' => [
                '=LINE_ID' => GenerationTasker::getInstance($profileId)->getLineId(),
                '@ID' => array_values($taskIds),
                '@STATUS' => [TaskerItem::STATUS_PENDING, TaskerItem::STATUS_PROCESSING],
            ],
        ]);

        $live = [];
        while ($task = $result->fetch()) {
            $id = is_numeric($task['ID'] ?? null) ? (int)$task['ID'] : 0;
            if ($id > 0) {
                $live[$id] = true;
            }
        }

        return $live;
    }

    



    private function processRow(array $row, array $liveTasks, int $profileId): void
    {
        $id = $row['ID'];
        $now = new DateTime();

        
        $deadline = $row['DEADLINE_AT'];
        if ($deadline !== null && $now->getTimestamp() > $deadline->getTimestamp()) {
            
            
            $won = $this->storage->transition($id, StepRunStatus::Sent, StepRunStatus::Expired, [
                'ERROR' => LangMsg::get('DEFERRED_RESULT_COLLECTOR_EXPIRED'),
                'ERROR_SCOPE' => ProviderErrorScope::StepFatal->value,
                'CANCEL_SENT_AT' => $now,
            ]);
            if ($won) {
                $this->expired++;
                $this->cancelAtProvider($row, $profileId);
            }

            return;
        }

        
        
        
        if (!isset($liveTasks[$row['TASK_ID']])) {
            $this->cancelRun($row['PIPELINE_RUN_ID'], $row['TASK_ID']);

            return;
        }

        $operation = self::parseOperation($row);
        if ($operation === null) {
            
            $this->failRow(
                $id,
                LangMsg::get('DEFERRED_RESULT_COLLECTOR_BAD_OPERATION', ['#ID#' => $id]),
                ProviderErrorScope::Retryable
            );

            return;
        }

        $provider = $this->resolveProvider($profileId);
        if ($provider === null) {
            
            return;
        }

        $deferred = self::matchProvider($provider, $operation);
        if (is_string($deferred)) {
            
            $this->failRow($id, $deferred, ProviderErrorScope::Retryable);

            return;
        }

        $this->pollRow($row, $deferred, $operation);
    }

    



    private function sweepOrphanRuns(int $profileId): void
    {
        if ($this->timeIsUp()) {
            $this->limitReached = true;

            return;
        }

        $lineId = GenerationTasker::getInstance($profileId)->getLineId();
        $runs = $this->storage->selectOrphanRuns($profileId, $lineId, self::ORPHAN_RUN_LIMIT + 1);

        foreach ($runs as $index => $run) {
            if ($index >= self::ORPHAN_RUN_LIMIT || $this->timeIsUp()) {
                $this->limitReached = true;
                break;
            }

            try {
                $this->cancelRun($run['runId'], $run['taskId']);
            } catch (\Throwable $e) {
                $this->addWarningMessage(LangMsg::get('DEFERRED_RESULT_COLLECTOR_RUN_EXCEPTION', [
                    '#RUN_ID#' => $run['runId'],
                    '#MESSAGE#' => $e->getMessage(),
                ]));
            }
        }
    }

    





    private function cancelRun(string $runId, int $taskId): void
    {
        $reason = LangMsg::get('DEFERRED_RESULT_COLLECTOR_TASK_GONE', ['#TASK_ID#' => $taskId]);
        $cancelledRows = $this->cancelReceived($runId, $reason);
        $cancelledRows += $this->storage->cancelActive(PipelineStepRunFilter::byRun($runId), $reason);
        if ($cancelledRows > 0) {
            $this->cancelled++;
        }
    }

    




    private function cancelReceived(string $runId, string $reason): int
    {
        $failures = [];
        $moved = (new ReceivedRowDiscarder($this->storage, $this->discardedSaver))
            ->discardReceived($this->storage->findRunById($runId), $reason, $failures);
        foreach ($failures as $id => $message) {
            $this->addWarningMessage(LangMsg::get('DEFERRED_RESULT_COLLECTOR_DISCARD_FAILED', [
                '#ID#' => $id,
                '#MESSAGE#' => $message,
            ]));
        }

        return $moved;
    }

    


    private function pollRow(array $row, DeferredGenerationAwareInterface $provider, DeferredOperation $operation): void
    {
        $id = $row['ID'];
        $pollCount = $row['POLL_COUNT'];

        $this->polled++;
        try {
            $result = $provider->pollOperation($operation);
        } catch (\Throwable $e) {
            
            $result = DeferredPollResult::transientError($e->getMessage());
        }

        if ($result->isReady()) {
            if ($this->storage->transition($id, StepRunStatus::Sent, StepRunStatus::Received, [
                'RESPONSE_DATA' => $result->response->toArray(),
                'POLL_COUNT' => $pollCount + 1,
            ])) {
                $this->ready++;
            }

            return;
        }

        if ($result->isFailed()) {
            $this->addWarningMessage(LangMsg::get('DEFERRED_RESULT_COLLECTOR_ROW_FAILED', [
                '#ID#' => $id,
                '#ERROR#' => $result->error,
            ]));
            $this->failRow(
                $id,
                LangMsg::get('DEFERRED_RESULT_COLLECTOR_OPERATION_FAILED', ['#ERROR#' => $result->error]),
                $result->scope
            );

            return;
        }

        if ($result->isPending()) {
            $delay = $result->retryAfterSeconds !== null
                ? self::clampHint($result->retryAfterSeconds)
                : self::backoffSeconds($pollCount);
            if ($this->reschedule($id, $delay, $pollCount)) {
                $this->pending++;
            }

            return;
        }

        
        $this->addWarningMessage(LangMsg::get('DEFERRED_RESULT_COLLECTOR_ROW_TRANSIENT', [
            '#ID#' => $id,
            '#ERROR#' => $result->error,
        ]));
        if ($this->reschedule($id, self::backoffSeconds($pollCount), $pollCount)) {
            $this->transient++;
        }
    }

    private function reschedule(int $id, int $delaySeconds, int $pollCount): bool
    {
        return $this->storage->transition($id, StepRunStatus::Sent, StepRunStatus::Sent, [
            'NEXT_POLL_AT' => (new DateTime())->add('+' . $delaySeconds . ' seconds'),
            'POLL_COUNT' => $pollCount + 1,
        ]);
    }

    
    private function failRow(int $id, string $error, ProviderErrorScope $scope): void
    {
        if ($this->storage->transition($id, StepRunStatus::Sent, StepRunStatus::Failed, [
            'ERROR' => $error,
            'ERROR_SCOPE' => $scope->value,
        ])) {
            $this->failed++;
        }
    }

    




    private function cancelAtProvider(array $row, int $profileId): void
    {
        $operation = self::parseOperation($row);
        if ($operation === null) {
            return;
        }
        $provider = $this->resolveProvider($profileId);
        $deferred = $provider !== null ? self::matchProvider($provider, $operation) : null;
        if ($deferred instanceof DeferredGenerationAwareInterface) {
            $this->sendCancel($row['ID'], $deferred, $operation);
        }
    }

    private function sendCancel(int $id, DeferredGenerationAwareInterface $provider, DeferredOperation $operation): void
    {
        try {
            if ($provider->supportsCancel()) {
                $provider->cancelOperation($operation);
            }
        } catch (\Throwable $e) {
            $this->addWarningMessage(LangMsg::get('DEFERRED_RESULT_COLLECTOR_CANCEL_FAILED', [
                '#ID#' => $id,
                '#MESSAGE#' => $e->getMessage(),
            ]));
        }
    }

    



    private function sweepCancelled(int $profileId): void
    {
        if ($this->timeIsUp()) {
            $this->limitReached = true;

            return;
        }

        foreach ($this->storage->selectCancelPending($profileId, self::CANCEL_SWEEP_LIMIT) as $row) {
            if ($this->timeIsUp()) {
                $this->limitReached = true;
                break;
            }

            try {
                $operation = self::parseOperation($row);
                if ($operation !== null) {
                    $provider = $this->resolveProvider($profileId);
                    $deferred = $provider !== null ? self::matchProvider($provider, $operation) : null;
                    if ($deferred instanceof DeferredGenerationAwareInterface) {
                        $this->sendCancel($row['ID'], $deferred, $operation);
                    }
                }
                if ($this->storage->markCancelSent($row['ID'])) {
                    $this->cancelSent++;
                }
            } catch (\Throwable $e) {
                $this->addWarningMessage(LangMsg::get('DEFERRED_RESULT_COLLECTOR_ROW_EXCEPTION', [
                    '#ID#' => $row['ID'],
                    '#MESSAGE#' => $e->getMessage(),
                ]));
            }
        }
    }

    



    private function resolveProvider(int $profileId): ?ProviderInterface
    {
        if ($this->providerResolved) {
            return $this->provider;
        }
        $this->providerResolved = true;

        if ($this->providerOverride !== null) {
            $this->provider = $this->providerOverride;

            return $this->provider;
        }

        try {
            $this->provider = $this->createProfileProvider($profileId);
        } catch (\Throwable $e) {
            $this->provider = null;
            $this->addWarningMessage(LangMsg::get('DEFERRED_RESULT_COLLECTOR_PROVIDER_UNAVAILABLE', [
                '#PROFILE_ID#' => $profileId,
                '#MESSAGE#' => $e->getMessage(),
            ]));
        }

        return $this->provider;
    }

    



    private function createProfileProvider(int $profileId): ProviderInterface
    {
        $manager = ProfileManager::getInstance();
        try {
            $previousProfileId = $manager->getProfileId();
        } catch (\Throwable $e) {
            unset($e);
            $previousProfileId = 0;
        }

        try {
            if ($previousProfileId !== $profileId) {
                $manager->setProfileId($profileId);
            }

            $providerCode = GeneralSettings::getProviderType();
            $providerType = ProviderType::tryFrom($providerCode);
            if ($providerType === null) {
                throw new \UnexpectedValueException(LangMsg::get('DEFERRED_RESULT_COLLECTOR_UNKNOWN_PROVIDER', [
                    '#PROVIDER#' => $providerCode,
                ]));
            }

            return ProviderFactory::create(ProviderConfigFactory::create(
                $providerType,
                GeneralSettings::getApiKey(),
                SettingsUtils::resolveModel(),
            ));
        } finally {
            if ($previousProfileId > 0 && $previousProfileId !== $profileId) {
                try {
                    $manager->setProfileId($previousProfileId);
                } catch (\Throwable $e) {
                    
                    unset($e);
                }
            }
        }
    }

    



    private static function matchProvider(ProviderInterface $provider, DeferredOperation $operation): DeferredGenerationAwareInterface|string
    {
        $actual = $provider->getConfig()->type;
        if (!$provider instanceof DeferredGenerationAwareInterface) {
            return LangMsg::get('DEFERRED_RESULT_COLLECTOR_PROVIDER_NOT_DEFERRED', [
                '#EXPECTED#' => $operation->provider->value,
                '#ACTUAL#' => $actual->value,
            ]);
        }
        if ($actual !== $operation->provider) {
            return LangMsg::get('DEFERRED_RESULT_COLLECTOR_PROVIDER_MISMATCH', [
                '#EXPECTED#' => $operation->provider->value,
                '#ACTUAL#' => $actual->value,
            ]);
        }

        return $provider;
    }

    


    private static function parseOperation(array $row): ?DeferredOperation
    {
        $data = $row['OPERATION_DATA'];

        return is_array($data) ? DeferredOperation::fromArray($data) : null;
    }

    
    public static function clampHint(int $seconds): int
    {
        return max(self::HINT_MIN_SECONDS, min(self::HINT_MAX_SECONDS, $seconds));
    }

    
    public static function backoffSeconds(int $pollCount): int
    {
        $exponent = max(0, min($pollCount, self::BACKOFF_MAX_EXPONENT));

        return min(self::BACKOFF_BASE_SECONDS * (2 ** $exponent), self::BACKOFF_MAX_SECONDS);
    }

    private function timeIsUp(): bool
    {
        return microtime(true) - $this->startedAt >= $this->maxSeconds;
    }

    private function buildStats(): DeferredCollectStats
    {
        return new DeferredCollectStats(
            polled: $this->polled,
            ready: $this->ready,
            pending: $this->pending,
            transient: $this->transient,
            failed: $this->failed,
            expired: $this->expired,
            cancelled: $this->cancelled,
            cancelSent: $this->cancelSent,
            lockBusy: false,
            limitReached: $this->limitReached,
        );
    }

    
    private function report(int $profileId, DeferredCollectStats $stats): void
    {
        try {
            if ($stats->limitReached) {
                $this->addInfoMessage(LangMsg::get('DEFERRED_RESULT_COLLECTOR_LIMIT_REACHED', [
                    '#PROFILE_ID#' => $profileId,
                    '#MAX_POLLS#' => $this->maxPolls,
                    '#MAX_SECONDS#' => $this->maxSeconds,
                ]));
            }
            $this->addInfoMessage(LangMsg::get('DEFERRED_RESULT_COLLECTOR_SUMMARY', [
                '#PROFILE_ID#' => $profileId,
                '#POLLED#' => $stats->polled,
                '#READY#' => $stats->ready,
                '#PENDING#' => $stats->pending,
                '#TRANSIENT#' => $stats->transient,
                '#FAILED#' => $stats->failed,
                '#EXPIRED#' => $stats->expired,
                '#CANCELLED#' => $stats->cancelled,
                '#CANCEL_SENT#' => $stats->cancelSent,
            ]));

            if ($stats->hasTerminalOutcomes()) {
                JournalManager::getInstance()->log(
                    profileId: $profileId,
                    entityType: GenerationWorker::resolveEntityTypeLabel(),
                    entityId: null,
                    action: JournalAction::OTHER,
                    payload: ['action' => self::JOURNAL_ACTION] + $stats->toArray(),
                );
            }
        } catch (\Throwable $e) {
            unset($e);
        }
    }
}
