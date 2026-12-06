<?php


namespace Despi\Aiconnector\Main\Provider\Image;

interface ImageSupportStateInterface
{
    



    public function imageSupportUnknown(string $modelOverride = ''): bool;
}
