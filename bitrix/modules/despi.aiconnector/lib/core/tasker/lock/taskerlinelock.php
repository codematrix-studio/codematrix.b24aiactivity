<?php


namespace Despi\Aiconnector\Core\Tasker\Lock;

use Bitrix\Main\Application;
use Bitrix\Main\DB\Connection as DbConnection;
use Bitrix\Main\InvalidOperationException;
use Bitrix\Main\NotSupportedException;










final class TaskerLineLock
{
    
    private const LOCK_NAME_PREFIX = 'despi_tasker_';

    





    private static array $heldLines = [];

    private function __construct() {}

    




    public static function tryAcquire(string $lineId): ?TaskerLineLease
    {
        if (isset(self::$heldLines[$lineId])) {
            throw new InvalidOperationException(
                "Tasker line '{$lineId}' is already leased in this process; nested lease is forbidden"
            );
        }

        if (!self::connection()->lock(self::LOCK_NAME_PREFIX . $lineId, 0)) {
            return null;
        }

        self::$heldLines[$lineId] = true;

        return new TaskerLineLease($lineId);
    }

    




    public static function releaseLine(string $lineId): void
    {
        unset(self::$heldLines[$lineId]);

        self::connection()->unlock(self::LOCK_NAME_PREFIX . $lineId);
    }

    
    private static function connection(): DbConnection
    {
        $connection = Application::getConnection();
        if (!$connection instanceof DbConnection) {
            throw new NotSupportedException('Application::getConnection() did not return Bitrix\\Main\\DB\\Connection');
        }

        return $connection;
    }
}
