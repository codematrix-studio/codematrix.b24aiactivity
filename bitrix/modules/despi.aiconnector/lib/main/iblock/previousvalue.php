<?php


namespace Despi\Aiconnector\Main\Iblock;

use Despi\Aiconnector\Main\Iblock\Element\HtmlPropertyValue;

final class PreviousValue
{
    private const MULTIPLE_KEY = 'aiconnector_multiple';
    private const MULTIPLE_PREFIX = '{"aiconnector_multiple":';
    private const IMAGE_WRITE_KEY = 'aiconnector_image_write';
    private const IMAGE_WRITE_PREFIX = '{"aiconnector_image_write":';

    




    public static function encode(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (!is_array($value) || !self::hasNonEmptyItem($value)) {
            return '';
        }

        $json = json_encode([self::MULTIPLE_KEY => array_values($value)], JSON_UNESCAPED_UNICODE);

        return is_string($json) ? $json : '';
    }

    






    public static function decode(string $stored): string|array
    {
        if (!str_starts_with($stored, self::MULTIPLE_PREFIX)) {
            return $stored;
        }

        $decoded = json_decode($stored, true);
        if (!is_array($decoded) || !isset($decoded[self::MULTIPLE_KEY]) || !is_array($decoded[self::MULTIPLE_KEY])) {
            return $stored;
        }

        $items = $decoded[self::MULTIPLE_KEY];
        if (!array_is_list($items)) {
            return $stored;
        }

        $values = [];
        foreach ($items as $item) {
            if (is_array($item)) {
                $values[] = self::htmlPair($item) ?? ValueFormatter::toString($item);
            } else {
                $values[] = ValueFormatter::asString($item);
            }
        }

        return $values;
    }

    






    public static function encodeImageWrite(int $snapshotId, array $addedFileIds): string
    {
        $json = json_encode([
            self::IMAGE_WRITE_KEY => [
                'snapshot_id' => max(0, $snapshotId),
                'added_file_ids' => self::positiveIds($addedFileIds),
            ],
        ]);

        return is_string($json) ? $json : '';
    }

    






    public static function decodeImageWrite(string $stored): ?array
    {
        $stored = trim($stored);
        if (!str_starts_with($stored, self::IMAGE_WRITE_PREFIX)) {
            return null;
        }

        $decoded = json_decode($stored, true);
        if (!is_array($decoded) || !isset($decoded[self::IMAGE_WRITE_KEY]) || !is_array($decoded[self::IMAGE_WRITE_KEY])) {
            return null;
        }

        $payload = $decoded[self::IMAGE_WRITE_KEY];
        $snapshotId = $payload['snapshot_id'] ?? 0;
        $added = $payload['added_file_ids'] ?? [];

        return [
            'snapshotId' => is_int($snapshotId) && $snapshotId > 0 ? $snapshotId : 0,
            'addedFileIds' => is_array($added) ? self::positiveIds($added) : [],
        ];
    }

    



    private static function positiveIds(array $ids): array
    {
        $result = [];
        foreach ($ids as $id) {
            if (is_string($id) && preg_match('/^\d+$/', $id) === 1) {
                $id = (int) $id;
            }
            if (is_int($id) && $id > 0 && !in_array($id, $result, true)) {
                $result[] = $id;
            }
        }

        return $result;
    }

    






    private static function htmlPair(array $item): ?array
    {
        $text = $item['TEXT'] ?? null;
        if (!is_string($text)) {
            return null;
        }

        return ['TEXT' => $text, 'TYPE' => strtoupper(HtmlPropertyValue::normalizeType($item['TYPE'] ?? null))];
    }

    


    private static function hasNonEmptyItem(array $value): bool
    {
        foreach ($value as $item) {
            if (ValueFormatter::toString($item) !== '') {
                return true;
            }
        }

        return false;
    }
}
