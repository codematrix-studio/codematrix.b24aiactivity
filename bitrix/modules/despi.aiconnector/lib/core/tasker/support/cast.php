<?php


namespace Despi\Aiconnector\Core\Tasker\Support;





final class Cast
{
    
    public static function toInt(mixed $value, int $default = 0): int
    {
        return is_numeric($value) ? (int)$value : $default;
    }

    





    public static function positiveInts(array $values): array
    {
        $result = [];
        foreach ($values as $value) {
            $id = self::toInt($value);
            if ($id > 0) {
                $result[] = $id;
            }
        }

        return $result;
    }
}
