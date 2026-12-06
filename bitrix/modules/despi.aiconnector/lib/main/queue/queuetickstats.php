<?php



namespace Despi\Aiconnector\Main\Queue;

use Bitrix\Main\Config\Option;













final class QueueTickStats
{
    private const MODULE_ID = 'despi.aiconnector';
    private const OPTION_PREFIX = 'queue_tick_stats_';

    
    private const COUNTERS = ['budget', 'spent', 'deferredWaiting', 'deferredBudget', 'finished'];

    
    private const COLLECTED = ['polled', 'ready', 'failed', 'expired', 'cancelled'];

    






    public static function save(int $profileId, array $stats): void
    {
        if ($profileId <= 0) {
            return;
        }

        try {
            $json = json_encode(self::normalize($stats), JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            unset($e);
            return;
        }

        Option::set(self::MODULE_ID, self::optionName($profileId), $json);
    }

    




    public static function load(int $profileId): ?array
    {
        if ($profileId <= 0) {
            return null;
        }

        $raw = Option::get(self::MODULE_ID, self::optionName($profileId), '');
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

        
        return self::normalize($data);
    }

    
    public static function clear(int $profileId): void
    {
        if ($profileId <= 0) {
            return;
        }

        Option::delete(self::MODULE_ID, ['name' => self::optionName($profileId)]);
    }

    



    public static function normalize(array $stats): array
    {
        $at = self::toCount($stats['at'] ?? null);

        $collectedRaw = is_array($stats['collected'] ?? null) ? $stats['collected'] : [];
        $collected = [];
        foreach (self::COLLECTED as $key) {
            $collected[$key] = self::toCount($collectedRaw[$key] ?? null);
        }

        $counters = [];
        foreach (self::COUNTERS as $key) {
            $counters[$key] = self::toCount($stats[$key] ?? null);
        }

        return [
            'at' => $at > 0 ? $at : time(),
            'budget' => $counters['budget'],
            'spent' => $counters['spent'],
            'collected' => [
                'polled' => $collected['polled'],
                'ready' => $collected['ready'],
                'failed' => $collected['failed'],
                'expired' => $collected['expired'],
                'cancelled' => $collected['cancelled'],
            ],
            'deferredWaiting' => $counters['deferredWaiting'],
            'deferredBudget' => $counters['deferredBudget'],
            'finished' => $counters['finished'],
        ];
    }

    private static function optionName(int $profileId): string
    {
        return self::OPTION_PREFIX . $profileId;
    }

    private static function toCount(mixed $value): int
    {
        if (is_int($value)) {
            return max(0, $value);
        }
        if (is_numeric($value)) {
            return max(0, (int)$value);
        }

        return 0;
    }
}
