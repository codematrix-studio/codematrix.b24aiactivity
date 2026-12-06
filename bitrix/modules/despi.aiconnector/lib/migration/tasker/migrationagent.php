<?php



namespace Despi\Aiconnector\Migration\Tasker;

use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\DB\MysqlCommonConnection;
use Bitrix\Main\Type\DateTime;
use Despi\Aiconnector\Core\Debug\Loger;
use Despi\Aiconnector\Main\Services\Module\LangMsg;






final class MigrationAgent
{
    public const MODULE_ID = 'despi.aiconnector';
    public const OPTION_QUEUE_AGENTS = 'tasker_migration_queue_agents';
    public const OPTION_LAST_ERROR = 'tasker_migration_last_error';
    public const NOTIFY_TAG = 'despi_aiconnector_tasker_migration';

    public const LIFETIME_SECONDS = 3600;
    public const MAX_FAILURES = 5;
    public const BATCH_SIZE = 3000;

    
    private const RUN_BUDGET_SECONDS = 20;

    
    private const OBSOLETE_OPTIONS = ['tasker_schema_version', 'tasker_schema_attempt_at'];

    public static function getAgentName(int $deadline = 0, int $failures = 0): string
    {
        return '\\' . self::class . '::run(' . $deadline . ', ' . $failures . ');';
    }

    



    public static function run(int $deadline = 0, int $failures = 0): string
    {
        if ($deadline <= 0) {
            $deadline = time() + self::LIFETIME_SECONDS;
        }

        $logger = new Loger();
        $logger->addInfoMessage(LangMsg::get('MIGRATION_AGENT_LOG_RUN_STARTED', [
            '#LEFT#' => max(0, $deadline - time()),
            '#FAILURES#' => $failures,
            '#MAX#' => self::MAX_FAILURES,
        ]));

        try {
            try {
                if (self::migrateStep($logger)) {
                    self::finish($logger);
                    $logger->addSuccessMessage(LangMsg::get('MIGRATION_AGENT_LOG_FINISHED'));
                    return '';
                }
            } catch (\Throwable $e) {
                $failures++;
                Option::set(self::MODULE_ID, self::OPTION_LAST_ERROR, $e->getMessage());
                $logger->addErrorMessage(LangMsg::get('MIGRATION_AGENT_LOG_ERROR', [
                    '#FAILURES#' => $failures,
                    '#MAX#' => self::MAX_FAILURES,
                    '#MESSAGE#' => $e->getMessage(),
                    '#FILE#' => $e->getFile(),
                    '#LINE#' => $e->getLine(),
                ]));
            }

            if ($failures >= self::MAX_FAILURES || time() >= $deadline) {
                self::giveUp();
                $logger->addErrorMessage(LangMsg::get('MIGRATION_AGENT_LOG_GAVE_UP', [
                    '#REASON#' => $failures >= self::MAX_FAILURES
                        ? LangMsg::get('MIGRATION_AGENT_LOG_REASON_FAILURES')
                        : LangMsg::get('MIGRATION_AGENT_TIMEOUT'),
                ]));
                return '';
            }

            $logger->addInfoMessage(LangMsg::get('MIGRATION_AGENT_LOG_NEXT_RUN'));
            return self::getAgentName($deadline, $failures);
        } finally {
            $logger->addFinishMessage(LangMsg::get('MIGRATION_AGENT_LOG_RUN_FINISHED', [
                '#TIME#' => number_format($logger->getLogTime(), 2, '.', ''),
            ]));
            $logger->exportLog(LangMsg::get('MIGRATION_AGENT_LOG_HEAD'));
        }
    }

    




