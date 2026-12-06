<?php


namespace Despi\Aiconnector\Main\Iblock\Element;

final class HtmlPropertyValue
{
    





    public static function fromSerialized(string $raw): ?array
    {
        $trimmed = ltrim($raw);
        if (!str_starts_with($trimmed, 'a:') || !str_contains($trimmed, 'TEXT')) {
            return null;
        }

        $decoded = @unserialize($trimmed, ['allowed_classes' => false]);
        if (!is_array($decoded)) {
            return null;
        }

        return self::fromArray($decoded);
    }

    






    public static function fromRaw(mixed $raw): ?array
    {
        if (is_array($raw)) {
            return self::fromArray($raw);
        }
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        return self::fromSerialized($raw) ?? ['text' => $raw, 'type' => 'text'];
    }

    






    public static function listFromRaw(mixed $raw): array
    {
        if (is_array($raw) && self::fromArray($raw) === null) {
            $items = $raw;
        } else {
            $items = [$raw];
        }

        $pairs = [];
        foreach ($items as $item) {
            $parsed = self::fromRaw($item);
            if ($parsed === null || $parsed['text'] === '') {
                continue;
            }
            $pairs[] = ['TEXT' => $parsed['text'], 'TYPE' => strtoupper($parsed['type'])];
        }

        return $pairs;
    }

    


    public static function normalizeType(mixed $stored): string
    {
        $value = is_string($stored) ? strtolower(trim($stored)) : '';
        return $value === 'html' ? 'html' : 'text';
    }

    



    private static function fromArray(array $value): ?array
    {
        $text = $value['TEXT'] ?? null;
        if (!is_string($text)) {
            return null;
        }

        return ['text' => $text, 'type' => self::normalizeType($value['TYPE'] ?? null)];
    }
}
