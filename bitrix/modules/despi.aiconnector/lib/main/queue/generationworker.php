<?php


namespace Despi\Aiconnector\Main\Queue;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Result;
use Bitrix\Main\Error;
use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Core\Debug\Logging;
use Despi\Aiconnector\Core\Journal\JournalManager;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Core\Tasker\Worker\DefaultTaskerWorker;
use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerTable;
use Despi\Aiconnector\Main\Dto\PipelineResult;
use Despi\Aiconnector\Main\Dto\ProviderConfig;
use Despi\Aiconnector\Main\Dto\TokenUsage;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\PipelineFailureKind;
use Despi\Aiconnector\Main\Enum\ProviderErrorScope;
use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Enum\TaskStatus;
use Despi\Aiconnector\Main\Pipeline\Pipeline;
use Despi\Aiconnector\Main\Pipeline\PipelineStepsParser;
use Despi\Aiconnector\Main\Pipeline\TickBudget;
use Despi\Aiconnector\Main\Pipeline\Validator\PipelineValidator;
use Despi\Aiconnector\Main\Provider\Balance\BalanceAwareInterface;
use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\ProviderConfigFactory;
use Despi\Aiconnector\Main\Provider\ProviderFactory;
use Despi\Aiconnector\Main\Queue\Deferred\DeferredCollectStats;
use Despi\Aiconnector\Main\Queue\Deferred\DeferredResultCollector;
use Despi\Aiconnector\Main\Iblock\DataSourceService;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\Map\GeneralSettings;
use Despi\Aiconnector\Main\Settings\SettingsUtils;
use Despi\Aiconnector\Main\Storage\EntityStateStorage;
use Despi\Aiconnector\Main\Storage\GenerationQueueFormat;
use Despi\Aiconnector\Main\Storage\Orm\EntityStateTable;
use Despi\Aiconnector\Main\Storage\PipelineStepRunStorage;

class GenerationWorker extends DefaultTaskerWorker
{
    use Logging;

    public const JOURNAL_ENTITY_TYPE = 'queue_agent';
    public const JOURNAL_ENTITY_TYPE_LANG_ID = 'JOURNAL_ENTITY_TYPE_QUEUE_AGENT_LABEL';
    public const JOURNAL_ACTION_ABORT_ERROR_THRESHOLD = 'abort_error_threshold';
    public const JOURNAL_ACTION_ABORT_PREFLIGHT = 'abort_preflight';
    public const JOURNAL_ACTION_ABORT_PROVIDER_FATAL = 'abort_provider_fatal';

    
    public const ABORT_REASON_PIPELINE_INVALID = 'pipeline_invalid';
    public const ABORT_REASON_PROVIDER_BALANCE = 'provider_balance';
    public const ABORT_REASON_PROVIDER_FATAL = 'provider_fatal';

    
    public const RESULT_STATUS_ENTITY_MISSING = 'entity_missing';
    public const RESULT_KEY_ENTITY_MISSING = GenerationQueueFormat::RESULT_KEY_ENTITY_MISSING;

    



    public const DEFER_REASON_WAITING = 'waiting';
    public const DEFER_REASON_BUDGET_EXHAUSTED = 'budget_exhausted';

    private const MODULE_ID = 'despi.aiconnector';
    
    private const ENTITY_STATE_BACKFILLED_OPTION_PREFIX = 'entity_state_backfilled_';

    private int $profileId;

    
    private int $previousProfileId = 0;

    





    private array $entityContextByTask = [];

    




    private ?TickBudget $tickBudget = null;
    private int $deferredWaitingCount = 0;
    private int $deferredBudgetCount = 0;
    private int $finishedCount = 0;

    
    private ?DeferredCollectStats $collectStats = null;

    public function __construct(int $profileId)
    {
        $this->profileId = $profileId;
        parent::__construct();
    }

    protected function initializeWorker(): void
    {
        
        
        
        $this->previousProfileId = ProfileManager::getInstance()->getProfileId();
        ProfileManager::getInstance()->setProfileId($this->profileId);
        $this->lineId = GenerationTasker::getInstance($this->profileId)->getLineId();
        
        
        $this->batchLimit = QueueConfig::getBatchLimit();
        
        
        
        $this->orderBy = ['DEFER_COUNT' => 'DESC', 'ID' => 'ASC'];
        
        $this->timeBudgetSeconds = QueueConfig::getTickTimeBudgetSeconds();
        
        
        $this->deferLimit = 0;
        $this->errorThreshold = QueueConfig::getErrorThreshold();
        
        $this->errorThresholdWindowSeconds = self::resolveErrorWindowSeconds(
            QueueAgentManager::getInstalledAt($this->profileId),
            time()
        );
        
        
        $this->retryBaseDelaySeconds = QueueConfig::getBaseDelaySeconds();
        
        
        
        
        $this->applyFinalizedRetention();
        $this->resetTickState();
    }

    



