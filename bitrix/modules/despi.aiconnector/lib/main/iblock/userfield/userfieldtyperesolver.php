<?php


namespace Despi\Aiconnector\Main\Iblock\UserField;

use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;

final class UserFieldTypeResolver
{
    


    public static function resolveFromBitrixUserField(array $userField): ?IblockFieldTypes
    {
        $userTypeId = ValueFormatter::asString($userField['USER_TYPE_ID'] ?? null);
        $multiple = ValueFormatter::asString($userField['MULTIPLE'] ?? null, 'N') === 'Y';

        return match ($userTypeId) {
            'string' => IblockFieldTypes::String,
            'integer' => IblockFieldTypes::Integer,
            'double' => IblockFieldTypes::Double,
            'date' => IblockFieldTypes::Date,
            'datetime' => IblockFieldTypes::DateTime,
            'boolean' => IblockFieldTypes::Boolean,
            'enumeration' => IblockFieldTypes::List,
            'iblock_element' => IblockFieldTypes::IblockElementBinding,
            'iblock_section' => IblockFieldTypes::IblockElementBinding,
            'hlblock' => IblockFieldTypes::HlblockElementBinding,
            'file' => $multiple ? IblockFieldTypes::FileMultiple : IblockFieldTypes::File,
            default => null,
        };
    }
}
