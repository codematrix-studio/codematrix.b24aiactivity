<?php


namespace Despi\Aiconnector\Main\Iblock;

final class ValueFormatter
{
    



    public static function toString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_string($value)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_array($value)) {
            $parts = [];
            foreach ($value as $item) {
                $piece = self::toString($item);
                if ($piece !== '') {
                    $parts[] = $piece;
                }
            }
            return implode(', ', $parts);
        }

        return '';
    }

    



    public static function flatten(array $map): array
    {
        $result = [];
        foreach ($map as $key => $value) {
            $result[$key] = self::toString($value);
        }
        return $result;
    }

    public static function asString(mixed $value, string $default = ''): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (is_bool($value)) {
            return $value ? '1' : '';
        }
        return $default;
    }

    public static function asInt(mixed $value, int $default = 0): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            return (int) $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        return $default;
    }
}
