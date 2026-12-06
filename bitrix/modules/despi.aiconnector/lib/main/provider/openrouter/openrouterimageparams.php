<?php


namespace Despi\Aiconnector\Main\Provider\Openrouter;

use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\ImageParams;

final class OpenrouterImageParams
{
    
    private const SKIPPED_CATALOG_PARAMS = ['prompt', 'model', 'stream', 'user', 'session_id', 'provider'];

    
    private const INT_TYPES = ['range', 'integer', 'int', 'number'];

    











    public static function normalize(mixed $supported): array
    {
        if (!is_array($supported) || $supported === []) {
            return [];
        }
        if (array_is_list($supported)) {
            return self::listFormLimits($supported);
        }

        $result = [];
        foreach ($supported as $key => $spec) {
            $descriptor = is_string($key) && is_array($spec) ? self::specDescriptor(trim($key), $spec) : null;
            if ($descriptor !== null) {
                $result[] = $descriptor->toArray();
            }
        }

        return $result;
    }

    



    private static function listFormLimits(array $supported): array
    {
        $result = [];
        if (in_array(OpenrouterImageClient::PARAM_INPUT_REFERENCES, $supported, true)) {
            $result[] = (new ImageParamDescriptor(ImageParamDescriptor::KEY_INPUTS, ImageParamDescriptor::TYPE_INT, min: 0, max: OpenrouterImageClient::MAX_INPUT_REFERENCES))->toArray();
        }
        if (in_array(OpenrouterImageClient::PARAM_COUNT, $supported, true)) {
            $result[] = (new ImageParamDescriptor(ImageParamDescriptor::KEY_MAX_IMAGES, ImageParamDescriptor::TYPE_INT, min: 1, max: OpenrouterImageClient::MAX_COUNT))->toArray();
        }

        return $result;
    }

    


    private static function specDescriptor(string $key, array $spec): ?ImageParamDescriptor
    {
        if ($key === '' || in_array($key, self::SKIPPED_CATALOG_PARAMS, true)) {
            return null;
        }

        return match ($key) {
            OpenrouterImageClient::PARAM_COUNT
                => self::limitDescriptor(ImageParamDescriptor::KEY_MAX_IMAGES, $spec, 1, OpenrouterImageClient::MAX_COUNT),
            OpenrouterImageClient::PARAM_INPUT_REFERENCES
                => self::limitDescriptor(ImageParamDescriptor::KEY_INPUTS, $spec, 0, OpenrouterImageClient::MAX_INPUT_REFERENCES),
            default => self::paramDescriptor($key, $spec),
        };
    }

    





    private static function limitDescriptor(string $key, array $spec, int $defaultMin, int $fallbackMax): ImageParamDescriptor
    {
        [$min, $max] = self::specType($spec) === 'enum'
            ? self::enumBounds($spec['values'] ?? null)
            : [self::intBound($spec['min'] ?? null), self::intBound($spec['max'] ?? null)];

        return new ImageParamDescriptor(
            $key,
            ImageParamDescriptor::TYPE_INT,
            min: $min ?? $defaultMin,
            max: $max ?? $fallbackMax,
        );
    }

    


    private static function enumBounds(mixed $values): array
    {
        $numbers = [];
        foreach (self::enumValues($values) as $value) {
            if (preg_match('/^\d+$/', $value) === 1) {
                $numbers[] = (int)$value;
            }
        }

        return $numbers === [] ? [null, null] : [min($numbers), max($numbers)];
    }

    


    private static function paramDescriptor(string $key, array $spec): ?ImageParamDescriptor
    {
        $type = self::specType($spec);
        $values = self::enumValues($spec['values'] ?? null);
        if ($key === ImageParams::KEY_OUTPUT_FORMAT) {
            $values = array_values(array_filter(
                $values,
                static fn(string $value): bool => strtolower($value) !== OpenrouterImageClient::FORMAT_SVG,
            ));
        }
        if ($type === 'enum' || $values !== []) {
            return self::enumDescriptor($key, $values, $spec['default'] ?? null);
        }
        if ($type === 'boolean' || $type === 'bool') {
            $default = $spec['default'] ?? null;
            return new ImageParamDescriptor($key, ImageParamDescriptor::TYPE_BOOL, default: is_bool($default) ? $default : null);
        }

        return self::scalarDescriptor($key, $type, $spec);
    }

    


    private static function enumDescriptor(string $key, array $values, mixed $default): ?ImageParamDescriptor
    {
        if ($values === []) {
            return null;
        }
        if (is_string($default) && !in_array($default, $values, true)) {
            $default = null;
        }

        return new ImageParamDescriptor($key, ImageParamDescriptor::TYPE_ENUM, $values, default: $default);
    }

    




    private static function scalarDescriptor(string $key, string $type, array $spec): ImageParamDescriptor
    {
        $min = $spec['min'] ?? null;
        $max = $spec['max'] ?? null;
        $default = $spec['default'] ?? null;
        $integer = !self::isFractional($min) && !self::isFractional($max)
            && (in_array($type, self::INT_TYPES, true) || $key === ImageParams::KEY_SEED);
        if (!$integer) {
            return new ImageParamDescriptor($key, ImageParamDescriptor::TYPE_STRING, default: $default);
        }

        return new ImageParamDescriptor(
            $key,
            ImageParamDescriptor::TYPE_INT,
            min: self::intBound($min),
            max: self::intBound($max),
            default: $default,
        );
    }

    


    private static function specType(array $spec): string
    {
        return is_string($spec['type'] ?? null) ? strtolower(trim($spec['type'])) : '';
    }

    


    private static function enumValues(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $values = [];
        foreach ($raw as $value) {
            $text = is_string($value) || is_int($value) || is_float($value) ? trim((string)$value) : '';
            if ($text !== '' && !in_array($text, $values, true)) {
                $values[] = $text;
            }
        }

        return $values;
    }

    private static function isFractional(mixed $value): bool
    {
        return is_float($value) && floor($value) !== $value;
    }

    



    private static function intBound(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value) && floor($value) === $value && abs($value) < (float)PHP_INT_MAX) {
            return (int)$value;
        }
        if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
            return (int)trim($value);
        }

        return null;
    }
}
