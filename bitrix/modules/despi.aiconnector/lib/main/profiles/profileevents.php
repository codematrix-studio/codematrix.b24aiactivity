<?php



namespace Despi\Aiconnector\Main\Profiles;

use Despi\Aiconnector\Core\Debug\Loger;
use Despi\Aiconnector\Core\Profiles\ProfileLifecycleHandler;
use Despi\Aiconnector\Main\Queue\QueueAgentManager;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class ProfileEvents implements ProfileLifecycleHandler
{
    


    public function beforeDelete(int $profileId): void
    {
        QueueAgentManager::purgeLineTasks($profileId);
    }

    public function afterActivate(int $profileId): void
    {
        try {
            $ensureResult = QueueAgentManager::ensure($profileId);
            if ($ensureResult->isSuccess()) {
                QueueAgentManager::journalEnsured($profileId, $ensureResult);
                return;
            }
            $message = implode('; ', $ensureResult->getErrorMessages());
        } catch (\Throwable $e) {
            $message = $e->getMessage();
        }

        self::logFailure($profileId, $message);
    }

    private static function logFailure(int $profileId, string $message): void
    {
        try {
            $logger = new Loger();
            $logger->addErrorMessage(LangMsg::get('PROFILE_EVENTS_AGENT_ENSURE_FAILED', [
                '#PROFILE_ID#' => $profileId,
                '#MESSAGE#' => $message,
            ]));
            $logger->exportLog(LangMsg::get('PROFILE_EVENTS_LOG_HEAD', [
                '#PROFILE_ID#' => $profileId,
            ]));
        } catch (\Throwable $e) {
            
            unset($e);
        }
    }
}
