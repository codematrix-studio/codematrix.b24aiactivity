<?php


namespace Despi\Aiconnector\Main\Enum;

enum OpenaiCompatibleImageMode: string
{
    case None = 'none';
    case ImagesApi = 'images_api';
    case Chat = 'chat';
}
