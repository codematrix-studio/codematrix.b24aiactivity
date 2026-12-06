<?php


namespace Despi\Aiconnector\Main\Enum;

enum TargetTextType: string
{
    case Auto = 'auto';
    case Text = 'text';
    case Html = 'html';

    


    public static function fromMixed(mixed $value): self
    {
        if (!is_string($value)) {
            return self::Auto;
        }
        return self::tryFrom(strtolower(trim($value))) ?? self::Auto;
    }
}
