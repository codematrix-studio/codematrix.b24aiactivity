<?php


namespace Despi\Aiconnector\Main\Image;

final class ImageStepValue
{
    public const KEY = 'aiconnector_images';
    private const PREFIX = '{"aiconnector_images":';

    





    public static function encode(array $fileIds): string
    {
        $json = json_encode([self::KEY => self::normalizeIds($fileIds)]);

        return is_string($json) ? $json : self::PREFIX . '[]}';
    }

    






    public static function decode(string $value): ?array
    {
        $value = trim($value);
        if (!str_starts_with($value, self::PREFIX)) {
            return null;
        }

        $decoded = json_decode($value, true);
        if (!is_array($decoded) || !array_key_exists(self::KEY, $decoded)) {
            return null;
        }

        $items = $decoded[self::KEY];
        if (!is_array($items) || !array_is_list($items)) {
            return null;
        }

        return self::normalizeIds($items);
    }

    public static function isImageValue(string $value): bool
    {
        return self::decode($value) !== null;
    }

    



    private static function normalizeIds(array $ids): array
    {
        $result = [];
        foreach ($ids as $id) {
            if (is_string($id) && preg_match('/^\d+$/', $id) === 1) {
                $id = (int) $id;
            }
            if (!is_int($id) || $id <= 0 || in_array($id, $result, true)) {
                continue;
            }
            $result[] = $id;
        }

        return $result;
    }
}
