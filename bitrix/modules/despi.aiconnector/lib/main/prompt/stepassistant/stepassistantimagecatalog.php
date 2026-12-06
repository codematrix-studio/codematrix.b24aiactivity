<?php



namespace Despi\Aiconnector\Main\Prompt\StepAssistant;

use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;




final class StepAssistantImageCatalog
{
    
    public const LIMIT_KEYS = ImageParamDescriptor::LIMIT_KEYS;

    




    public function __construct(
        public readonly bool $supported = false,
        public readonly ?array $models = null,
        public readonly string $defaultModel = '',
    ) {}

    



    public function find(string $id): ?ModelInfo
    {
        $id = trim($id);
        if ($id === '' || $this->models === null) {
            return null;
        }
        if (isset($this->models[$id])) {
            return $this->models[$id];
        }
        foreach ($this->models as $modelId => $info) {
            if (strcasecmp($modelId, $id) === 0) {
                return $info;
            }
        }

        return null;
    }

    


    public function effectiveModel(string $override): string
    {
        $override = trim($override);

        return $override !== '' ? $override : $this->defaultModel;
    }

    




    public static function stepParams(ModelInfo $info): array
    {
        return ImageParamDescriptor::withoutLimits($info->imageParams);
    }

    




    public static function inputLimit(ModelInfo $info): ?int
    {
        return ImageParamDescriptor::inputLimit($info->imageParams);
    }

    



    public static function outputLimit(ModelInfo $info): ?int
    {
        return ImageParamDescriptor::outputLimit($info->imageParams);
    }
}
