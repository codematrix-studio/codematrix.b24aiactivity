<?php



namespace Despi\Aiconnector\Main\Queue;

use Despi\Aiconnector\Core\Tasker\Entity\TaskerItem;
use Despi\Aiconnector\Main\Settings\Map\GeneralSettings;

class QueueConfig
{
    public const STRATEGY_EXPONENTIAL = 'exponential';
    public const STRATEGY_LINEAR = 'linear';

    private const DEFAULT_AGENT_INTERVAL = 60;
    
    public const BATCH_FETCH_MAX = 50;
    
    private const BATCH_FETCH_PER_BUDGET = 2;
    



    public const TICK_TIME_BUDGET_SECONDS = 50;
    
    private const DEFAULT_TASK_MAX_ATTEMPTS = 3;
    private const DEFAULT_MAX_ATTEMPTS_TOTAL = 10;
    private const DEFAULT_RETRY_STRATEGY = self::STRATEGY_EXPONENTIAL;
    private const DEFAULT_BASE_DELAY_SECONDS = 5;
    private const DEFAULT_ERROR_THRESHOLD = 20;
    private const DEFAULT_ERROR_THRESHOLD_WINDOW_SECONDS = 3600;
    
    public const DEFAULT_FINALIZED_RETENTION_SECONDS = 259200;

    
    public const DEFAULT_TICK_BUDGET = 15;
    public const TICK_BUDGET_MIN = 1;
    public const TICK_BUDGET_MAX = 100;

    
    public const DEFAULT_DEFERRED_MAX_WAIT_HOURS = 24;
    public const DEFERRED_MAX_WAIT_HOURS_MIN = 1;
    public const DEFERRED_MAX_WAIT_HOURS_MAX = 168;

    private const SECONDS_PER_HOUR = 3600;

    public static function getAgentInterval(): int
    {
        return self::DEFAULT_AGENT_INTERVAL;
    }

    






    public static function getBatchLimit(): int
    {
        return min(self::BATCH_FETCH_PER_BUDGET * self::getTickBudget(), self::BATCH_FETCH_MAX);
    }

    



    public static function getTickTimeBudgetSeconds(): int
    {
        return self::TICK_TIME_BUDGET_SECONDS;
    }

    








    public static function getTickBudget(): int
    {
        return self::clamp(GeneralSettings::getTickBudget(), self::TICK_BUDGET_MIN, self::TICK_BUDGET_MAX);
    }

    








    public static function getDeferredMaxWaitSeconds(): int
    {
        $hours = self::clamp(
            GeneralSettings::getDeferredMaxWaitHours(),
            self::DEFERRED_MAX_WAIT_HOURS_MIN,
            self::DEFERRED_MAX_WAIT_HOURS_MAX,
        );

        return $hours * self::SECONDS_PER_HOUR;
    }

    




    public static function getTaskMaxAttempts(): int
    {
        return self::DEFAULT_TASK_MAX_ATTEMPTS;
    }

    public static function getMaxAttemptsTotal(): int
    {
        return self::DEFAULT_MAX_ATTEMPTS_TOTAL;
    }

    public static function getRetryStrategy(): string
    {
        return self::DEFAULT_RETRY_STRATEGY;
    }

    public static function getBaseDelaySeconds(): int
    {
        return self::DEFAULT_BASE_DELAY_SECONDS;
    }

    





    public static function getErrorThreshold(): int
    {
        return self::DEFAULT_ERROR_THRESHOLD;
    }

    





    public static function getErrorThresholdWindowSeconds(): int
    {
        return self::DEFAULT_ERROR_THRESHOLD_WINDOW_SECONDS;
    }

    







    public static function getFinalizedRetentionByStatus(): array
    {
        $retention = self::DEFAULT_FINALIZED_RETENTION_SECONDS;

        return [
            TaskerItem::STATUS_COMPLETED => $retention,
            TaskerItem::STATUS_FAILED => max($retention, self::getErrorThresholdWindowSeconds()),
            TaskerItem::STATUS_CANCELLED => $retention,
        ];
    }

    





    public static function getRetryConfig(): array
    {
        return [
            'max_attempts_total' => self::getMaxAttemptsTotal(),
            'strategy' => self::getRetryStrategy(),
            'base_delay_seconds' => self::getBaseDelaySeconds(),
        ];
    }

    private static function clamp(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }
}
