<?php



namespace Despi\Aiconnector\AdminApp\Actions;

use Despi\Aiconnector\Main\Dto\ModelInfo;
use Despi\Aiconnector\Main\Enum\ModelPurpose;
use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Enum\StepType;
use Despi\Aiconnector\Main\Image\ImageInputCapsResolver;
use Despi\Aiconnector\Main\Provider\Catalog\ModelCatalogCache;
use Despi\Aiconnector\Main\Provider\Image\ImageGenerationAwareInterface;
use Despi\Aiconnector\Main\Provider\OpenAICompatible\ModelMaskList;
use Despi\Aiconnector\Main\Provider\OpenAICompatible\OpenaiCompatibleImageClient;
use Despi\Aiconnector\Main\Provider\ProviderConfigFactory;
use Despi\Aiconnector\Main\Provider\ProviderFactory;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\Map\GeneralSettings;
use Despi\Aiconnector\Main\Settings\SettingsUtils;

class ProviderActions
{
    public const ACTION_MAP = [
        'testProviderConnection' => [
            'params' => [
                'message' => 'string',
                'profileId' => 'int',
            ]
        ],
        'getModels' => [
            'params' => [
                'providerCode' => 'string',
                'profileId' => 'int',
                'purpose' => 'string',
            ]
        ],
    ];

    
    public const PURPOSE_ALL = 'all';

    private readonly ModelCatalogCache $modelCatalogCache;

    


    public function __construct(?ModelCatalogCache $modelCatalogCache = null)
    {
        $this->modelCatalogCache = $modelCatalogCache ?? new ModelCatalogCache();
    }

    













    public function getModels(string $providerCode, string $purpose = 'text'): array
    {
        $providerType = ProviderType::tryFrom($providerCode);

        if ($providerType === null) {
            return [
                'success' => false,
                'error' => LangMsg::get('PROVIDER_ACTIONS_UNKNOWN_PROVIDER', ['#CODE#' => $providerCode]),
            ];
        }

        $apiKey = GeneralSettings::getApiKey();
        if ($apiKey === '' && $providerType !== ProviderType::OpenAICompatible) {
            return ['success' => false, 'error' => LangMsg::get('PROVIDER_ACTIONS_API_KEY_MISSING')];
        }

        if (self::isYandexFolderMissing($providerType)) {
            return ['success' => false, 'error' => LangMsg::get('YANDEX_PROVIDER_FOLDER_MISSING')];
        }

        $config = ProviderConfigFactory::create($providerType, $apiKey, '');
        $endpoint = $config->endpoint;

        
        
        $catalogScope = SettingsUtils::resolveCatalogScope($providerType, $endpoint);

        $models = $this->modelCatalogCache->models(
            ModelCatalogCache::buildModelsKey($providerType->value, $catalogScope, $apiKey),
            static fn(): array => ProviderFactory::create($config)->listModels(),
        );

        $filter = self::resolvePurpose($purpose);
        $selected = $filter === null
            ? $models
            : array_values(array_filter($models, static fn(ModelInfo $m): bool => $m->matchesPurpose($filter)));

        return [
            'success' => true,
            'models' => array_map(
                static fn(ModelInfo $m): array => $m->toArray(),
                $selected,
            ),
            'imageGeneration' => self::canGenerateImages($providerType, $models),
            ...self::imageInputFlags($providerType),
        ];
    }

    







    private static function imageInputFlags(ProviderType $providerType): array
    {
        $caps = ImageInputCapsResolver::forType($providerType, null, StepType::Text);

        return [
            'imageInput' => $caps->accepts !== false,
            'imageInputFormats' => $caps->acceptedMimes(),
            'imageInputMax' => $caps->accepts === false ? 0 : ($caps->max ?? 0),
        ];
    }

    


    private static function resolvePurpose(string $purpose): ?ModelPurpose
    {
        $purpose = strtolower(trim($purpose));
        if ($purpose === self::PURPOSE_ALL) {
            return null;
        }

        return ModelPurpose::tryFrom($purpose) ?? ModelPurpose::Text;
    }

    







    private static function canGenerateImages(ProviderType $providerType, array $models): bool
    {
        if (!is_a(ProviderFactory::providerClass($providerType), ImageGenerationAwareInterface::class, true)) {
            return false;
        }

        if ($providerType === ProviderType::OpenAICompatible) {
            return OpenaiCompatibleImageClient::isConfigured(
                SettingsUtils::resolveOpenaiCompatibleImageMode(),
                new ModelMaskList(SettingsUtils::resolveOpenaiCompatibleImageModels()),
            );
        }

        foreach ($models as $model) {
            if ($model->outputsImage()) {
                return true;
            }
        }

        return false;
    }

    


    public function testProviderConnection(string $message): array
    {
        $providerCode = GeneralSettings::getProviderType();
        $providerType = ProviderType::tryFrom($providerCode);

        if ($providerType === null) {
            return [
                'success' => false,
                'error' => LangMsg::get('PROVIDER_ACTIONS_UNKNOWN_PROVIDER', ['#CODE#' => $providerCode]),
            ];
        }

        $apiKey = GeneralSettings::getApiKey();
        if ($apiKey === '' && $providerType !== ProviderType::OpenAICompatible) {
            return ['success' => false, 'error' => LangMsg::get('PROVIDER_ACTIONS_API_KEY_MISSING')];
        }

        if (self::isYandexFolderMissing($providerType)) {
            return ['success' => false, 'error' => LangMsg::get('YANDEX_PROVIDER_FOLDER_MISSING')];
        }

        $model = SettingsUtils::resolveModel();
        if ($model === '') {
            return ['success' => false, 'error' => LangMsg::get('PROVIDER_ACTIONS_MODEL_MISSING')];
        }

        $config = ProviderConfigFactory::create($providerType, $apiKey, $model);

        $provider = ProviderFactory::create($config);
        $response = $provider->chat($message);

        return [
            'success' => true,
            'content' => $response->content,
            'model' => $response->model,
            'tokens' => $response->tokenUsage->toArray(),
        ];
    }

    


    private static function isYandexFolderMissing(ProviderType $providerType): bool
    {
        return $providerType === ProviderType::Yandex && SettingsUtils::resolveYandexFolderId() === '';
    }
}
