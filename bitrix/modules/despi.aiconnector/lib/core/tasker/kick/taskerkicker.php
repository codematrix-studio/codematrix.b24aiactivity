<?php


namespace Despi\Aiconnector\Core\Tasker\Kick;

use Bitrix\Main\Application;
use Despi\Aiconnector\Core\Debug\Loger;











final class TaskerKicker
{
    
    private const CACHE_KEY_PREFIX = 'despi_tasker_kick_';

    





    private static array $kicked = [];

    private function __construct() {}

    









    public static function kickOnce(string $kickKey, \Closure $runner, int $throttleSeconds = 0): TaskerKickResult
    {
        
        if (isset(self::$kicked[$kickKey])) {
            return TaskerKickResult::Deduped;
        }

        
        if ($throttleSeconds > 0 && self::isThrottled($kickKey, $throttleSeconds)) {
            return TaskerKickResult::Throttled;
        }

        
        
        
        if ($throttleSeconds > 0) {
            self::markThrottle($kickKey, $throttleSeconds);
        }

        self::$kicked[$kickKey] = true;

        Application::getInstance()->addBackgroundJob(
            static function () use ($runner, $kickKey): void {
                self::runSafely($runner, $kickKey);
            }
        );

        return TaskerKickResult::Registered;
    }

    






    public static function runSafely(\Closure $runner, string $kickKey): void
    {
        try {
            $runner();
        } catch (\Throwable $e) {
            $logger = new Loger();
            $logger->addErrorMessage('Background tasker kick failed for key "' . $kickKey . '": ' . $e->getMessage());
            $logger->exportLog('Tasker kick');
        }
    }

    
    private static function isThrottled(string $kickKey, int $throttleSeconds): bool
    {
        $cache = Application::getInstance()->getManagedCache();
        $cacheKey = self::CACHE_KEY_PREFIX . $kickKey;

        if (!$cache->read($throttleSeconds, $cacheKey)) {
            return false;
        }

        $expiresAt = $cache->get($cacheKey);

        return is_numeric($expiresAt) && (int)$expiresAt >= time();
    }

    
    private static function markThrottle(string $kickKey, int $throttleSeconds): void
    {
        $cache = Application::getInstance()->getManagedCache();
        $cacheKey = self::CACHE_KEY_PREFIX . $kickKey;

        
        
        $cache->read($throttleSeconds, $cacheKey);
        $cache->setImmediate($cacheKey, time() + $throttleSeconds);
    }
}
