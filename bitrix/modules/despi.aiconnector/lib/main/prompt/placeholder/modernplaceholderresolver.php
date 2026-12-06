<?php


namespace Despi\Aiconnector\Main\Prompt\Placeholder;

use Despi\Aiconnector\Main\Image\ImageStepValue;
use Despi\Aiconnector\Main\Prompt\PromptImageData;

class ModernPlaceholderResolver
{
    public const TYPE_FIELD = 'field';
    public const TYPE_SEO = 'seo';
    public const TYPE_PROPERTY = 'property';
    public const TYPE_USERFIELD = 'userfield';
    public const TYPE_SECTION = 'section';
    public const TYPE_STEP = 'step';
    public const TYPE_IMAGE = 'image';

    
    public const IMAGE_FIELD_KEYS = ['PREVIEW_PICTURE', 'DETAIL_PICTURE'];

    
    public const IMAGE_PROP_PREFIX = 'prop';

    
    public const IMAGE_STATIC_PREFIX = 'static';

    



    public const PATTERN = '/\{\{\s*([a-z_][a-z_0-9]*)\s*:\s*([^}\s][^}]*?)\s*\}\}/i';

    


















    public function resolve(string $template, array $data): string
    {
        return (string) preg_replace_callback(
            self::PATTERN,
            function (array $matches) use ($data): string {
                $type = strtolower($matches[1]);
                $key = strtoupper(trim($matches[2]));

                $value = $this->resolveValue($type, $key, $data);
                return $value ?? $matches[0];
            },
            $template,
        );
    }

    








    public function resolveValue(string $type, string $key, array $data): ?string
    {
        $type = strtolower($type);
        if ($type === self::TYPE_IMAGE) {
            $ids = $this->resolveImageIds($type, $key, $data);
            return $ids === null ? null : implode(', ', $ids);
        }

        $dataKey = $this->mapKey($type, strtoupper($key));
        if ($dataKey === null) {
            return null;
        }

        $value = $data[$dataKey] ?? null;
        if ($value === null) {
            return null;
        }

        
        if ($type === self::TYPE_STEP && ImageStepValue::decode((string) $value) === []) {
            return '';
        }

        return (string) $value;
    }

    










    public function resolveImageIds(string $type, string $key, array $data): ?array
    {
        $set = $this->resolveImageSet($type, $key, $data);

        return $set === null ? null : $set['ids'];
    }

    







    public function resolveImageSet(string $type, string $key, array $data): ?array
    {
        $type = strtolower($type);
        if ($type !== self::TYPE_IMAGE && $type !== self::TYPE_STEP) {
            return null;
        }

        $dataKey = $this->mapKey($type, strtoupper(trim($key)));
        if ($dataKey === null) {
            return null;
        }

        $value = $data[$dataKey] ?? null;
        if ($value === null) {
            return null;
        }

        if ($type === self::TYPE_STEP) {
            if (!is_string($value)) {
                return null;
            }
            $all = ImageStepValue::decode($value);
        } else {
            $all = self::normalizeImageIds($value);
        }
        if ($all === null) {
            return null;
        }

        return [
            'ids' => array_slice($all, 0, PromptImageData::MAX_IMAGES_PER_PLACEHOLDER),
            'total' => count($all),
        ];
    }

    






    public function imageSourceTotal(string $source, array $data): ?int
    {
        $source = trim($source);
        $stepPrefix = self::TYPE_STEP . ':';
        $set = str_starts_with(strtolower($source), $stepPrefix)
            ? $this->resolveImageSet(self::TYPE_STEP, substr($source, strlen($stepPrefix)), $data)
            : $this->resolveImageSet(self::TYPE_IMAGE, $source, $data);

        return $set === null ? null : $set['total'];
    }

    



    public function imageSource(string $type, string $key): ?string
    {
        $type = strtolower($type);
        $key = strtoupper(trim($key));

        if ($type === self::TYPE_STEP) {
            return ctype_digit($key) && (int)$key > 0 ? self::TYPE_STEP . ':' . (int)$key : null;
        }
        if ($type !== self::TYPE_IMAGE) {
            return null;
        }
        if (in_array($key, self::IMAGE_FIELD_KEYS, true)) {
            return $key;
        }

        $prefixed = self::parsePrefixedImageKey($key);
        return $prefixed === null ? null : $prefixed[0] . ':' . $prefixed[1];
    }

    




    public function extractPlaceholders(string $template): array
    {
        if (!preg_match_all(self::PATTERN, $template, $matches, PREG_SET_ORDER)) {
            return [];
        }

        
        $unique = [];
        foreach ($matches as $m) {
            $type = strtolower($m[1]);
            $key = strtoupper(trim($m[2]));
            $hash = $type . ':' . $key;
            if (isset($unique[$hash])) {
                continue;
            }
            $unique[$hash] = [
                'type' => $type,
                'key' => $key,
                'raw' => $m[0],
            ];
        }

        return array_values($unique);
    }

    


    public function hasUnresolved(string $text): bool
    {
        return (bool) preg_match(self::PATTERN, $text);
    }

    private function mapKey(string $type, string $key): ?string
    {
        return match ($type) {
            self::TYPE_FIELD => $key,
            self::TYPE_SEO => $key,
            self::TYPE_PROPERTY => 'PROPERTY_' . $key,
            self::TYPE_USERFIELD => $key,
            self::TYPE_SECTION => 'SECTION_' . $key,
            self::TYPE_STEP => ctype_digit($key) && (int)$key > 0 ? 'STEP_' . (int)$key : null,
            self::TYPE_IMAGE => $this->mapImageKey($key),
            default => null,
        };
    }

    private function mapImageKey(string $key): ?string
    {
        if (in_array($key, self::IMAGE_FIELD_KEYS, true)) {
            return $key;
        }

        $prefixed = self::parsePrefixedImageKey($key);
        if ($prefixed === null) {
            return null;
        }

        return $prefixed[0] === self::IMAGE_PROP_PREFIX
            ? 'PROPERTY_' . $prefixed[1] . '_ID'
            : 'IMAGE_STATIC_' . $prefixed[1];
    }

    




    private static function parsePrefixedImageKey(string $key): ?array
    {
        if (preg_match('/^(prop|static)\s*:\s*(\d+)$/i', trim($key), $m) !== 1 || (int)$m[2] <= 0) {
            return null;
        }

        return [strtolower($m[1]), (int)$m[2]];
    }

    





    private static function normalizeImageIds(mixed $value): array
    {
        $candidates = [];
        foreach (is_array($value) ? $value : [$value] as $item) {
            if (is_int($item)) {
                $candidates[] = $item;
                continue;
            }
            if (!is_string($item)) {
                continue;
            }
            foreach (explode(',', $item) as $chunk) {
                $chunk = trim($chunk);
                if ($chunk !== '' && ctype_digit($chunk)) {
                    $candidates[] = (int)$chunk;
                }
            }
        }

        $ids = [];
        foreach ($candidates as $id) {
            if ($id <= 0 || in_array($id, $ids, true)) {
                continue;
            }
            $ids[] = $id;
        }

        return $ids;
    }
}
