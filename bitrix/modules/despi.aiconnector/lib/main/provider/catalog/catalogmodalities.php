<?php


namespace Despi\Aiconnector\Main\Provider\Catalog;

final class CatalogModalities
{
    





    public static function fromArchitecture(mixed $architecture): array
    {
        if (!is_array($architecture)) {
            return [[], []];
        }

        return [
            self::normalize($architecture['input_modalities'] ?? null),
            self::normalize($architecture['output_modalities'] ?? null),
        ];
    }

    





    public static function normalize(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $list = [];
        foreach ($raw as $item) {
            $value = is_string($item) ? strtolower(trim($item)) : '';
            if ($value !== '' && !in_array($value, $list, true)) {
                $list[] = $value;
            }
        }

        return $list;
    }
}
