<?php



namespace Despi\Aiconnector\Main\Settings\Map;

use Bitrix\Main\ArgumentOutOfRangeException;

class SettingsBounds
{
    
    public const BOUNDS = [
        'GENERAL_OPENAI_COMPATIBLE_TIMEOUT' => ['min' => 5, 'max' => 1800],
        'GENERAL_OPENAI_COMPATIBLE_MAX_INPUT_IMAGES' => ['min' => 0, 'max' => 100],
        'GENERAL_IMAGE_SNAPSHOT_LIMIT' => ['min' => 1, 'max' => 20],
        'GENERAL_TICK_BUDGET' => ['min' => 1, 'max' => 100],
        'GENERAL_DEFERRED_MAX_WAIT_HOURS' => ['min' => 1, 'max' => 168],
    ];

    




    public static function assertInRange(string $code, mixed $value): void
    {
        $bounds = self::bounds()[$code] ?? null;
        if ($bounds === null || !is_numeric($value)) {
            return;
        }
        $number = (float) $value;
        $min = $bounds['min'] ?? null;
        $max = $bounds['max'] ?? null;
        if (($min !== null && $number < $min) || ($max !== null && $number > $max)) {
            throw new ArgumentOutOfRangeException($code);
        }
    }

    


    private static function bounds(): array
    {
        return self::BOUNDS;
    }
}
