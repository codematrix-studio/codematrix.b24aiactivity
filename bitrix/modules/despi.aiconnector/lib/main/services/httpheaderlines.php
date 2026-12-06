<?php


namespace Despi\Aiconnector\Main\Services;

class HttpHeaderLines
{
    
    private const NAME_PATTERN = "/^[!#$%&'*+.^_`|~0-9A-Za-z-]+$/";

    
    private const TRIM_CHARS = " \t\n\r\x0B\f";

    
    private const RESERVED_NAMES = ['host', 'content-length', 'content-type', 'transfer-encoding', 'connection'];

    








    public static function parse(string $text): array
    {
        
        $headers = [];
        
        $namesByLower = [];
        $invalid = [];

        $lines = preg_split('/\r\n|\r|\n/', $text);
        if ($lines === false) {
            $lines = [$text];
        }

        foreach ($lines as $index => $rawLine) {
            $line = trim($rawLine, self::TRIM_CHARS);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $colon = strpos($line, ':');
            if ($colon === false) {
                $invalid[] = $index + 1;
                continue;
            }

            $name = trim(substr($line, 0, $colon), self::TRIM_CHARS);
            $value = trim(substr($line, $colon + 1), self::TRIM_CHARS);
            if (!self::isValidName($name) || !self::isValidValue($value) || self::isReservedName($name)) {
                $invalid[] = $index + 1;
                continue;
            }

            $lower = strtolower($name);
            if (isset($namesByLower[$lower])) {
                unset($headers[$namesByLower[$lower]]);
            }
            $namesByLower[$lower] = $name;
            $headers[$name] = $value;
        }

        return ['headers' => $headers, 'invalid' => $invalid];
    }

    
    public static function isValidName(string $name): bool
    {
        return preg_match(self::NAME_PATTERN, $name) === 1;
    }

    
    public static function isValidValue(string $value): bool
    {
        return strpbrk($value, "\r\n\0") === false;
    }

    
    public static function isReservedName(string $name): bool
    {
        return in_array(strtolower($name), self::RESERVED_NAMES, true);
    }
}
