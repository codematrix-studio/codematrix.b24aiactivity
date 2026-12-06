<?php


namespace Despi\Aiconnector\Main\Provider\OpenAICompatible;

use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Provider\Catalog\CatalogModalities;

final class OpenaiCompatibleModalities
{
    
    private const LMSTUDIO_TYPE_VLM = 'vlm';

    
    private const LMSTUDIO_TYPE_LLM = 'llm';

    
    private const CAPABILITY_VISION = 'vision';

    







    public static function resolve(array $item, bool $visionMasked): array
    {
        [$input, $output] = self::fromServer($item);

        if ($visionMasked && !in_array(ModelInfo::MODALITY_IMAGE, $input, true)) {
            $input = array_values(array_unique(array_merge($input !== [] ? $input : [ModelInfo::MODALITY_TEXT], [ModelInfo::MODALITY_IMAGE])));
            $output = $output !== [] ? $output : [ModelInfo::MODALITY_TEXT];
        }

        return [$input, $output];
    }

    





    public static function closedVisionRule(ModelMaskList $vision, string $model, bool $imageModel): ?bool
    {
        if ($imageModel || $vision->masks() === []) {
            return null;
        }

        return $vision->matches($model);
    }

    







    public static function withoutImageInput(array $input, array $output): array
    {
        $input = array_values(array_diff($input, [ModelInfo::MODALITY_IMAGE]));

        return [$input !== [] ? $input : [ModelInfo::MODALITY_TEXT], $output];
    }

    








    public static function fromServer(array $item): array
    {
        [$input, $output] = CatalogModalities::fromArchitecture($item['architecture'] ?? null);
        if ($input !== [] || $output !== []) {
            return [$input, $output];
        }

        $vision = [[ModelInfo::MODALITY_TEXT, ModelInfo::MODALITY_IMAGE], [ModelInfo::MODALITY_TEXT]];
        $type = is_string($item['type'] ?? null) ? strtolower(trim($item['type'])) : '';
        if ($type === self::LMSTUDIO_TYPE_VLM) {
            return $vision;
        }
        if ($type === self::LMSTUDIO_TYPE_LLM) {
            return [[ModelInfo::MODALITY_TEXT], [ModelInfo::MODALITY_TEXT]];
        }

        return in_array(self::CAPABILITY_VISION, CatalogModalities::normalize($item['capabilities'] ?? null), true) ? $vision : [[], []];
    }
}
