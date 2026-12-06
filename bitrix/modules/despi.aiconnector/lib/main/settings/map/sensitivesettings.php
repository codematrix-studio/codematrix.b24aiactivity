<?php



namespace Despi\Aiconnector\Main\Settings\Map;

class SensitiveSettings
{
    
    public const CODES = [
        'GENERAL_API_KEY',
        'GENERAL_OPENAI_COMPATIBLE_EXTRA_HEADERS',
        'GENERAL_PROXY_PASSWORD',
    ];

    public static function isSensitive(string $code): bool
    {
        return in_array($code, self::CODES, true);
    }
}
