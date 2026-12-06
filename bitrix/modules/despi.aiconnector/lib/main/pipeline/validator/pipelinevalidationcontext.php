<?php


namespace Despi\Aiconnector\Main\Pipeline\Validator;

use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Dto\StepConfig;
use Despi\Aiconnector\Main\Enum\EntityType;
use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Iblock\EntityGatewayFactory;
use Despi\Aiconnector\Main\Iblock\FieldDescriptor;
use Despi\Aiconnector\Main\Image\ImageInputCaps;
use Despi\Aiconnector\Main\Image\ImageInputCapsResolver;
use Despi\Aiconnector\Main\Image\ImageInputPreparer;
use Despi\Aiconnector\Main\Image\ImageSettings;
use Despi\Aiconnector\Main\Provider\Catalog\ModelCatalogCache;
use Despi\Aiconnector\Main\Provider\Image\ImageGenerationAwareInterface;
use Despi\Aiconnector\Main\Provider\Image\ImageParamDescriptor;
use Despi\Aiconnector\Main\Provider\OpenAICompatible\ModelMaskList;
use Despi\Aiconnector\Main\Provider\OpenAICompatible\OpenaiCompatibleImageClient;
use Despi\Aiconnector\Main\Provider\ProviderConfigFactory;
use Despi\Aiconnector\Main\Provider\ProviderFactory;
use Despi\Aiconnector\Main\Settings\Map\GeneralSettings;
use Despi\Aiconnector\Main\Settings\SettingsUtils;

final class PipelineValidationContext
{
    
    private ?\Closure $catalogLoader;

    
    private ?\Closure $fieldsLoader;

    private bool $catalogResolved = false;

    
    private ?array $catalog = null;

    private bool $fieldsResolved = false;

    
    private ?array $fields = null;

    
    private array $fileMimes = [];

    















    public function __construct(
        public readonly ?EntityType $entityType = null,
        public readonly ?ProviderType $providerType = null,
        public readonly bool $providerGeneratesImages = false,
        public readonly ?string $defaultTextModel = null,
        public readonly ?string $defaultImageModel = null,
        array|\Closure|null $catalog = null,
        array|\Closure|null $fields = null,
        public readonly ?bool $providerAcceptsImages = null,
        public readonly ?array $providerInputImageMimes = null,
        public readonly ?int $providerMaxInputImages = null,
        private readonly ?\Closure $fileMimeLoader = null,
        private readonly ?\Closure $catalogIncompleteProbe = null,
        private readonly ?\Closure $imageModelByConfig = null,
        public readonly bool $imageGenerationByConfig = false,
    ) {
        if (is_array($catalog)) {
            $this->catalog = self::indexModels($catalog);
            $this->catalogResolved = true;
            $this->catalogLoader = null;
        } else {
            $this->catalogLoader = $catalog;
        }

        if (is_array($fields)) {
            $this->fields = self::indexFields($fields);
            $this->fieldsResolved = true;
            $this->fieldsLoader = null;
        } else {
            $this->fieldsLoader = $fields;
        }
    }

    


    public static function none(): self
    {
        return new self();
    }

    



