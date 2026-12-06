<?php


namespace Despi\Aiconnector\Main\Enum;

enum OpenaiCompatibleAuthScheme: string
{
    case Bearer = 'bearer';
    case ApiKey = 'api_key';
    case Header = 'header';
    case None = 'none';
}
