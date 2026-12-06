<?php



namespace Despi\Aiconnector\Main\Queue;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\Error;
use Bitrix\Main\Result;
use Bitrix\Main\Type\DateTime as BxDateTime;
use Despi\Aiconnector\Core\Journal\Core\JournalAction;
use Despi\Aiconnector\Core\Journal\JournalManager;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerAdminOps;
use Despi\Aiconnector\Core\Tasker\Storage\TaskerReader;
use Despi\Aiconnector\Main\Services\Module\LangMsg;

class QueueAgentManager
{
    private const MODULE_ID = 'despi.aiconnector';
    private const AGENT_CLASS = '\\Despi\\Aiconnector\\Main\\Queue\\Agent';
    private const AGENT_METHOD = 'executeTasks';
    private const AGENT_SORT = 30;
    private const INSTALLED_AT_OPTION_PREFIX = 'queue_agent_installed_at_';
    private const STOP_OPTION_PREFIX = 'queue_agent_stop_';
    private const STOP_MESSAGES_LIMIT = 3;
    private const STOP_MESSAGE_MAX_LENGTH = 500;
    
    public const STOP_REASON_ERROR_THRESHOLD = 'error_threshold';
    
    public const STOP_REASON_UNKNOWN = 'unknown';
    private const PURGE_CHUNK = 500;

    




    public static function getAgentName(int $profileId): string
    {
        return self::AGENT_CLASS . '::' . self::AGENT_METHOD . '(' . $profileId . ');';
    }

    







    public static function install(int $profileId, int $interval = 0, int $offsetTime = 0): Result
    {
        $result = new Result();

        if ($profileId <= 0) {
            $result->addError(new Error(LangMsg::get('QUEUE_AGENT_MANAGER_INVALID_PROFILE')));
            return $result;
        }

        $interval = $interval > 0 ? $interval : QueueConfig::getAgentInterval();
        $offsetTime = $offsetTime > 0 ? $offsetTime : $interval;

        $name = self::getAgentName($profileId);
        $nextExec = self::buildNextExecString($offsetTime);

        $existingId = self::findAgentId($name);

        if ($existingId > 0) {
            $updated = \CAgent::Update($existingId, [
                'NAME' => $name,
                'MODULE_ID' => self::MODULE_ID,
                'AGENT_INTERVAL' => $interval,
                'ACTIVE' => 'Y',
                'NEXT_EXEC' => $nextExec,
            ]);
            if ($updated === false) {
                $result->addError(new Error(LangMsg::get('QUEUE_AGENT_MANAGER_UPDATE_ERROR')));
                return $result;
            }
            self::markInstalled($profileId);
            self::clearStopped($profileId);
            $result->setData([
                'id' => $existingId,
                'updated' => true,
                'interval' => $interval,
            ]);
            return $result;
        }

        $addedId = \CAgent::AddAgent(
            $name,
            self::MODULE_ID,
            'N',
            $interval,
            $nextExec,
            'Y',
            $nextExec,
            self::AGENT_SORT,
        );

        if (!is_numeric($addedId) || (int)$addedId <= 0) {
            $result->addError(new Error(LangMsg::get('QUEUE_AGENT_MANAGER_ADD_ERROR')));
            return $result;
        }

        self::markInstalled($profileId);
        self::clearStopped($profileId);
        $result->setData([
            'id' => (int)$addedId,
            'updated' => false,
            'interval' => $interval,
        ]);
        return $result;
    }

    







    public static function ensure(int $profileId): Result
    {
        $result = new Result();

        if ($profileId <= 0) {
            $result->addError(new Error(LangMsg::get('QUEUE_AGENT_MANAGER_INVALID_PROFILE')));
            return $result;
        }

        $info = self::getInfo($profileId);
        if ($info['installed'] && $info['active']) {
            $result->setData([
                'changed' => false,
                'agent' => $info,
            ]);
            return $result;
        }

        $installResult = self::install($profileId);
        if (!$installResult->isSuccess()) {
            $result->addErrors($installResult->getErrors());
            return $result;
        }

        $data = $installResult->getData();
        $result->setData([
            'changed' => true,
            'updated' => (bool)($data['updated'] ?? false),
            'interval' => isset($data['interval']) && is_int($data['interval']) ? $data['interval'] : 0,
            'id' => isset($data['id']) && is_int($data['id']) ? $data['id'] : 0,
        ]);
        return $result;
    }

    






