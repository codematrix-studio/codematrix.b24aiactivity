<?php


namespace Despi\Aiconnector\Main\Provider\Image;

use Despi\Aiconnector\Main\Provider\ProviderException;
use Despi\Aiconnector\Main\Provider\ProviderTransportException;

interface ProviderFileSourceInterface
{
    
    public const MEDIA_KEY = 'provider_ref';

    






    public function fetchProviderFile(string $ref): array;

    
    public function deleteProviderFile(string $ref): void;
}