    private static function migrateStep(Loger $logger): bool
    {
        $connection = Application::getConnection();
        if (!$connection instanceof MysqlCommonConnection) {
            throw new \RuntimeException(LangMsg::get('MIGRATION_AGENT_UNSUPPORTED_DB'));
        }

        $migration = new SchemaMigration($connection);
        if (!$migration->isTableExists()) {
            $logger->addInfoMessage(LangMsg::get('MIGRATION_AGENT_LOG_NO_TABLE'));
            return true;
        }
        if ($migration->isMigrated()) {
            $logger->addInfoMessage(LangMsg::get('MIGRATION_AGENT_LOG_ALREADY_MIGRATED'));
            return true;
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $migration->prepareSchema();
        $logger->addInfoMessage(LangMsg::get('MIGRATION_AGENT_LOG_SCHEMA_PREPARED', [
            '#PENDING#' => $migration->countPending(),
        ]));

        $startedAt = time();
        $processed = 0;
        do {
            $count = $migration->migrateBatch(self::BATCH_SIZE);
            $processed += $count;
        } while ($count === self::BATCH_SIZE && time() - $startedAt < self::RUN_BUDGET_SECONDS);

        $logger->addInfoMessage(LangMsg::get('MIGRATION_AGENT_LOG_BATCHES', [
            '#ROWS#' => $processed,
            '#PENDING#' => $migration->countPending(),
        ]));

        if ($count === self::BATCH_SIZE) {
            return false;
        }

        $migration->finalize();
        $migrated = $migration->isMigrated();
        $logger->addInfoMessage(LangMsg::get($migrated
            ? 'MIGRATION_AGENT_LOG_FINALIZED'
            : 'MIGRATION_AGENT_LOG_NOT_FINALIZED'));

        return $migrated;
    }

    
    private static function finish(Loger $logger): void
    {
        foreach (self::readQueueAgents() as $agent) {
            $exists = \CAgent::GetList([], ['=NAME' => $agent['NAME'], 'MODULE_ID' => self::MODULE_ID])->Fetch();
            if (is_array($exists)) {
                $logger->addInfoMessage(LangMsg::get('MIGRATION_AGENT_LOG_QUEUE_EXISTS', ['#NAME#' => $agent['NAME']]));
                continue;
            }
            $added = \CAgent::AddAgent(
                $agent['NAME'],
                self::MODULE_ID,
                $agent['IS_PERIOD'],
                $agent['AGENT_INTERVAL'],
                '',
                $agent['ACTIVE'],
                (new DateTime())->toString(),
                $agent['SORT'],
            );
            if (is_numeric($added) && (int)$added > 0) {
                $logger->addInfoMessage(LangMsg::get('MIGRATION_AGENT_LOG_QUEUE_RESTORED', [
                    '#NAME#' => $agent['NAME'],
                    '#ACTIVE#' => $agent['ACTIVE'],
                    '#INTERVAL#' => $agent['AGENT_INTERVAL'],
                ]));
            } else {
                $logger->addErrorMessage(LangMsg::get('MIGRATION_AGENT_LOG_QUEUE_RESTORE_FAILED', ['#NAME#' => $agent['NAME']]));
            }
        }

        foreach ([self::OPTION_QUEUE_AGENTS, self::OPTION_LAST_ERROR, ...self::OBSOLETE_OPTIONS] as $name) {
            Option::delete(self::MODULE_ID, ['name' => $name]);
        }
        \CAdminNotify::DeleteByTag(self::NOTIFY_TAG);
    }

    
    private static function giveUp(): void
    {
        $error = Option::get(self::MODULE_ID, self::OPTION_LAST_ERROR, '');

        \CAdminNotify::Add([
            'MESSAGE' => LangMsg::get('MIGRATION_AGENT_FAILED_NOTIFY', [
                '#ERROR#' => $error !== '' ? $error : LangMsg::get('MIGRATION_AGENT_TIMEOUT'),
            ]),
            'TAG' => self::NOTIFY_TAG,
            'MODULE_ID' => self::MODULE_ID,
            'ENABLE_CLOSE' => 'Y',
            'NOTIFY_TYPE' => \CAdminNotify::TYPE_ERROR,
        ]);
    }

    


    private static function readQueueAgents(): array
    {
        $raw = json_decode(Option::get(self::MODULE_ID, self::OPTION_QUEUE_AGENTS, ''), true);
        if (!is_array($raw)) {
            return [];
        }

        $agents = [];
        foreach ($raw as $row) {
            if (!is_array($row) || !is_string($row['NAME'] ?? null) || $row['NAME'] === '') {
                continue;
            }
            $agents[] = [
                'NAME' => $row['NAME'],
                'AGENT_INTERVAL' => is_numeric($row['AGENT_INTERVAL'] ?? null) ? (int)$row['AGENT_INTERVAL'] : 60,
                'ACTIVE' => ($row['ACTIVE'] ?? 'Y') === 'N' ? 'N' : 'Y',
                'SORT' => is_numeric($row['SORT'] ?? null) ? (int)$row['SORT'] : 100,
                'IS_PERIOD' => ($row['IS_PERIOD'] ?? 'N') === 'Y' ? 'Y' : 'N',
            ];
        }

        return $agents;
    }
}