    public static function journalEnsured(int $profileId, Result $ensureResult): int
    {
        $data = $ensureResult->getData();
        if (!$ensureResult->isSuccess() || ($data['changed'] ?? false) !== true) {
            return 0;
        }

        $agentId = isset($data['id']) && is_int($data['id']) ? $data['id'] : 0;
        $interval = isset($data['interval']) && is_int($data['interval']) ? $data['interval'] : 0;
        $updated = ($data['updated'] ?? false) === true;

        JournalManager::getInstance()->log(
            profileId: $profileId,
            entityType: GenerationWorker::resolveEntityTypeLabel(),
            entityId: $agentId > 0 ? $agentId : null,
            action: $updated ? JournalAction::UPDATE : JournalAction::CREATE,
            payload: [
                'interval' => $interval,
            ],
        );

        return $agentId;
    }

    









    public static function deactivate(int $profileId): Result
    {
        $result = new Result();

        if ($profileId <= 0) {
            $result->addError(new Error(LangMsg::get('QUEUE_AGENT_MANAGER_INVALID_PROFILE')));
            return $result;
        }

        $name = self::getAgentName($profileId);
        $existingId = self::findAgentId($name);

        if ($existingId <= 0) {
            $result->setData([
                'id' => 0,
                'deactivated' => false,
            ]);
            return $result;
        }

        $updated = \CAgent::Update($existingId, [
            'ACTIVE' => 'N',
        ]);
        if ($updated === false) {
            $result->addError(new Error(LangMsg::get('QUEUE_AGENT_MANAGER_DEACTIVATE_ERROR')));
            return $result;
        }

        $result->setData([
            'id' => $existingId,
            'deactivated' => true,
        ]);
        return $result;
    }

    





    public static function remove(int $profileId): Result
    {
        $result = new Result();

        if ($profileId <= 0) {
            $result->addError(new Error(LangMsg::get('QUEUE_AGENT_MANAGER_INVALID_PROFILE')));
            return $result;
        }

        $name = self::getAgentName($profileId);
        $res = \CAgent::GetList(['ID' => 'DESC'], ['NAME' => $name]);

        $deleted = 0;
        while ($row = $res->Fetch()) {
            $id = isset($row['ID']) && is_numeric($row['ID']) ? (int)$row['ID'] : 0;
            if ($id <= 0) {
                continue;
            }
            if (\CAgent::Delete($id)) {
                $deleted++;
            }
        }

        Option::delete(self::MODULE_ID, ['name' => self::installedAtOptionName($profileId)]);
        self::clearStopped($profileId);

        $result->setData(['deleted' => $deleted]);
        return $result;
    }

    



    public static function getInstalledAt(int $profileId): ?int
    {
        if ($profileId <= 0) {
            return null;
        }

        $raw = Option::get(self::MODULE_ID, self::installedAtOptionName($profileId), '');
        if (!is_numeric($raw) || (int)$raw <= 0) {
            return null;
        }
        return (int)$raw;
    }

    










    public static function purgeLineTasks(int $profileId): int
    {
        if ($profileId <= 0) {
            return 0;
        }

        Option::delete(self::MODULE_ID, ['name' => self::installedAtOptionName($profileId)]);
        self::clearStopped($profileId);
        GenerationWorker::forgetEntityStateBackfill($profileId);
        QueueTickStats::clear($profileId);

        $lineId = GenerationTasker::getInstance($profileId)->getLineId();
        $reader = new TaskerReader($lineId);
        $ops = new TaskerAdminOps($lineId);

        $deletedTasks = 0;
        do {
            $ids = $reader->getIds(['IS_LOCKED' => false], self::PURGE_CHUNK);
            $deletedNow = $ids === [] ? 0 : $ops->deleteByIds($ids);
            $deletedTasks += $deletedNow;
        } while ($ids !== [] && $deletedNow > 0);

        return $deletedTasks;
    }

    









    public static function markStopped(
        int $profileId,
        string $reason,
        array $messages = [],
        int $errorCount = 0,
        int $threshold = 0,
    ): void {
        if ($profileId <= 0) {
            return;
        }

        $reason = trim($reason);
        if ($reason === '') {
            $reason = self::STOP_REASON_UNKNOWN;
        }

        $isThreshold = $reason === self::STOP_REASON_ERROR_THRESHOLD;

        $payload = [
            'reason' => $reason,
            'messages' => $isThreshold ? [] : self::normalizeStopMessages($messages),
            'errorCount' => $isThreshold ? max(0, $errorCount) : 0,
            'threshold' => $isThreshold ? max(0, $threshold) : 0,
            'at' => time(),
        ];

        try {
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            unset($e);
            return;
        }

        Option::set(self::MODULE_ID, self::stopOptionName($profileId), $json);
    }

    






