<?php


namespace Despi\Aiconnector\Main\Pipeline\Graph;

use Despi\Aiconnector\Main\Prompt\Placeholder\ModernPlaceholderResolver;

final class StepRefExtractor
{
    
    public const ROW_TEXT_FIELDS = ['user_prompt', 'system_prompt'];

    
    public const IMAGE_SOURCE_FIELD = 'field';
    public const IMAGE_SOURCE_PROP = 'prop';
    public const IMAGE_SOURCE_STATIC = 'static';
    public const IMAGE_SOURCE_STEP = 'step';

    



    private const IF_BLOCK_PATTERN = '/\{IF\s(?:(?!\{IF\s).)*?\{\/IF\}/si';

    







    public static function fromRow(array $row): array
    {
        $texts = [];
        foreach (self::ROW_TEXT_FIELDS as $field) {
            $value = $row[$field] ?? null;
            if (is_string($value) && $value !== '') {
                $texts[] = $value;
            }
        }

        return self::collect($texts);
    }

    





    public static function fromText(string $text): array
    {
        return $text === '' ? [] : self::collect([$text]);
    }

    















    public static function imageRefsFromRow(array $row): array
    {
        $resolver = new ModernPlaceholderResolver();
        $refs = [];
        foreach (self::ROW_TEXT_FIELDS as $field) {
            $value = $row[$field] ?? null;
            if (!is_string($value) || $value === '') {
                continue;
            }

            $unconditional = self::imageRefsOfText($resolver, self::withoutConditionalBlocks($value));
            foreach (self::imageRefsOfText($resolver, $value) as $hash => $ref) {
                $refs[] = [
                    'source' => $ref['source'],
                    'key' => $ref['key'],
                    'prompt' => $field,
                    'conditional' => !isset($unconditional[$hash]),
                ];
            }
        }

        return $refs;
    }

    




    private static function imageRefsOfText(ModernPlaceholderResolver $resolver, string $text): array
    {
        $refs = [];
        foreach ($resolver->extractPlaceholders($text) as $placeholder) {
            $ref = self::imageRef($placeholder['type'], $placeholder['key']);
            if ($ref !== null) {
                $refs[$ref['source'] . ':' . $ref['key']] ??= $ref;
            }
        }

        return $refs;
    }

    



    public static function withoutConditionalBlocks(string $text): string
    {
        do {
            $previous = $text;
            $text = preg_replace(self::IF_BLOCK_PATTERN, '', $text) ?? $previous;
        } while ($text !== $previous);

        return $text;
    }

    


    private static function imageRef(string $type, string $key): ?array
    {
        if ($type === ModernPlaceholderResolver::TYPE_STEP) {
            return ctype_digit($key) && (int)$key > 0
                ? ['source' => self::IMAGE_SOURCE_STEP, 'key' => (string)(int)$key]
                : null;
        }
        if ($type !== ModernPlaceholderResolver::TYPE_IMAGE) {
            return null;
        }

        if (preg_match('/^(PROP|STATIC)\s*:\s*(.*)$/s', $key, $m) === 1) {
            return [
                'source' => $m[1] === 'PROP' ? self::IMAGE_SOURCE_PROP : self::IMAGE_SOURCE_STATIC,
                'key' => trim($m[2]),
            ];
        }

        return ['source' => self::IMAGE_SOURCE_FIELD, 'key' => $key];
    }

    



    private static function collect(array $texts): array
    {
        $resolver = new ModernPlaceholderResolver();
        $refs = [];
        foreach ($texts as $text) {
            foreach ($resolver->extractPlaceholders($text) as $placeholder) {
                if ($placeholder['type'] !== ModernPlaceholderResolver::TYPE_STEP) {
                    continue;
                }
                $key = $placeholder['key'];
                if (ctype_digit($key) && (int)$key > 0) {
                    $refs[(int)$key] = true;
                }
            }
        }

        $result = array_keys($refs);
        sort($result);

        return $result;
    }
}
