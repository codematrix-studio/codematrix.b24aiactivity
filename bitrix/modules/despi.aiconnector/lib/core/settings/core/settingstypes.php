<?php


namespace Despi\Aiconnector\Core\Settings\Core;

enum SettingsTypes
{
    case STRING;
    case INTEGER;
    case DOUBLE;
    case BOOLEAN;
    case ARRAY;
    case OBJECT;
}