    protected function resolveTickBudgetLimit(): int
    {
        return QueueConfig::getTickBudget();
    }

    
    private function resetTickState(): void
    {
        $this->tickBudget = new TickBudget($this->resolveTickBudgetLimit());
        $this->deferredWaitingCount = 0;
        $this->deferredBudgetCount = 0;
        $this->finishedCount = 0;
        $this->collectStats = null;
    }

    
    private function tickBudget(): TickBudget
    {
        if ($this->tickBudget === null) {
            $this->tickBudget = new TickBudget($this->resolveTickBudgetLimit());
        }
        return $this->tickBudget;
    }

    
    private function applyFinalizedRetention(): void
    {
        $this->finalizedRetentionByStatus = self::isEntityStateBackfilled($this->profileId)
            ? QueueConfig::getFinalizedRetentionByStatus()
            : [];
    }

    
    public static function entityStateBackfilledOptionName(int $profileId): string
    {
        return self::ENTITY_STATE_BACKFILLED_OPTION_PREFIX . $profileId;
    }

    public static function isEntityStateBackfilled(int $profileId): bool
    {
        return Option::get(self::MODULE_ID, self::entityStateBackfilledOptionName($profileId), '') !== '';
    }

    
    public static function forgetEntityStateBackfill(int $profileId): void
    {
        Option::delete(self::MODULE_ID, ['name' => self::entityStateBackfilledOptionName($profileId)]);
    }

    






