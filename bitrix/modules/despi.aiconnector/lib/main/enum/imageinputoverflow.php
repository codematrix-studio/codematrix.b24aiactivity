<?php


namespace Despi\Aiconnector\Main\Enum;

enum ImageInputOverflow: string
{
    case Skip = 'skip';
    case TakeFirst = 'take_first';

    
    public const ROW_KEY = 'image_input_overflow';

    


    public static function fromMixed(mixed $value): self
    {
        if (!is_string($value)) {
            return self::Skip;
        }

        return self::tryFrom(strtolower(trim($value))) ?? self::Skip;
    }
}
