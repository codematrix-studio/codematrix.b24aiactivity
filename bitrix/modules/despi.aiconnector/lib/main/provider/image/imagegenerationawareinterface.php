<?php


namespace Despi\Aiconnector\Main\Provider\Image;

use Despi\Aiconnector\Main\Dto\ProviderResponse;
use Despi\Aiconnector\Main\Provider\Deferred\DeferredSubmitResult;

interface ImageGenerationAwareInterface
{
    
    public function supportsImageGeneration(string $modelOverride = ''): bool;

    




    public function describeImageParams(string $modelOverride = ''): array;

    






    public function generateImages(ImageRequest $request): ProviderResponse;

    





    public function submitImages(ImageRequest $request): DeferredSubmitResult;
}
