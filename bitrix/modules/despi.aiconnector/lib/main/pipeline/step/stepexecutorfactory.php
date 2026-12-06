<?php


namespace Despi\Aiconnector\Main\Pipeline\Step;

use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Image\ModuleFileStore;
use Despi\Aiconnector\Main\Prompt\PromptEngine;
use Despi\Aiconnector\Main\Provider\ProviderInterface;

final class StepExecutorFactory
{
    


    public static function create(
        StepType $type,
        ProviderInterface $provider,
        PromptEngine $promptEngine,
        ?ModuleFileStore $files = null,
    ): StepExecutorInterface {
        switch ($type) {
            case StepType::Text:
                return new TextGenerationStep($provider, $promptEngine);
            case StepType::Image:
                return new ImageGenerationStep($provider, $promptEngine, $files);
            default:
                
                
                return new TextGenerationStep($provider, $promptEngine);
        }
    }
}
