<?php


namespace Despi\Aiconnector\Main\Provider\Polza;

use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Image\ImageParams;

final class PolzaCatalogParams
{
    
    private const SKIPPED_CATALOG_PARAMS = ['prompt', 'callBackUrl', 'mask_url'];

    












    public static function normalize(mixed $parameters): array
    {
        if (!is_array($parameters)) {
            return [];
        }

        $result = [];
        foreach ($parameters as $key => $spec) {
            if (!is_string($key) || trim($key) === '' || !is_array($spec)) {
                continue;
            }
            if (trim($key) === 'prompt') {
                $promptLimit = self::promptLimit($spec);
                if ($promptLimit !== null) {
                    $result[] = $promptLimit->toArray();
                }
                continue;
            }
            if (in_array($key, self::SKIPPED_CATALOG_PARAMS, true)) {
                continue;
            }
            $result[] = self::normalizeCatalogParam(trim($key), $spec)->toArray();
        }

        return $result;
    }

    





    private static function promptLimit(array $spec): ?ImageParamDescriptor
    {
        $max = self::intBound($spec['max_length'] ?? null);
        if ($max === null || $max <= 0) {
            return null;
        }

        return new ImageParamDescriptor(ImageParamDescriptor::KEY_PROMPT_MAX_LENGTH, ImageParamDescriptor::TYPE_INT, min: 1, max: $max);
    }

    


    private static function normalizeCatalogParam(string $key, array $spec): ImageParamDescriptor
    {
        $default = $spec['default'] ?? null;
        $required = is_bool($spec['required'] ?? null) && $spec['required'];
        $type = is_string($spec['type'] ?? null) ? strtolower(trim($spec['type'])) : '';

        $values = self::enumValues($spec['values'] ?? null);
        if ($values !== []) {
            return new ImageParamDescriptor($key, ImageParamDescriptor::TYPE_ENUM, $values, default: $default, required: $required);
        }

        if ($type === 'boolean' || $type === 'bool' || is_bool($default)) {
            return new ImageParamDescriptor($key, ImageParamDescriptor::TYPE_BOOL, default: $default, required: $required);
        }

        $min = $spec['min'] ?? null;
        $max = $spec['max'] ?? null;
        if (self::isFractional($min) || self::isFractional($max) || self::isFractional($default)) {
            return new ImageParamDescriptor($key, ImageParamDescriptor::TYPE_STRING, default: $default, required: $required);
        }

        if (in_array($type, ['number', 'integer', 'int'], true) || $key === ImageParams::KEY_SEED || $min !== null || $max !== null) {
            return new ImageParamDescriptor(
                $key,
                ImageParamDescriptor::TYPE_INT,
                min: self::intBound($min),
                max: self::intBound($max),
                default: $default,
                required: $required,
            );
        }

        return new ImageParamDescriptor($key, ImageParamDescriptor::TYPE_STRING, default: $default, required: $required);
    }

    


    private static function enumValues(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $values = [];
        foreach ($raw as $value) {
            if (is_string($value) || is_int($value) || is_float($value)) {
                $text = trim((string)$value);
                if ($text !== '' && !in_array($text, $values, true)) {
                    $values[] = $text;
                }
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
