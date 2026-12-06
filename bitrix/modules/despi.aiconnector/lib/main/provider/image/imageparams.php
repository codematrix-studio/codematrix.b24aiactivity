<?php


namespace Despi\Aiconnector\Main\Provider\Image;

final class ImageParams
{
    public const KEY_ASPECT_RATIO = 'aspect_ratio';
    public const KEY_SIZE = 'size';
    public const KEY_QUALITY = 'quality';
    public const KEY_OUTPUT_FORMAT = 'output_format';
    public const KEY_SEED = 'seed';

    
    public const KNOWN_KEYS = [
        self::KEY_ASPECT_RATIO,
        self::KEY_SIZE,
        self::KEY_QUALITY,
        self::KEY_OUTPUT_FORMAT,
        self::KEY_SEED,
    ];

    
    public readonly array $extra;

    






    public function __construct(
        public readonly string $aspectRatio = '',
        public readonly string $size = '',
        public readonly string $quality = '',
        public readonly string $outputFormat = '',
        public readonly ?int $seed = null,
        array $extra = [],
    ) {
        $this->extra = $extra;
    }

    






    public static function fromArray(array $raw): self
    {
        $extra = [];
        foreach ($raw as $key => $value) {
            $key = (string) $key;
            if (!in_array($key, self::KNOWN_KEYS, true)) {
                $extra[$key] = $value;
            }
        }

        return new self(
            aspectRatio: self::stringValue($raw[self::KEY_ASPECT_RATIO] ?? null),
            size: self::stringValue($raw[self::KEY_SIZE] ?? null),
            quality: self::stringValue($raw[self::KEY_QUALITY] ?? null),
            outputFormat: self::stringValue($raw[self::KEY_OUTPUT_FORMAT] ?? null),
            seed: self::intValue($raw[self::KEY_SEED] ?? null),
            extra: $extra,
        );
    }

    





    public function toArray(): array
    {
        $result = [];
        if ($this->aspectRatio !== '') {
            $result[self::KEY_ASPECT_RATIO] = $this->aspectRatio;
        }
        if ($this->size !== '') {
            $result[self::KEY_SIZE] = $this->size;
        }
        if ($this->quality !== '') {
            $result[self::KEY_QUALITY] = $this->quality;
        }
        if ($this->outputFormat !== '') {
            $result[self::KEY_OUTPUT_FORMAT] = $this->outputFormat;
        }
        if ($this->seed !== null) {
            $result[self::KEY_SEED] = $this->seed;
        }

        foreach ($this->extra as $key => $value) {
            if (in_array($key, self::KNOWN_KEYS, true) || $value === null || $value === '' || $value === []) {
                continue;
            }
            $result[$key] = $value;
        }

        return $result;
    }

    public function isEmpty(): bool
    {
        return $this->toArray() === [];
    }

    private static function stringValue(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return '';
    }

    private static function intValue(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        return null;
    }
}
