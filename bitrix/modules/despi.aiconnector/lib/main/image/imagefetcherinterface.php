<?php


namespace Despi\Aiconnector\Main\Image;

interface ImageFetcherInterface
{
    








    public function fetch(string $url, int $maxBytes, int $timeoutSeconds): array;
}