    public static function fromProfile(?ModelCatalogCache $catalogCache = null): self
    {
        $catalogCache ??= new ModelCatalogCache();
        $entityType = self::profileEntityType();
        $providerType = ProviderType::tryFrom(GeneralSettings::getProviderType());

        $generatesImages = $providerType !== null
            && is_a(ProviderFactory::providerClass($providerType), ImageGenerationAwareInterface::class, true);

        
        
        $textCaps = $providerType !== null ? ImageInputCapsResolver::forType($providerType, null, StepType::Text) : null;

        $imageByConfig = self::resolveImageByConfig($providerType);

        $sourceId = GeneralSettings::getSourceEntityId();
        $fieldsLoader = null;
        if ($entityType !== null && $sourceId > 0) {
            $fieldsLoader = static fn(): array => (new EntityGatewayFactory())->create($entityType)->getFields($sourceId);
        }

        return new self(
            entityType: $entityType,
            providerType: $providerType,
            providerGeneratesImages: $generatesImages,
            defaultTextModel: $providerType !== null ? trim(SettingsUtils::resolveModel()) : null,
            defaultImageModel: $providerType !== null ? ImageSettings::getDefaultImageModel($providerType) : null,
            catalog: $providerType !== null
                ? self::profileCatalogLoader($providerType, $catalogCache)
                : null,
            fields: $fieldsLoader,
            providerAcceptsImages: $textCaps !== null ? $textCaps->accepts !== false : null,
            providerInputImageMimes: $textCaps?->acceptedMimes(),
            providerMaxInputImages: $textCaps !== null ? ($textCaps->accepts === false ? 0 : ($textCaps->max ?? 0)) : null,
            fileMimeLoader: self::bFileMime(...),
            catalogIncompleteProbe: $providerType !== null
                ? static fn(): bool => !$catalogCache->isComplete(self::profileCatalogKey($providerType))
                : null,
            imageModelByConfig: $imageByConfig?->model,
            imageGenerationByConfig: $imageByConfig?->configured === true,
        );
    }

    





    private static function resolveImageByConfig(?ProviderType $providerType): ?object
    {
        if ($providerType !== ProviderType::OpenAICompatible) {
            return null;
        }

        $mode = SettingsUtils::resolveOpenaiCompatibleImageMode();
        $masks = new ModelMaskList(SettingsUtils::resolveOpenaiCompatibleImageModels());

        return (object) [
            'model' => static fn(string $id): bool => OpenaiCompatibleImageClient::isImageModel($mode, $masks, $id),
            'configured' => OpenaiCompatibleImageClient::isConfigured($mode, $masks),
        ];
    }

    


    public function imageByConfig(): bool
    {
        return $this->imageModelByConfig !== null;
    }

    


