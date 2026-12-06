<?php


namespace Despi\Aiconnector\Main\Queue\Deferred;

use Bitrix\Main\Application;
use Bitrix\Main\DB\Connection;

class DeferredCollectLock
{
    private const NAME_PREFIX = 'despi_aiconnector_deferred_collect_';

    
    public function acquire(int $profileId): bool
    {
        try {
            $connection = Application::getConnection();

            return $connection instanceof Connection && $connection->lock(self::name($profileId), 0);
        } catch (\Throwable $e) {
            unset($e);

            return false;
        }
    }

    
    public function release(int $profileId): void
    {
        try {
            $connection = Application::getConnection();
            if ($connection instanceof Connection) {
                $connection->unlock(self::name($profileId));
            }
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    public static function name(int $profileId): string
    {
        return self::NAME_PREFIX . $profileId;
    }
}
