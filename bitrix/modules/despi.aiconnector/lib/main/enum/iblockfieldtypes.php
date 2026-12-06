<?php


namespace Despi\Aiconnector\Main\Enum;

enum IblockFieldTypes: string
{
    case String = 'string';
    case Integer = 'integer';
    case Double = 'double';
    case Date = 'date';
    case DateTime = 'datetime';

    case List = 'list';
    case HlblockElementBinding = 'hlblock_element';
    case IblockElementBinding = 'iblock_element';

    case File = 'file';
    case FileMultiple = 'file_multiple';

    



    case Boolean = 'boolean';
}
