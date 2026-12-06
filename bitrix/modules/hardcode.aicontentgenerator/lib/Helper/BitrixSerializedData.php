<?php

namespace Hardcode\AiContentGenerator\Helper;

/**
 * Разбор сериализованных настроек из БД Bitrix (USER_TYPE_SETTINGS, enum XML_ID и т.п.).
 * Не использует HTTP-ввод; allowed_classes отключён.
 */
final class BitrixSerializedData
{
    public static function toArray(string $raw): array
    {
        if ($raw === '' || !self::looksLikeSerialized($raw)) {
            return [];
        }

        $parsed = unserialize($raw, ['allowed_classes' => false]);

        return is_array($parsed) ? $parsed : [];
    }

    public static function localizedLabel(string $raw, string $lang): string
    {
        $data = self::toArray($raw);
        if ($data === []) {
            return '';
        }

        $label = trim((string)($data[$lang] ?? reset($data) ?: ''));

        return $label;
    }

    private static function looksLikeSerialized(string $raw): bool
    {
        return (bool)preg_match('/^(a|O|s|i|b|d|N);/', $raw);
    }
}
