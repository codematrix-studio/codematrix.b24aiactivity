<?php


namespace Despi\Aiconnector\Core\Tasker\Support;





final class AttemptsLog
{
    
    public const MAX_ENTRIES = 10;

    
    public const ERROR_MAX_LENGTH = 160;

    







    public static function decode(mixed $raw): array
    {
        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $entries = [];
        foreach ($decoded as $entry) {
            if (is_array($entry)) {
                
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    










    public static function append(array $log, string $event, int $attempt, ?int $ms, ?string $error): array
    {
        $log[] = [
            'e' => $event,
            'a' => $attempt,
            'at' => time(),
            'ms' => $ms,
            'err' => $error !== null
                ? mb_substr($error, 0, self::ERROR_MAX_LENGTH)
                : null,
        ];

        if (count($log) > self::MAX_ENTRIES) {
            $log = array_slice($log, -self::MAX_ENTRIES);
        }

        return $log;
    }

    






    public static function encode(array $log): string
    {
        $json = json_encode($log);

        return $json !== false ? $json : '[]';
    }
}
