<?php


namespace Despi\Aiconnector\Main\Enum;

enum WriteMode: string
{
    case Overwrite = 'overwrite';
    case Append = 'append';
    case OnlyIfEmpty = 'only_if_empty';
}
