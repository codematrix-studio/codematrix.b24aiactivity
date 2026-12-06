<?php



namespace Despi\Aiconnector\AdminApp\System;

use Despi\Aiconnector\Events\EventRegister;

class EventActions
{
    public const ACTION_MAP = [
        'getEventsList' => [
            'params' => []
        ],
        'toggleEvent' => [
            'params' => [
                'moduleId' => 'string',
                'eventName' => 'string',
                'active' => 'boolean',
            ]
        ],
        'registerEvents' => [
            'params' => []
        ],
        'unregisterEvents' => [
            'params' => []
        ],
    ];

    




    public function getEventsList(): array
    {
        return [
            'events' => EventRegister::getEventsWithStatus(),
        ];
    }

    




    public function toggleEvent(string $moduleId, string $eventName, bool $active): array
    {
        if ($active) {
            $result = EventRegister::registerEvent($moduleId, $eventName);
        } else {
            $result = EventRegister::unregisterEvent($moduleId, $eventName);
        }

        return ['success' => $result];
    }

    




    public function registerEvents(): array
    {
        EventRegister::set();

        return ['success' => true];
    }

    




    public function unregisterEvents(): array
    {
        EventRegister::unSet();

        return ['success' => true];
    }
}