    public function imageModelByConfig(string $model): ?bool
    {
        
        $result = $this->imageModelByConfig?->__invoke($model);

        return $result;
    }

    
    private static function profileEntityType(): ?EntityType
    {
        try {
            return EntityType::fromSettingsValue(GeneralSettings::getEntityType());
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    
    private static function bFileMime(int $fileId): ?string
    {
        $file = \CFile::GetFileArray($fileId);

        return is_array($file) && is_string($file['CONTENT_TYPE'] ?? null) ? $file['CONTENT_TYPE'] : null;
    }

    



    public function fileMime(int $fileId): ?string
    {
        if ($this->fileMimeLoader === null || $fileId <= 0) {
            return null;
        }
        if (!array_key_exists($fileId, $this->fileMimes)) {
            try {
                $mime = ($this->fileMimeLoader)($fileId);
            } catch (\Throwable) {
                $mime = null;
            }
            $this->fileMimes[$fileId] = $mime !== null && trim($mime) !== '' ? ImageInputPreparer::normalizeMime($mime) : null;
        }

        return $this->fileMimes[$fileId];
    }

    





    public function imageInputCaps(StepType $stepType, string $model = ''): ImageInputCaps
    {
        if ($stepType === StepType::Text) {
            if ($this->providerAcceptsImages === false) {
                return ImageInputCaps::none();
            }
            $max = $this->providerMaxInputImages;

            return new ImageInputCaps(
                $this->providerAcceptsImages,
                $max !== null && $max > 0 ? $max : null,
                $this->providerInputImageMimes ?? [],
            );
        }

        if ($this->providerType === null) {
            return ImageInputCaps::unknown();
        }
        $info = $this->catalogModel($model);

        return ImageInputCapsResolver::forType($this->providerType, $info, StepType::Image, modelId: $model);
    }

    



    public function hasCatalogSource(): bool
    {
        return $this->catalogResolved || $this->catalogLoader !== null;
    }

    




    public function stepPromptLimit(StepConfig $step): ?int
    {
        if ($step->type !== StepType::Image) {
            return null;
        }
        $model = trim($step->model) !== '' ? trim($step->model) : (string)$this->defaultImageModel;
        $info = $this->catalogModel($model);

        return $info !== null ? ImageParamDescriptor::promptLimit($info->imageParams) : null;
    }

    




    public function catalogModel(string $model): ?ModelInfo
    {
        $model = trim($model);
        if ($model === '' || !$this->hasCatalogSource()) {
            return null;
        }
        $catalog = $this->catalog();
        if ($catalog === null) {
            return null;
        }
        if (isset($catalog[$model])) {
            return $catalog[$model];
        }

        $class = $this->providerType !== null ? ProviderFactory::providerClass($this->providerType) : null;
        if ($class === null || !method_exists($class, 'catalogModelKey')) {
            return null;
        }
        $key = $class::catalogModelKey($model);
        foreach ($catalog as $id => $info) {
            if ($class::catalogModelKey((string)$id) === $key) {
                return $info;
            }
        }

        return null;
    }

    




    public function catalogUnknown(): bool
    {
        if (!$this->hasCatalogSource()) {
            return false;
        }
        if ($this->catalog() === null) {
            return true;
        }
        if ($this->catalogIncompleteProbe === null) {
            return false;
        }
        try {
            return ($this->catalogIncompleteProbe)() === true;
        } catch (\Throwable) {
            return true;
        }
    }

    




    public function catalog(): ?array
    {
        if (!$this->catalogResolved) {
            $this->catalogResolved = true;
            $loader = $this->catalogLoader;
            $this->catalogLoader = null;
            if ($loader !== null) {
                try {
                    $models = $loader();
                    $this->catalog = $models === null ? null : self::indexModels($models);
                } catch (\Throwable) {
                    $this->catalog = null;
                }
            }
        }

        return $this->catalog;
    }

    




    public function fields(): ?array
    {
        if (!$this->fieldsResolved) {
            $this->fieldsResolved = true;
            $loader = $this->fieldsLoader;
            $this->fieldsLoader = null;
            if ($loader !== null) {
                try {
                    $fields = $loader();
                    $this->fields = $fields === null ? null : self::indexFields($fields);
                } catch (\Throwable) {
                    $this->fields = null;
                }
            }
        }

        return $this->fields;
    }

    





    private static function profileCatalogLoader(ProviderType $providerType, ModelCatalogCache $cache): \Closure
    {
        $apiKey = GeneralSettings::getApiKey();

        return static function () use ($providerType, $cache, $apiKey): ?array {
            if ($apiKey === '' && $providerType !== ProviderType::OpenAICompatible) {
                return null;
            }
            if ($providerType === ProviderType::Yandex && SettingsUtils::resolveYandexFolderId() === '') {
                return null;
            }

            $config = ProviderConfigFactory::create($providerType, $apiKey, '');

            return $cache->models(
                self::profileCatalogKey($providerType),
                static fn(): array => ProviderFactory::create($config)->listModels(),
            );
        };
    }

    


    private static function profileCatalogKey(ProviderType $providerType): string
    {
        $apiKey = GeneralSettings::getApiKey();
        $config = ProviderConfigFactory::create($providerType, $apiKey, '');

        return ModelCatalogCache::buildModelsKey(
            $providerType->value,
            SettingsUtils::resolveCatalogScope($providerType, $config->endpoint),
            $apiKey,
        );
    }

    



    private static function indexModels(array $models): array
    {
        $indexed = [];
        foreach ($models as $model) {
            $indexed[$model->id] = $model;
        }

        return $indexed;
    }

    



    private static function indexFields(array $fields): array
    {
        $indexed = [];
        foreach ($fields as $field) {
            $indexed[$field->id] = $field;
        }

        return $indexed;
    }
}
