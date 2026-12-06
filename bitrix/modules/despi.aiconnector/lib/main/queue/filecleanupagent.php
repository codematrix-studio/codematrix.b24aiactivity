<?php


namespace Despi\Aiconnector\Main\Queue;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Type\DateTime as BxDateTime;
use Despi\Aiconnector\Core\Debug\Loger;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Storage\Orm\ModuleFileTable;

final class FileCleanupAgent
{
    public const MODULE_ID = 'despi.aiconnector';

    
    public const INTERVAL_SECONDS = 10800;

    
    public const SWEEP_LIMIT = 500;

    
    public const FIRST_RUN_DELAY_SECONDS = 600;

    
    public const ENSURE_CHECK_SECONDS = 3600;

    
    public const OPTION_CHECKED_AT = 'file_cleanup_agent_checked_at';

    private const AGENT_SORT = 40;

    
    public static function getAgentName(): string
    {
        return '\\' . self::class . '::run();';
    }

    



    public static function run(): string
    {
        return self::execute(new ModuleFileStore());
    }

    




    public static function execute(ModuleFileStore $store): string
    {
        try {
            if (!self::accountTableExists()) {
                return self::getAgentName();
            }

            $deleted = $store->sweepGlobal(self::SWEEP_LIMIT);
            if ($deleted > 0) {
                self::log(LangMsg::get('FILE_CLEANUP_AGENT_DONE', ['#COUNT#' => $deleted]), false);
            }
        } catch (\Throwable $e) {
            self::log(LangMsg::get('FILE_CLEANUP_AGENT_FAILED', ['#MESSAGE#' => $e->getMessage()]), true);
        }

        return self::getAgentName();
    }

    





    public static function install(): bool
    {
        if (self::findAgentId() > 0) {
            return true;
        }

        $nextExec = BxDateTime::createFromTimestamp(time() + self::FIRST_RUN_DELAY_SECONDS)->toString();
        $added = \CAgent::AddAgent(
            self::getAgentName(),
            self::MODULE_ID,
            'N',
            self::INTERVAL_SECONDS,
            '',
            'Y',
            $nextExec,
            self::AGENT_SORT,
        );

        return is_numeric($added) && (int)$added > 0;
    }

    
    public static function uninstall(): void
    {
        \CAgent::RemoveAgent(self::getAgentName(), self::MODULE_ID);
        Option::delete(self::MODULE_ID, ['name' => self::OPTION_CHECKED_AT]);
    }

    






    public static function ensure(bool $force = false): bool
    {
        $checkedAt = (int)Option::get(self::MODULE_ID, self::OPTION_CHECKED_AT, '0');
        if (!$force && $checkedAt > 0 && time() - $checkedAt < self::ENSURE_CHECK_SECONDS) {
            return false;
        }

        Option::set(self::MODULE_ID, self::OPTION_CHECKED_AT, (string)time());
        self::install();

        return true;
    }

    
    public static function isInstalled(): bool
    {
        return self::findAgentId() > 0;
    }

    private static function findAgentId(): int
    {
        $row = \CAgent::GetList(['ID' => 'DESC'], ['NAME' => self::getAgentName()])->Fetch();
        if (!is_array($row) || !isset($row['ID']) || !is_numeric($row['ID'])) {
            return 0;
        }

        return (int)$row['ID'];
    }

    private static function accountTableExists(): bool
    {
        return ModuleFileTable::getEntity()->getConnection()->isTableExists(ModuleFileTable::getTableName());
    }

    private static function log(string $message, bool $isError): void
    {
        try {
            $logger = new Loger();
            if ($isError) {
                $logger->addErrorMessage($message);
            } else {
                $logger->addInfoMessage($message);
            }
            $logger->exportLog(LangMsg::get('FILE_CLEANUP_AGENT_LOG_HEAD'));
        } catch (\Throwable $e) {
            unset($e);
        }
    }
}
