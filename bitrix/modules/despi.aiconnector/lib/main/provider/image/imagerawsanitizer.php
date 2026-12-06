<?php


namespace Despi\Aiconnector\Main\Provider\Image;

final class ImageRawSanitizer
{
    
    public const BASE64_OMITTED = '[base64 omitted]';

    
    private const BASE64_MIN_LENGTH = 256;

    
    private const BASE64_KEYS = ['b64_json', 'base64'];

    





    public static function sanitize(array $raw): array
    {
        $result = [];
        foreach ($raw as $key => $value) {
            if (is_array($value)) {
                $result[$key] = self::sanitize($value);
            } elseif (is_string($value) && (in_array($key, self::BASE64_KEYS, true) || self::looksLikeBase64($value))) {
                $result[$key] = self::BASE64_OMITTED;
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    private static function looksLikeBase64(string $value): bool
    {
        if (preg_match('~^\s*data:[^,]*;base64,~i', $value) === 1) {
            return true;
        }

        return strlen($value) > self::BASE64_MIN_LENGTH
            && preg_match('~^[A-Za-z0-9+/=_\-\s]+$~', $value) === 1;
    }
}
