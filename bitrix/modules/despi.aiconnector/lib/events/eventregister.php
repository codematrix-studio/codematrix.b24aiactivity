<?php


namespace Despi\Aiconnector\Events;

use Bitrix\Main\EventManager;

class EventRegister
{
    private const MODULE_ID = 'despi.aiconnector';

    
    private static array $events = [
        'iblock' => [
            'OnAfterIBlockElementAdd' => [EventHandler::class, 'onAfterIBlockElementAdd', 1],
            'OnAfterIBlockElementUpdate' => [EventHandler::class, 'onAfterIBlockElementUpdate', 1],
            'OnAfterIBlockSectionAdd' => [EventHandler::class, 'onAfterIBlockSectionAdd', 1],
            'OnAfterIBlockSectionUpdate' => [EventHandler::class, 'onAfterIBlockSectionUpdate', 1],
            'OnAfterIBlockElementDelete' => [EventHandler::class, 'onAfterIBlockElementDelete', 1],
            'OnAfterIBlockSectionDelete' => [EventHandler::class, 'onAfterIBlockSectionDelete', 1],
        ],
    ];

    


    public static function set(): void
    {
        foreach (self::$events as $moduleId => $handlers) {
            foreach ($handlers as $eventName => [$class, $method, $version]) {
                self::register($moduleId, $eventName, $class, $method, $version);
            }
        }
    }

    







    private static function register(
        string $fromModuleId,
        string $eventName,
        string $class,
        string $method,
        int $version
    ): void {
        $eventManager = EventManager::getInstance();
        $eventManager->unRegisterEventHandler($fromModuleId, $eventName, self::MODULE_ID, $class, $method);

        if ($version === 2) {
            $eventManager->registerEventHandler(
                $fromModuleId,
                $eventName,
                self::MODULE_ID,
                $class,
                $method
            );

            return;
        }

        $eventManager->registerEventHandlerCompatible(
            $fromModuleId,
            $eventName,
            self::MODULE_ID,
            $class,
            $method
        );
    }

    


    public static function unSet(): void
    {
        $eventManager = EventManager::getInstance();

        foreach (self::$events as $moduleId => $handlers) {
            foreach ($handlers as $eventName => [$class, $method]) {
                $eventManager->unRegisterEventHandler(
                    $moduleId,
                    $eventName,
                    self::MODULE_ID,
                    $class,
                    $method
                );
            }
        }
    }

    
    public static function getEventsList(): array
    {
        return self::$events;
    }

    





    public static function isEventRegistered(string $fromModuleId, string $eventName): bool
    {
        if (!isset(self::$events[$fromModuleId][$eventName])) {
            return false;
        }

        $eventManager = EventManager::getInstance();
        $handlers = $eventManager->findEventHandlers($fromModuleId, $eventName);

        [$class, $method, $version] = self::$events[$fromModuleId][$eventName];

        foreach ($handlers as $handler) {
            if (
                isset($handler['TO_MODULE_ID'], $handler['TO_CLASS'], $handler['TO_METHOD'])
                && $handler['TO_MODULE_ID'] === self::MODULE_ID
                && ltrim((string)$handler['TO_CLASS'], '\\') === ltrim($class, '\\')
                && strcasecmp((string)$handler['TO_METHOD'], $method) === 0
                && (int)($handler['VERSION'] ?? 1) === $version
            ) {
                return true;
            }
        }

        return false;
    }

    




    public static function getEventsWithStatus(): array
    {
        $result = [];

        foreach (self::$events as $moduleId => $handlers) {
            foreach ($handlers as $eventName => [$class, $method]) {
                $result[] = [
                    'moduleId' => $moduleId,
                    'eventName' => $eventName,
                    'handlerClass' => $class,
                    'handlerMethod' => $method,
                    'active' => self::isEventRegistered($moduleId, $eventName),
                ];
            }
        }

        return $result;
    }

    


    public static function registerEvent(string $fromModuleId, string $eventName): bool
    {
        if (!isset(self::$events[$fromModuleId][$eventName])) {
            return false;
        }

        if (self::isEventRegistered($fromModuleId, $eventName)) {
            return true;
        }

        [$class, $method, $version] = self::$events[$fromModuleId][$eventName];
        self::register($fromModuleId, $eventName, $class, $method, $version);

        return true;
    }

    


    public static function unregisterEvent(string $fromModuleId, string $eventName): bool
    {
        if (!isset(self::$events[$fromModuleId][$eventName])) {
            return false;
        }

        $eventManager = EventManager::getInstance();
        [$class, $method] = self::$events[$fromModuleId][$eventName];

        $eventManager->unRegisterEventHandler(
            $fromModuleId,
            $eventName,
            self::MODULE_ID,
            $class,
            $method
        );

        return true;
    }
}
