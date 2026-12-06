<?php


namespace Despi\Aiconnector\Main\Image;

use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Provider\Catalog\ModelCatalogCache;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\Openai\OpenaiProvider;
use Despi\Aiconnector\Main\Provider\ProviderFactory;
use Despi\Aiconnector\Main\Provider\ProviderInterface;
use Despi\Aiconnector\Main\Settings\SettingsUtils;

final class ImageInputCapsResolver
{
    
    private static ?ModelCatalogCache $catalogCache = null;

    



    public static function useCatalogCache(?ModelCatalogCache $cache): void
    {
        self::$catalogCache = $cache;
    }

    



    public static function forProvider(ProviderInterface $provider, string $model, StepType $stepType): ImageInputCaps
    {
        $config = $provider->getConfig();
        $model = trim($model) !== '' ? trim($model) : trim($config->model);

        $caps = self::forType($config->type, self::catalogModel($provider, $model), $stepType, modelId: $model);
        if ($stepType === StepType::Text && $caps->accepts !== false && $model !== '' && !self::classAcceptsModel($config->type, $model)) {
            return ImageInputCaps::none();
        }

        return $caps;
    }

    







    public static function forType(ProviderType $type, ?ModelInfo $model, StepType $stepType, array $imageParams = [], string $modelId = ''): ImageInputCaps
    {
        return $stepType === StepType::Image
            ? self::imageStepCaps($type, $model, $imageParams, trim($modelId) !== '' ? trim($modelId) : ($model->id ?? ''))
            : self::textStepCaps($type, $model);
    }

    private static function textStepCaps(ProviderType $type, ?ModelInfo $model): ImageInputCaps
    {
        $class = ProviderFactory::providerClass($type);
        if (!is_a($class, OpenaiProvider::class, true) || !$class::supportsImageInput()) {
            return ImageInputCaps::none();
        }

        if ($model !== null) {
            if (!self::classAcceptsModel($type, $model->id)) {
                return ImageInputCaps::none();
            }
            if ($model->inputModalities !== [] && !in_array(ModelInfo::MODALITY_IMAGE, $model->inputModalities, true)) {
                return ImageInputCaps::none();
            }
        }

        $mimes = self::narrowedMimes($class::inputImageMimes());
        if ($mimes === null) {
            return ImageInputCaps::none();
        }
        $max = $class::maxInputImages();

        return new ImageInputCaps(true, $max > 0 ? $max : null, $mimes);
    }

    


    private static function imageStepCaps(ProviderType $type, ?ModelInfo $model, array $imageParams, string $modelId): ImageInputCaps
    {
        $class = ProviderFactory::providerClass($type);
        $modelMimes = self::modelInputMimes($type, $modelId);
        if ($modelMimes !== null) {
            $mimes = self::narrowedMimes($modelMimes);
        } else {
            $mimes = is_a($class, OpenaiProvider::class, true) ? self::narrowedMimes($class::inputImageMimes()) : [];
        }
        if ($mimes === null) {
            return ImageInputCaps::none();
        }

        $ceiling = self::classInputCeiling($type);
        if ($imageParams === [] && $model === null) {
            
            
            $imageParams = self::classStaticImageParams($type, $modelId);
            if ($imageParams === []) {
                return new ImageInputCaps(null, $ceiling, $mimes);
            }
        }

        
        $params = $imageParams !== [] ? $imageParams : $model->imageParams;
        $limit = ImageParamDescriptor::inputLimit($params);
        if ($limit === 0) {
            return ImageInputCaps::none();
        }

        return new ImageInputCaps(
            true,
            $limit === null || $ceiling === null ? ($limit ?? $ceiling) : min($limit, $ceiling),
            $mimes,
            min: ImageParamDescriptor::inputMin($params),
        );
    }

    







    private static function modelInputMimes(ProviderType $type, string $modelId): ?array
    {
        $class = ProviderFactory::providerClass($type);
        if ($modelId === '' || !method_exists($class, 'imageModelInputMimes')) {
            return null;
        }
        $mimes = $class::imageModelInputMimes($modelId);
        if (!is_array($mimes) || $mimes === []) {
            return null;
        }

        return array_values(array_filter($mimes, 'is_string'));
    }

    





    private static function classStaticImageParams(ProviderType $type, string $modelId): array
    {
        $class = ProviderFactory::providerClass($type);
        if ($modelId === '' || !method_exists($class, 'staticImageModelParams')) {
            return [];
        }
        $params = $class::staticImageModelParams($modelId);
        if (!is_array($params)) {
            return [];
        }
        

        return $params;
    }

    




    private static function classInputCeiling(ProviderType $type): ?int
    {
        $class = ProviderFactory::providerClass($type);
        if (!method_exists($class, 'imageInputCeiling')) {
            return null;
        }
        $ceiling = $class::imageInputCeiling();

        return is_int($ceiling) && $ceiling > 0 ? $ceiling : null;
    }

    



    private static function classAcceptsModel(ProviderType $type, string $model): bool
    {
        $class = ProviderFactory::providerClass($type);
        if (!method_exists($class, 'modelAcceptsImages')) {
            return true;
        }
        return $class::modelAcceptsImages($model) !== false;
    }

    






    private static function narrowedMimes(array $providerMimes): ?array
    {
        $common = [];
        foreach ($providerMimes as $mime) {
            $mime = ImageInputPreparer::normalizeMime($mime);
            if (in_array($mime, ImageInputPreparer::PREPARABLE_MIME, true) && !in_array($mime, $common, true)) {
                $common[] = $mime;
            }
        }
        if ($common === []) {
            return null;
        }

        $sorted = $common;
        sort($sorted);
        $allowed = ImageInputPreparer::ALLOWED_MIME;
        sort($allowed);

        return $sorted === $allowed ? [] : $common;
    }

    



    private static function catalogModel(ProviderInterface $provider, string $model): ?ModelInfo
    {
        if ($model === '') {
            return null;
        }

        $config = $provider->getConfig();
        $models = (self::$catalogCache ?? new ModelCatalogCache())->modelsOrNull(
            ModelCatalogCache::buildModelsKey(
                $config->type->value,
                SettingsUtils::resolveCatalogScope($config->type, $config->endpoint),
                $config->apiKey,
            ),
            static fn(): array => $provider->listModels(),
        );
        foreach ($models ?? [] as $info) {
            if ($info->id === $model) {
                return $info;
            }
        }

        return null;
    }
}