    private function ensureEntityStateBackfilled(): void
    {
        if (self::isEntityStateBackfilled($this->profileId)) {
            return;
        }

        
        
        if (!EntityStateTable::getEntity()->getConnection()->isTableExists(EntityStateTable::getTableName())) {
            $this->finalizedRetentionByStatus = [];
            $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_ENTITY_STATE_TABLE_MISSING', [
                '#PROFILE_ID#' => $this->profileId,
            ]));
            return;
        }

        try {
            $dataSource = new DataSourceService();
            $count = $this->createEntityStateStorage()->backfillFromQueue(
                $this->profileId,
                $dataSource->resolveEntityType(),
                $dataSource->resolveEntitySourceId()
            );
            Option::set(self::MODULE_ID, self::entityStateBackfilledOptionName($this->profileId), (string)time());
        } catch (\Throwable $e) {
            $this->finalizedRetentionByStatus = [];
            $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_ENTITY_STATE_BACKFILL_FAILED', [
                '#PROFILE_ID#' => $this->profileId,
                '#MESSAGE#' => $e->getMessage(),
            ]));
            return;
        }

        $this->addInfoMessage(LangMsg::get('GENERATION_WORKER_ENTITY_STATE_BACKFILLED', [
            '#PROFILE_ID#' => $this->profileId,
            '#COUNT#' => $count,
        ]));
        $this->applyFinalizedRetention();
    }

    
    protected function createEntityStateStorage(): EntityStateStorage
    {
        return new EntityStateStorage();
    }

    




    public function execute(): Result
    {
        try {
            return parent::execute();
        } finally {
            $this->restoreProfile();
        }
    }

    private function restoreProfile(): void
    {
        if ($this->previousProfileId <= 0 || $this->previousProfileId === $this->profileId) {
            return;
        }

        try {
            ProfileManager::getInstance()->setProfileId($this->previousProfileId);
        } catch (\Throwable $e) {
            
            unset($e);
        }
    }

    





    public static function resolveErrorWindowSeconds(?int $installedAt, int $now): int
    {
        $window = QueueConfig::getErrorThresholdWindowSeconds();
        if ($installedAt !== null) {
            $window = min($window, $now - $installedAt);
        }
        return max(1, $window);
    }

    protected function validateProcess(): void
    {
        if ($this->profileId <= 0) {
            throw new \Bitrix\Main\SystemException('Profile ID must be greater than 0');
        }
    }

    




    protected function beforeRun(): void
    {
        $this->resetTickState();
        $this->addInfoMessage(LangMsg::get('GENERATION_WORKER_PREPARED', [
            '#PROFILE_ID#' => $this->profileId,
            '#LINE_ID#' => $this->lineId,
            '#BATCH_LIMIT#' => $this->batchLimit,
            '#TICK_BUDGET#' => $this->tickBudget()->limit(),
            '#ERROR_THRESHOLD#' => $this->errorThreshold,
        ]));
        $this->ensureEntityStateBackfilled();
        $this->collectDeferredResults();
    }

    




    private function collectDeferredResults(): void
    {
        try {
            $collector = $this->createDeferredResultCollector();
            $logger = $this->getLogger();
            if ($logger !== null) {
                $collector->setLogger($logger);
            }
            $this->collectStats = $collector->collect($this->profileId);
        } catch (\Throwable $e) {
            $this->collectStats = null;
            $this->addWarningMessage(LangMsg::get('GENERATION_WORKER_DEFERRED_COLLECT_FAILED', [
                '#PROFILE_ID#' => $this->profileId,
                '#MESSAGE#' => $e->getMessage(),
            ]));
        }
    }

    
    protected function createDeferredResultCollector(): DeferredResultCollector
    {
        return new DeferredResultCollector();
    }

    
    protected function createPipelineStepRunStorage(): PipelineStepRunStorage
    {
        return new PipelineStepRunStorage();
    }

    




    protected function checkCanProcess(): Result
    {
        $result = new Result();

        $report = PipelineValidator::validateProfile();
        if (!$report->isValid()) {
            $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_PREFLIGHT_PIPELINE_INVALID', [
                '#REASONS#' => $report->getSummary(),
            ]));
            foreach ($report->getMessages() as $message) {
                $result->addError(new Error($message));
            }
            $result->setData(['abort_reason' => self::ABORT_REASON_PIPELINE_INVALID]);
            return $result;
        }

        $balanceError = $this->checkProviderBalance();
        if ($balanceError !== null) {
            $result->addError(new Error($balanceError));
            $result->setData(['abort_reason' => self::ABORT_REASON_PROVIDER_BALANCE]);
            return $result;
        }

        return $result;
    }

    






    private function checkProviderBalance(): ?string
    {
        try {
            $provider = ProviderFactory::create($this->getProviderConfig());
        } catch (\Throwable $e) {
            $this->addWarningMessage(LangMsg::get('GENERATION_WORKER_PREFLIGHT_BALANCE_FAILED', [
                '#MESSAGE#' => $e->getMessage(),
            ]));
            return null;
        }

        if (!$provider instanceof BalanceAwareInterface) {
            return null;
        }

        try {
            $balance = $provider->getBalance();
        } catch (\Throwable $e) {
            $this->addWarningMessage(LangMsg::get('GENERATION_WORKER_PREFLIGHT_BALANCE_FAILED', [
                '#MESSAGE#' => $e->getMessage(),
            ]));
            return null;
        }

        $amount = number_format($balance->available, 4, '.', '');
        $this->addInfoMessage(LangMsg::get('GENERATION_WORKER_PREFLIGHT_BALANCE', [
            '#AMOUNT#' => $amount,
            '#CURRENCY#' => $balance->currency,
        ]));

        if ($balance->isExhausted()) {
            $message = LangMsg::get('GENERATION_WORKER_PREFLIGHT_BALANCE_EXHAUSTED', [
                '#AMOUNT#' => $amount,
                '#CURRENCY#' => $balance->currency,
            ]);
            $this->addErrorMessage($message);
            return $message;
        }

        return null;
    }

    


    protected function createPipeline(): Pipeline
    {
        return new Pipeline();
    }

    










    private function buildPipelineOutcome(
        array $pipelineResult,
        int $taskId,
        EntityType $entityType,
        int $entityId,
    ): Result {
        $result = new Result();
        $status = $pipelineResult['status'];

        if ($status !== TaskStatus::Failed) {
            $resultsCount = count($pipelineResult['results']);
            $tokens = $pipelineResult['totalTokens']->toArray();
            $this->addSuccessMessage(LangMsg::get('GENERATION_WORKER_TASK_PIPELINE_SUCCESS', [
                '#TASK_ID#' => $taskId,
                '#STATUS#' => $status->value,
                '#RESULTS#' => $resultsCount,
                '#TOKENS#' => self::stringifyData($tokens),
            ]));

            $result->setData([
                'status' => $status->value,
                'results_count' => $resultsCount,
                'total_tokens' => $tokens,
            ]);
            return $result;
        }

        $failureKind = $pipelineResult['failureKind'] ?? self::detectFailureKindInResults($pipelineResult['results']);

        if ($failureKind === PipelineFailureKind::EntityMissing) {
            
            $this->addWarningMessage(LangMsg::get('GENERATION_WORKER_TASK_ENTITY_MISSING', [
                '#TASK_ID#' => $taskId,
                '#ENTITY_TYPE#' => $entityType->value,
                '#ENTITY_ID#' => $entityId,
            ]));
            $result->setData([
                'status' => self::RESULT_STATUS_ENTITY_MISSING,
                self::RESULT_KEY_ENTITY_MISSING => true,
            ]);
            return $result;
        }

        $errors = $pipelineResult['errors'];
        $errorMessage = $errors !== []
            ? implode('; ', $errors)
            : LangMsg::get('GENERATION_WORKER_TASK_PIPELINE_FAILED_DEFAULT');
        $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_TASK_PIPELINE_FAILED', [
            '#TASK_ID#' => $taskId,
            '#ERROR_MESSAGE#' => $errorMessage,
        ]));

        if ($failureKind === PipelineFailureKind::QueueFatal) {
            $queueFatalError = self::findQueueFatalError($pipelineResult['results']) ?? $errorMessage;
            return $this->deferAndAbortQueue($taskId, $queueFatalError);
        }

        $result->addError(new Error($errorMessage));

        if (
            $failureKind === PipelineFailureKind::StepFatal
            || $failureKind === PipelineFailureKind::DemoLimit
            || $failureKind === PipelineFailureKind::ValidationFailed
        ) {
            $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_TASK_FATAL', [
                '#TASK_ID#' => $taskId,
                '#KIND#' => $failureKind->value,
            ]));
            $result->setData([self::RESULT_KEY_FATAL => true]);
        }

        return $result;
    }

    






    private static function detectFailureKindInResults(array $results): PipelineFailureKind
    {
        $lastFailed = null;
        foreach ($results as $stepResult) {
            if ($stepResult->errorScope === ProviderErrorScope::QueueFatal) {
                return PipelineFailureKind::QueueFatal;
            }
            if (!$stepResult->isCompleted() && !$stepResult->skipped && !$stepResult->itemSkipped) {
                $lastFailed = $stepResult;
            }
        }
        if ($lastFailed !== null && $lastFailed->validationFailed) {
            return PipelineFailureKind::ValidationFailed;
        }
        return PipelineFailureKind::fromErrorScope($lastFailed?->errorScope);
    }

    




    private static function findQueueFatalError(array $results): ?string
    {
        foreach ($results as $stepResult) {
            if ($stepResult->errorScope === ProviderErrorScope::QueueFatal) {
                return $stepResult->error;
            }
        }
        return null;
    }

    




    private function deferOnQueueFatalException(\Throwable $e, int $taskId): ?Result
    {
        if ($e instanceof ProviderException && $e->scope === ProviderErrorScope::QueueFatal) {
            return $this->deferAndAbortQueue($taskId, $e->getMessage());
        }
        return null;
    }

    




    private function deferAndAbortQueue(int $taskId, string $error): Result
    {
        $this->addWarningMessage(LangMsg::get('GENERATION_WORKER_QUEUE_FATAL_DETECTED', [
            '#ERROR#' => $error,
        ]));
        $this->addWarningMessage(LangMsg::get('GENERATION_WORKER_TASK_DEFERRED', [
            '#TASK_ID#' => $taskId,
            '#ERROR#' => $error,
        ]));
        $this->requestQueueAbort(self::ABORT_REASON_PROVIDER_FATAL, [$error]);

        $result = new Result();
        $result->setData([
            self::RESULT_KEY_DEFERRED => true,
            self::RESULT_KEY_REASON => self::ABORT_REASON_PROVIDER_FATAL,
            'error' => $error,
        ]);
        return $result;
    }

    





    private static function readOutcome(array $pipelineResult): string
    {
        $outcome = $pipelineResult['outcome'] ?? null;
        if ($outcome === Pipeline::OUTCOME_WAITING || $outcome === Pipeline::OUTCOME_BUDGET_EXHAUSTED) {
            return $outcome;
        }
        return Pipeline::OUTCOME_FINISHED;
    }

    




    private static function readRetryAfter(array $pipelineResult): int
    {
        $retryAfter = $pipelineResult['retryAfter'] ?? 0;
        return is_numeric($retryAfter) ? max(0, (int)$retryAfter) : 0;
    }

    



    private function deferWaiting(int $taskId, int $retryAfter): Result
    {
        unset($this->entityContextByTask[$taskId]);
        $this->deferredWaitingCount++;
        $this->addInfoMessage(LangMsg::get('GENERATION_WORKER_TASK_WAITING', [
            '#TASK_ID#' => $taskId,
            '#RETRY_AFTER#' => $retryAfter,
        ]));

        return self::deferredResult(self::DEFER_REASON_WAITING, $retryAfter);
    }

    



    private function deferForBudget(int $taskId): Result
    {
        unset($this->entityContextByTask[$taskId]);
        $this->deferredBudgetCount++;
        $budget = $this->tickBudget();
        $this->addInfoMessage(LangMsg::get('GENERATION_WORKER_TASK_BUDGET_EXHAUSTED', [
            '#TASK_ID#' => $taskId,
            '#SPENT#' => $budget->spent(),
            '#LIMIT#' => $budget->limit(),
        ]));

        return self::deferredResult(self::DEFER_REASON_BUDGET_EXHAUSTED, 0);
    }

    private static function deferredResult(string $reason, int $retryAfter): Result
    {
        $result = new Result();
        $result->setData([
            self::RESULT_KEY_DEFERRED => true,
            self::RESULT_KEY_RETRY_AFTER => $retryAfter,
            self::RESULT_KEY_REASON => $reason,
        ]);
        return $result;
    }

    protected function processTask(TaskerItem $task): Result
    {
        $result = new Result();
        $taskId = $task->getId() ?? 0;
        $taskTag = $task->getTag();
        unset($this->entityContextByTask[$taskId]);

        $this->addInfoMessage(LangMsg::get('GENERATION_WORKER_TASK_START', [
            '#TASK_ID#' => $taskId,
            '#TASK_TAG#' => $taskTag,
        ]));

        try {
            
            $taskData = $task->getData();

            $profileId = isset($taskData['profile_id']) && is_numeric($taskData['profile_id'])
                ? (int)$taskData['profile_id']
                : 0;
            $entityTypeRaw = isset($taskData['entity_type']) && is_string($taskData['entity_type'])
                ? $taskData['entity_type']
                : '';
            $entityTypeId = isset($taskData['entity_type_id']) && is_numeric($taskData['entity_type_id'])
                ? (int)$taskData['entity_type_id']
                : 0;
            $entityId = isset($taskData['entity_id']) && is_numeric($taskData['entity_id'])
                ? (int)$taskData['entity_id']
                : 0;

            if ($profileId <= 0 || $entityTypeRaw === '' || $entityTypeId <= 0 || $entityId <= 0) {
                $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_TASK_DATA_INVALID', [
                    '#TASK_ID#' => $taskId,
                ]));
                $result->addError(new Error(
                    LangMsg::get('GENERATION_WORKER_TASK_DATA_INVALID_ERROR')
                ));
                
                $result->setData([self::RESULT_KEY_FATAL => true]);
                return $result;
            }

            $entityType = EntityType::tryFrom($entityTypeRaw);
            if ($entityType === null) {
                $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_TASK_UNKNOWN_ENTITY_TYPE', [
                    '#TASK_ID#' => $taskId,
                    '#ENTITY_TYPE#' => $entityTypeRaw,
                ]));
                $result->addError(new Error(LangMsg::get('GENERATION_WORKER_TASK_UNKNOWN_ENTITY_TYPE_ERROR', [
                    '#ENTITY_TYPE#' => $entityTypeRaw,
                ])));
                $result->setData([self::RESULT_KEY_FATAL => true]);
                return $result;
            }

            
            if ($taskId > 0) {
                $this->entityContextByTask[$taskId] = [
                    'profileId' => $profileId,
                    'entityType' => $entityType,
                    'entityTypeId' => $entityTypeId,
                    'entityId' => $entityId,
                    'entityMissing' => false,
                ];
            }

            
            
            if ($this->tickBudget()->isExhausted()) {
                return $this->deferForBudget($taskId);
            }

            
            
            $providerConfig = $this->getProviderConfig();
            $stepEntries = $this->getProfileStepEntries();
            $retryConfig = QueueConfig::getRetryConfig();

            $this->addInfoMessage(LangMsg::get('GENERATION_WORKER_TASK_PIPELINE_EXECUTE', [
                '#TASK_ID#' => $taskId,
                '#ENTITY_TYPE#' => $entityType->value,
                '#ENTITY_TYPE_ID#' => $entityTypeId,
                '#ENTITY_ID#' => $entityId,
                '#STEPS#' => count($stepEntries),
            ]));

            $pipeline = $this->createPipeline();

            try {
                $pipelineResult = $pipeline->execute(
                    $profileId,
                    $entityType,
                    $entityTypeId,
                    $entityId,
                    $providerConfig,
                    $stepEntries,
                    $retryConfig,
                    $taskId,
                    $this->tickBudget(),
                );

                $executorOutcome = self::readOutcome($pipelineResult);
                if ($executorOutcome === Pipeline::OUTCOME_WAITING) {
                    return $this->deferWaiting($taskId, self::readRetryAfter($pipelineResult));
                }
                if ($executorOutcome === Pipeline::OUTCOME_BUDGET_EXHAUSTED) {
                    return $this->deferForBudget($taskId);
                }

                $outcome = $this->buildPipelineOutcome($pipelineResult, $taskId, $entityType, $entityId);
                
                if (($outcome->getData()[self::RESULT_KEY_DEFERRED] ?? false) !== true) {
                    $this->finishedCount++;
                }
                if (($outcome->getData()[self::RESULT_KEY_ENTITY_MISSING] ?? false) === true
                    && isset($this->entityContextByTask[$taskId])
                ) {
                    $this->entityContextByTask[$taskId]['entityMissing'] = true;
                }
                return $outcome;

            } catch (\Throwable $e) {
                $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_TASK_PIPELINE_EXCEPTION', [
                    '#TASK_ID#' => $taskId,
                    '#MESSAGE#' => $e->getMessage(),
                    '#FILE#' => $e->getFile(),
                    '#LINE#' => $e->getLine(),
                ]));
                $deferred = $this->deferOnQueueFatalException($e, $taskId);
                if ($deferred !== null) {
                    return $deferred;
                }
                $result->addError(new Error(
                    LangMsg::get('GENERATION_WORKER_TASK_PIPELINE_EXCEPTION_RESULT_ERROR', [
                        '#MESSAGE#' => $e->getMessage(),
                    ])
                ));
            }

        } catch (\Throwable $e) {
            $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_TASK_UNCAUGHT_EXCEPTION', [
                '#TASK_ID#' => $taskId,
                '#MESSAGE#' => $e->getMessage(),
                '#FILE#' => $e->getFile(),
                '#LINE#' => $e->getLine(),
            ]));
            $deferred = $this->deferOnQueueFatalException($e, $taskId);
            if ($deferred !== null) {
                return $deferred;
            }
            $result->addError(new Error(
                LangMsg::get('GENERATION_WORKER_TASK_EXCEPTION_RESULT_ERROR', [
                    '#MESSAGE#' => $e->getMessage(),
                ])
            ));
        }

        return $result;
    }

    





    protected function onTaskFinalized(TaskerItem $task, string $finalStatus): void
    {
        $taskId = $task->getId() ?? 0;
        $context = $this->entityContextByTask[$taskId] ?? null;
        unset($this->entityContextByTask[$taskId]);

        if ($context === null || $context['entityMissing']) {
            return;
        }

        try {
            $row = TaskerTable::getList([
                'select' => ['ATTEMPT', 'LAST_ERROR'],
                'filter' => ['=ID' => $taskId],
                'limit' => 1,
            ])->fetch();
            $attempt = is_array($row) && is_numeric($row['ATTEMPT'] ?? null) ? (int)$row['ATTEMPT'] : 0;
            $error = $finalStatus === TaskerItem::STATUS_FAILED
                && is_array($row)
                && is_string($row['LAST_ERROR'] ?? null)
                ? $row['LAST_ERROR']
                : '';

            $this->createEntityStateStorage()->recordFinal(
                $context['profileId'],
                $context['entityType'],
                $context['entityTypeId'],
                $context['entityId'],
                $taskId,
                $finalStatus,
                $attempt,
                $error,
                new DateTime()
            );
        } catch (\Throwable $e) {
            $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_ENTITY_STATE_RECORD_FAILED', [
                '#TASK_ID#' => $taskId,
                '#MESSAGE#' => $e->getMessage(),
            ]));
        }
    }

    




    protected function onFinalizedTasksCleaned(array $deletedByStatus): void
    {
        $parts = [];
        foreach ($deletedByStatus as $status => $count) {
            $parts[] = $status . ': ' . $count;
        }
        $this->addInfoMessage(LangMsg::get('GENERATION_WORKER_FINALIZED_CLEANED', [
            '#LINE_ID#' => $this->lineId,
            '#DETAILS#' => implode(', ', $parts),
        ]));
    }

    private function getProviderConfig(): ProviderConfig
    {
        $providerCode = GeneralSettings::getProviderType();
        $providerType = ProviderType::tryFrom($providerCode);

        if ($providerType === null) {
            throw new \Bitrix\Main\SystemException("Unknown provider type: {$providerCode}");
        }

        return ProviderConfigFactory::create(
            $providerType,
            GeneralSettings::getApiKey(),
            SettingsUtils::resolveModel(),
        );
    }

    






    protected function getProfileStepEntries(): array
    {
        return PipelineStepsParser::parseWithRaw();
    }

    protected function finalizeProcess(Result $result): void
    {
        $data = $result->getData();
        $this->addInfoMessage(LangMsg::get('GENERATION_WORKER_BATCH_FINALIZE', [
            '#DATA#' => self::stringifyData($data),
        ]));

        if (!$result->isSuccess()) {
            foreach ($result->getErrorMessages() as $err) {
                $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_BATCH_ERROR', [
                    '#ERROR#' => $err,
                ]));
            }
        }

        
        if (self::isLineBusySkip($data)) {
            return;
        }

        $stats = $this->buildTickStats();
        try {
            QueueTickStats::save($this->profileId, $stats);
        } catch (\Throwable $e) {
            
            $this->addWarningMessage(LangMsg::get('GENERATION_WORKER_TICK_STATS_SAVE_FAILED', [
                '#MESSAGE#' => $e->getMessage(),
            ]));
        }
        $this->cleanupFinishedStepRuns();

        $this->addInfoMessage(LangMsg::get('GENERATION_WORKER_TICK_SUMMARY', [
            '#PROFILE_ID#' => $this->profileId,
            '#BUDGET#' => $stats['budget'],
            '#SPENT#' => $stats['spent'],
            '#READY#' => $stats['collected']['ready'],
            '#POLLED#' => $stats['collected']['polled'],
            '#DEFERRED_WAITING#' => $stats['deferredWaiting'],
            '#DEFERRED_BUDGET#' => $stats['deferredBudget'],
            '#FINISHED#' => $stats['finished'],
        ]));
    }

    




    private static function isLineBusySkip(array $data): bool
    {
        return ($data[self::RESULT_KEY_SKIPPED] ?? false) === true
            && ($data[self::RESULT_KEY_REASON] ?? null) === self::REASON_LINE_BUSY;
    }

    




    private function buildTickStats(): array
    {
        $budget = $this->tickBudget();
        $collect = $this->collectStats;

        return [
            'at' => time(),
            'budget' => $budget->limit(),
            'spent' => $budget->spent(),
            'collected' => [
                'polled' => $collect !== null ? $collect->polled : 0,
                'ready' => $collect !== null ? $collect->ready : 0,
                'failed' => $collect !== null ? $collect->failed : 0,
                'expired' => $collect !== null ? $collect->expired : 0,
                'cancelled' => $collect !== null ? $collect->cancelled : 0,
            ],
            'deferredWaiting' => $this->deferredWaitingCount,
            'deferredBudget' => $this->deferredBudgetCount,
            'finished' => $this->finishedCount,
        ];
    }

    
    private function cleanupFinishedStepRuns(): void
    {
        try {
            $deleted = $this->createPipelineStepRunStorage()->cleanupFinished();
        } catch (\Throwable $e) {
            $this->addWarningMessage(LangMsg::get('GENERATION_WORKER_STEP_RUNS_CLEANUP_FAILED', [
                '#MESSAGE#' => $e->getMessage(),
            ]));
            return;
        }

        if ($deleted > 0) {
            $this->addInfoMessage(LangMsg::get('GENERATION_WORKER_STEP_RUNS_CLEANED', [
                '#COUNT#' => $deleted,
            ]));
        }
    }

    protected function handleProcessException(\Throwable $e, Result $result): void
    {
        unset($result);
        $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_CRITICAL_EXCEPTION', [
            '#MESSAGE#' => $e->getMessage(),
            '#FILE#' => $e->getFile(),
            '#LINE#' => $e->getLine(),
        ]));
        $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_TRACE', [
            '#TRACE#' => $e->getTraceAsString(),
        ]));
    }

    



    protected function onStaleTasksReclaimed(int $released, int $reclaimed): void
    {
        $this->addWarningMessage(LangMsg::get('GENERATION_WORKER_STALE_RECLAIMED', [
            '#RELEASED#' => $released,
            '#RECLAIMED#' => $reclaimed,
        ]));
    }

    protected function handleEmptyTasks(): void
    {
        $this->addInfoMessage(LangMsg::get('GENERATION_WORKER_QUEUE_EMPTY', [
            '#LINE_ID#' => $this->lineId,
        ]));
    }

    







    protected function handleErrorThresholdAbort(int $errorCount, int $threshold): void
    {
        $this->addWarningMessage(LangMsg::get('GENERATION_WORKER_ERROR_THRESHOLD_REACHED', [
            '#ERROR_COUNT#' => $errorCount,
            '#THRESHOLD#' => $threshold,
        ]));

        $this->deactivateAgentAndJournal(self::JOURNAL_ACTION_ABORT_ERROR_THRESHOLD, [
            'line_id' => $this->lineId,
            'error_count' => $errorCount,
            'threshold' => $threshold,
        ]);
    }

    






    protected function handleQueueAbort(string $reason, array $messages): void
    {
        $this->addWarningMessage(LangMsg::get('GENERATION_WORKER_QUEUE_ABORT', [
            '#REASON#' => $reason,
            '#MESSAGES#' => $messages !== [] ? implode('; ', $messages) : '-',
        ]));

        $journalAction = $reason === self::ABORT_REASON_PROVIDER_FATAL
            ? self::JOURNAL_ACTION_ABORT_PROVIDER_FATAL
            : self::JOURNAL_ACTION_ABORT_PREFLIGHT;

        $this->deactivateAgentAndJournal($journalAction, [
            'line_id' => $this->lineId,
            'reason' => $reason,
            'messages' => $messages,
        ]);
    }

    







    private function rememberStopReason(string $journalAction, array $payload): void
    {
        if ($journalAction === self::JOURNAL_ACTION_ABORT_ERROR_THRESHOLD) {
            QueueAgentManager::markStopped(
                $this->profileId,
                QueueAgentManager::STOP_REASON_ERROR_THRESHOLD,
                [],
                is_int($payload['error_count'] ?? null) ? $payload['error_count'] : 0,
                is_int($payload['threshold'] ?? null) ? $payload['threshold'] : 0,
            );
            return;
        }

        $reason = is_string($payload['reason'] ?? null) ? $payload['reason'] : '';
        $messages = is_array($payload['messages'] ?? null) ? $payload['messages'] : [];
        QueueAgentManager::markStopped($this->profileId, $reason, $messages);
    }

    






    private function deactivateAgentAndJournal(string $journalAction, array $payload): void
    {
        $deactivateResult = QueueAgentManager::deactivate($this->profileId);
        $deactivatedData = $deactivateResult->getData();
        $agentDeactivated = $deactivateResult->isSuccess()
            && (bool)($deactivatedData['deactivated'] ?? false);
        $deactivateError = $deactivateResult->isSuccess()
            ? null
            : ($deactivateResult->getErrorMessages()[0] ?? null);

        $agentId = isset($deactivatedData['id']) && is_int($deactivatedData['id'])
            ? $deactivatedData['id']
            : 0;

        if ($agentDeactivated) {
            $this->rememberStopReason($journalAction, $payload);
            $this->addInfoMessage(LangMsg::get('GENERATION_WORKER_AGENT_DEACTIVATED', [
                '#AGENT_ID#' => $agentId,
            ]));
        } elseif ($deactivateError !== null) {
            $this->addErrorMessage(LangMsg::get('GENERATION_WORKER_AGENT_DEACTIVATION_FAILED', [
                '#ERROR#' => $deactivateError,
            ]));
        }

        $payload['agent_deactivated'] = $agentDeactivated;
        $payload['deactivate_error'] = $deactivateError;

        JournalManager::getInstance()->log(
            profileId: $this->profileId,
            entityType: self::resolveEntityTypeLabel(),
            entityId: $agentId > 0 ? $agentId : null,
            action: $journalAction,
            payload: $payload,
        );
    }

    




    public static function stringifyData(array $data): string
    {
        try {
            return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            unset($e);
            return print_r($data, true);
        }
    }

    
    public static function resolveEntityTypeLabel(): string
    {
        $label = LangMsg::get(self::JOURNAL_ENTITY_TYPE_LANG_ID);
        return $label !== '' ? $label : self::JOURNAL_ENTITY_TYPE;
    }
}