    public static function getStopInfo(int $profileId): ?array
    {
        if ($profileId <= 0) {
            return null;
        }

        $raw = Option::get(self::MODULE_ID, self::stopOptionName($profileId), '');
        if ($raw === '') {
            return null;
        }

        try {
            $data = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            unset($e);
            return null;
        }
        if (!is_array($data)) {
            return null;
        }

        $reason = isset($data['reason']) && is_string($data['reason']) ? trim($data['reason']) : '';
        if ($reason === '') {
            return null;
        }

        $messages = is_array($data['messages'] ?? null) ? self::normalizeStopMessages($data['messages']) : [];
        $at = self::toInt($data['at'] ?? 0);

        return [
            'reason' => $reason,
            'messages' => $messages,
            'errorCount' => self::toInt($data['errorCount'] ?? 0),
            'threshold' => self::toInt($data['threshold'] ?? 0),
            'at' => $at > 0 ? self::formatTimestamp($at) : '',
        ];
    }

    
    public static function clearStopped(int $profileId): void
    {
        if ($profileId <= 0) {
            return;
        }
        Option::delete(self::MODULE_ID, ['name' => self::stopOptionName($profileId)]);
    }

    




















    public static function getInfo(int $profileId): array
    {
        $name = self::getAgentName($profileId);
        $row = self::fetchAgentRow($name);

        if ($row === null) {
            return [
                'installed' => false,
                'id' => 0,
                'active' => false,
                'interval' => 0,
                'lastExec' => '',
                'nextExec' => '',
                'dateCheck' => '',
                'lastError' => '',
                'retryCount' => 0,
                'isRunning' => false,
                'name' => $name,
                'stop' => null,
            ];
        }

        $active = ($row['ACTIVE'] ?? 'N') === 'Y';

        return [
            'installed' => true,
            'id' => self::toInt($row['ID'] ?? 0),
            'active' => $active,
            'interval' => self::toInt($row['AGENT_INTERVAL'] ?? 0),
            'lastExec' => self::toString($row['LAST_EXEC'] ?? ''),
            'nextExec' => self::toString($row['NEXT_EXEC'] ?? ''),
            'dateCheck' => self::toString($row['DATE_CHECK'] ?? ''),
            'lastError' => self::toString($row['LAST_ERROR'] ?? ''),
            'retryCount' => self::toInt($row['RETRY_COUNT'] ?? 0),
            'isRunning' => ($row['IS_RUNNING'] ?? 'N') === 'Y',
            'name' => $name,
            'stop' => $active ? null : self::getStopInfo($profileId),
        ];
    }

    public static function isInstalled(int $profileId): bool
    {
        $name = self::getAgentName($profileId);
        return self::findAgentId($name) > 0;
    }

    private static function markInstalled(int $profileId): void
    {
        Option::set(self::MODULE_ID, self::installedAtOptionName($profileId), (string)time());
    }

    private static function installedAtOptionName(int $profileId): string
    {
        return self::INSTALLED_AT_OPTION_PREFIX . $profileId;
    }

    private static function stopOptionName(int $profileId): string
    {
        return self::STOP_OPTION_PREFIX . $profileId;
    }

    



    private static function normalizeStopMessages(array $messages): array
    {
        $normalized = [];
        foreach ($messages as $message) {
            if (!is_string($message)) {
                continue;
            }
            $message = trim($message);
            if ($message === '') {
                continue;
            }
            $normalized[] = mb_substr($message, 0, self::STOP_MESSAGE_MAX_LENGTH);
            if (count($normalized) >= self::STOP_MESSAGES_LIMIT) {
                break;
            }
        }
        return $normalized;
    }

    private static function formatTimestamp(int $timestamp): string
    {
        $culture = Context::getCurrent()->getCulture();
        return BxDateTime::createFromTimestamp($timestamp)->toString($culture);
    }

    private static function findAgentId(string $name): int
    {
        $res = \CAgent::GetList(['ID' => 'DESC'], ['NAME' => $name]);
        $row = $res->Fetch();
        if (!is_array($row)) {
            return 0;
        }
        return self::toInt($row['ID'] ?? 0);
    }

    


    private static function fetchAgentRow(string $name): ?array
    {
        $res = \CAgent::GetList(['ID' => 'DESC'], ['NAME' => $name]);
        $row = $res->Fetch();
        if (!is_array($row)) {
            return null;
        }
        
        return $row;
    }

    private static function buildNextExecString(int $offsetSeconds): string
    {
        $culture = Context::getCurrent()->getCulture();
        $phpDateTime = new \DateTime();
        $phpDateTime->modify('+' . $offsetSeconds . ' second');
        $dateTime = BxDateTime::createFromPhp($phpDateTime);

        return $dateTime->toString($culture);
    }

    private static function toInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int)$value;
        }
        return 0;
    }

    private static function toString(mixed $value): string
    {
        if (is_scalar($value)) {
            return (string)$value;
        }
        return '';
    }
}
