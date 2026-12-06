<?php


namespace Despi\Aiconnector\Main\Provider\Image;

use Despi\Aiconnector\Main\Services\Module\LangMsg;

final class ImageParamDescriptor
{
    public const TYPE_ENUM = 'enum';
    public const TYPE_INT = 'int';
    public const TYPE_STRING = 'string';
    public const TYPE_BOOL = 'bool';

    public const TYPES = [self::TYPE_ENUM, self::TYPE_INT, self::TYPE_STRING, self::TYPE_BOOL];

    
    public const KEY_INPUTS = 'images';

    



    public const KEY_MAX_IMAGES = 'max_images';

    
    public const KEY_PROMPT_MAX_LENGTH = 'prompt_max_length';

    
    public const LIMIT_KEYS = [self::KEY_INPUTS, self::KEY_MAX_IMAGES, self::KEY_PROMPT_MAX_LENGTH];

    
    public readonly array $values;

    




    public function __construct(
        public readonly string $key,
        public readonly string $type,
        array $values = [],
        public readonly ?int $min = null,
        public readonly ?int $max = null,
        public readonly mixed $default = null,
        public readonly bool $required = false,
    ) {
        $this->values = $values;
    }

    


    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'type' => $this->type,
            'values' => $this->values,
            'min' => $this->min,
            'max' => $this->max,
            'default' => $this->default,
            'required' => $this->required,
        ];
    }

    







    public static function fromArray(array $data): ?self
    {
        $key = $data['key'] ?? null;
        if (!is_string($key) || trim($key) === '') {
            return null;
        }

        $type = $data['type'] ?? null;
        if (!is_string($type) || !in_array($type, self::TYPES, true)) {
            return null;
        }

        $values = [];
        if (array_key_exists('values', $data) && $data['values'] !== null) {
            $rawValues = $data['values'];
            if (!is_array($rawValues) || !array_is_list($rawValues)) {
                return null;
            }
            foreach ($rawValues as $value) {
                if (is_string($value)) {
                    $values[] = $value;
                } elseif (is_int($value)) {
                    $values[] = (string) $value;
                } else {
                    return null;
                }
            }
        }
        if ($type === self::TYPE_ENUM && $values === []) {
            return null;
        }

        [$minOk, $min] = self::optionalInt($data, 'min');
        [$maxOk, $max] = self::optionalInt($data, 'max');
        if (!$minOk || !$maxOk) {
            return null;
        }

        $required = $data['required'] ?? false;
        if (!is_bool($required)) {
            return null;
        }

        return new self(
            key: trim($key),
            type: $type,
            values: $values,
            min: $min,
            max: $max,
            default: $data['default'] ?? null,
            required: $required,
        );
    }

    





    public function accepts(mixed $value): bool
    {
        if ($value === null || $value === '' || $value === []) {
            return true;
        }

        if ($this->type === self::TYPE_ENUM) {
            if (!is_string($value) && !is_int($value) && !is_float($value)) {
                return false;
            }
            $text = trim((string) $value);
            foreach ($this->values as $allowed) {
                if (strcasecmp($allowed, $text) === 0) {
                    return true;
                }
            }

            return false;
        }

        if ($this->type === self::TYPE_INT) {
            $int = self::integer($value);

            return $int !== null
                && ($this->min === null || $int >= $this->min)
                && ($this->max === null || $int <= $this->max);
        }

        return true;
    }

    



    public function allowedText(): string
    {
        if ($this->type === self::TYPE_ENUM) {
            return implode(', ', $this->values);
        }
        if ($this->type !== self::TYPE_INT) {
            return '';
        }

        return match (true) {
            $this->min !== null && $this->max !== null => LangMsg::get('IMAGE_PARAM_DESCRIPTOR_RANGE', ['#MIN#' => $this->min, '#MAX#' => $this->max]),
            $this->min !== null => LangMsg::get('IMAGE_PARAM_DESCRIPTOR_RANGE_MIN', ['#MIN#' => $this->min]),
            $this->max !== null => LangMsg::get('IMAGE_PARAM_DESCRIPTOR_RANGE_MAX', ['#MAX#' => $this->max]),
            default => LangMsg::get('IMAGE_PARAM_DESCRIPTOR_INTEGER'),
        };
    }

    


    public static function valueText(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }

        return (string) json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    





    public static function inputLimit(array $imageParams): ?int
    {
        $param = self::findParam($imageParams, self::KEY_INPUTS);
        if ($param === null) {
            return 0;
        }
        return $param['max'] === null ? null : max(0, $param['max']);
    }

    






    public static function inputMin(array $imageParams): ?int
    {
        $param = self::findParam($imageParams, self::KEY_INPUTS);

        return $param !== null && $param['min'] !== null && $param['min'] > 0 ? $param['min'] : null;
    }

    





    public static function outputLimit(array $imageParams): ?int
    {
        $param = self::findParam($imageParams, self::KEY_MAX_IMAGES);
        if ($param === null) {
            return 1;
        }
        return $param['max'] === null ? null : max(1, $param['max']);
    }

    





    public static function promptLimit(array $imageParams): ?int
    {
        $param = self::findParam($imageParams, self::KEY_PROMPT_MAX_LENGTH);

        return $param !== null && $param['max'] !== null && $param['max'] > 0 ? $param['max'] : null;
    }

    






    public static function withoutLimits(array $imageParams): array
    {
        return array_values(array_filter(
            $imageParams,
            static fn(array $param): bool => !in_array($param['key'], self::LIMIT_KEYS, true),
        ));
    }

    






    public static function describeStepParams(array $imageParams): array
    {
        $descriptors = [];
        foreach (self::withoutLimits($imageParams) as $param) {
            $descriptor = self::fromArray($param);
            if ($descriptor !== null) {
                $descriptors[] = $descriptor;
            }
        }

        return $descriptors;
    }

    





    public static function singleOutputNoInputs(): array
    {
        return [
            (new self(key: self::KEY_INPUTS, type: self::TYPE_INT, min: 0, max: 0))->toArray(),
            (new self(key: self::KEY_MAX_IMAGES, type: self::TYPE_INT, min: 1, max: 1))->toArray(),
        ];
    }

    




    public static function joinPrompt(string $systemPrompt, string $prompt): string
    {
        $parts = array_filter([trim($systemPrompt), trim($prompt)], static fn(string $part): bool => $part !== '');

        return implode("\n\n", $parts);
    }

    



    private static function findParam(array $imageParams, string $key): ?array
    {
        foreach ($imageParams as $param) {
            if ($param['key'] === $key) {
                return $param;
            }
        }

        return null;
    }

    


    private static function integer(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value) && is_finite($value) && floor($value) === $value) {
            return (int) $value;
        }
        if (is_string($value) && preg_match('/^\s*-?\d+\s*$/', $value) === 1) {
            return (int) trim($value);
        }

        return null;
    }

    



    private static function optionalInt(array $data, string $key): array
    {
        $value = $data[$key] ?? null;
        if ($value === null) {
            return [true, null];
        }
        if (is_int($value)) {
            return [true, $value];
        }
        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return [true, (int) $value];
        }

        return [false, null];
    }
}
