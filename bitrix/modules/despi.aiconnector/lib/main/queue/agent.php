<?php


namespace Despi\Aiconnector\Main\Queue;

use Bitrix\Main\Error;
use Bitrix\Main\Result;
use Despi\Aiconnector\Core\Debug\Loger;
use Despi\Aiconnector\Core\Profiles\Core\ProfileTable;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class Agent
{
    public const SKIP_REASON_INVALID_PROFILE = 'invalid_profile';
    public const SKIP_REASON_PROFILE_INACTIVE = 'profile_inactive';
    public const FAIL_REASON_EXCEPTION = 'exception';

    private const RUN_MODE_SCHEDULE = 'schedule';
    private const RUN_MODE_MANUAL = 'manual';

    
    public const SWEEP_LIMIT = 50;

    











    public static function executeTasks(int $profileId): string|false
    {
        $result = self::run($profileId, self::RUN_MODE_SCHEDULE);

        $data = $result->getData();
        $skipped = isset($data['skipped']) && $data['skipped'] === true;
        $reason = isset($data['reason']) && is_string($data['reason']) ? $data['reason'] : '';

        if ($skipped && $reason === self::SKIP_REASON_INVALID_PROFILE) {
            return false;
        }

        if ($skipped && $reason === self::SKIP_REASON_PROFILE_INACTIVE && !self::profileExists($profileId)) {
            self::purgeDeletedProfile($profileId);
            return false;
        }

        return QueueAgentManager::getAgentName($profileId);
    }

    




    public static function executeTasksManually(int $profileId): Result
    {
        return self::run($profileId, self::RUN_MODE_MANUAL);
    }

    private static function run(int $profileId, string $mode): Result
    {
        $logger = new Loger();
        $manual = $mode === self::RUN_MODE_MANUAL;
        $modeSuffix = match ($mode) {
            self::RUN_MODE_MANUAL => LangMsg::get('QUEUE_AGENT_LOG_HEAD_MANUAL_SUFFIX'),
            default => '',
        };
        $logHead = LangMsg::get('QUEUE_AGENT_LOG_HEAD', [
            '#PROFILE_ID#' => $profileId,
            '#MANUAL#' => $modeSuffix,
        ]);
        $manualLabel = $manual
            ? LangMsg::get('QUEUE_AGENT_MANUAL_YES')
            : LangMsg::get('QUEUE_AGENT_MANUAL_NO');
        $logger->addInfoMessage(LangMsg::get('QUEUE_AGENT_RUN_STARTED', [
            '#MANUAL#' => $manualLabel,
            '#TS#' => (new \DateTime())->format('Y-m-d H:i:s'),
        ]));

        $result = new Result();

        try {
            if ($profileId <= 0) {
                $message = LangMsg::get('QUEUE_AGENT_INVALID_PROFILE', [
                    '#PROFILE_ID#' => $profileId,
                ]);
                $logger->addErrorMessage($message);
                $result->addError(new Error($message));
                $result->setData([
                    'skipped' => true,
                    'reason' => self::SKIP_REASON_INVALID_PROFILE,
                ]);
                return $result;
            }

            if (!ProfileManager::getInstance()->isProfileActive($profileId)) {
                $logger->addWarningMessage(LangMsg::get('QUEUE_AGENT_PROFILE_INACTIVE', [
                    '#PROFILE_ID#' => $profileId,
                ]));
                $result->setData([
                    'skipped' => true,
                    'reason' => self::SKIP_REASON_PROFILE_INACTIVE,
                ]);
                return $result;
            }

            $logger->addInfoMessage(LangMsg::get('QUEUE_AGENT_GATE_PASSED'));

            $worker = new GenerationWorker($profileId);
            $worker->setLogger($logger);

            $logger->addInfoMessage(LangMsg::get('QUEUE_AGENT_WORKER_CONSTRUCTED'));
            $workerResult = $worker->execute();

            if (!$workerResult->isSuccess()) {
                foreach ($workerResult->getErrorMessages() as $err) {
                    $logger->addErrorMessage(LangMsg::get('QUEUE_AGENT_WORKER_ERROR', [
                        '#ERROR#' => $err,
                    ]));
                }
            } elseif (self::isLineBusy($workerResult->getData())) {
                
                
                $logger->addInfoMessage(LangMsg::get('QUEUE_AGENT_LINE_BUSY'));
            } else {
                $logger->addInfoMessage(LangMsg::get('QUEUE_AGENT_BATCH_FINISHED', [
                    '#DATA#' => GenerationWorker::stringifyData($workerResult->getData()),
                ]));
            }

            if (!self::isLineBusy($workerResult->getData())) {
                self::sweepModuleFiles($profileId, $logger);
            }

            return $workerResult;

        } catch (\Throwable $e) {
            $logger->addErrorMessage(LangMsg::get('QUEUE_AGENT_EXCEPTION', [
                '#MESSAGE#' => $e->getMessage(),
                '#FILE#' => $e->getFile(),
                '#LINE#' => $e->getLine(),
            ]));
            $logger->addErrorMessage(LangMsg::get('QUEUE_AGENT_TRACE', [
                '#TRACE#' => $e->getTraceAsString(),
            ]));

            $result->addError(new Error(LangMsg::get('QUEUE_AGENT_EXCEPTION_RESULT_ERROR', [
                '#MESSAGE#' => $e->getMessage(),
            ])));
            $result->setData([
                'skipped' => false,
                'reason' => self::FAIL_REASON_EXCEPTION,
            ]);
            return $result;

        } finally {
            $logger->addFinishMessage(LangMsg::get('QUEUE_AGENT_RUN_FINISHED', [
                '#TIME#' => number_format($logger->getLogTime(), 4, '.', ''),
            ]));
            $logger->exportLog($logHead);
        }
    }

    










    public static function sweepModuleFiles(int $profileId, Loger $logger, ?ModuleFileStore $store = null): int
    {
        $deleted = 0;
        try {
            $deleted = ($store ?? new ModuleFileStore())->sweepProfile($profileId, self::SWEEP_LIMIT);
            if ($deleted > 0) {
                $logger->addInfoMessage(LangMsg::get('QUEUE_AGENT_SWEEP_DONE', [
                    '#COUNT#' => $deleted,
                ]));
            }
        } catch (\Throwable $e) {
            $logger->addErrorMessage(LangMsg::get('QUEUE_AGENT_SWEEP_FAILED', [
                '#MESSAGE#' => $e->getMessage(),
            ]));
        }

        try {
            FileCleanupAgent::ensure();
        } catch (\Throwable $e) {
            $logger->addErrorMessage(LangMsg::get('QUEUE_AGENT_FILE_CLEANUP_ENSURE_FAILED', [
                '#MESSAGE#' => $e->getMessage(),
            ]));
        }

        return $deleted;
    }

    



    private static function purgeDeletedProfile(int $profileId): void
    {
        $logger = new Loger();
        try {
            $deleted = QueueAgentManager::purgeLineTasks($profileId);
            $logger->addWarningMessage(LangMsg::get('QUEUE_AGENT_PROFILE_DELETED_PURGED', [
                '#PROFILE_ID#' => $profileId,
                '#COUNT#' => $deleted,
            ]));
        } catch (\Throwable $e) {
            $logger->addErrorMessage(LangMsg::get('QUEUE_AGENT_PROFILE_DELETED_PURGE_FAILED', [
                '#PROFILE_ID#' => $profileId,
                '#MESSAGE#' => $e->getMessage(),
            ]));
        }

        try {
            $logger->exportLog(LangMsg::get('QUEUE_AGENT_LOG_HEAD', [
                '#PROFILE_ID#' => $profileId,
                '#MANUAL#' => '',
            ]));
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    



    private static function profileExists(int $profileId): bool
    {
        if ($profileId <= 0) {
            return false;
        }

        try {
            return ProfileTable::getRow([
                'select' => ['ID'],
                'filter' => ['=ID' => $profileId],
            ]) !== null;
        } catch (\Throwable $e) {
            unset($e);
            return true;
        }
    }

    




    private static function isLineBusy(array $data): bool
    {
        return ($data[GenerationWorker::RESULT_KEY_SKIPPED] ?? false) === true
            && ($data[GenerationWorker::RESULT_KEY_REASON] ?? '') === GenerationWorker::REASON_LINE_BUSY;
    }
}
