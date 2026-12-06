<?php


namespace Despi\Aiconnector\Main\Enum;

enum ValidationFailAction: string
{
    case SkipItem = 'skip_item';
    case Skip = 'skip';
    case Error = 'error';
}
