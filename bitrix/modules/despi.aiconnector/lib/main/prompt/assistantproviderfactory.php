<?php



namespace Despi\Aiconnector\Main\Prompt;

use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Provider\ProviderConfigFactory;
use Despi\Aiconnector\Main\Provider\ProviderFactory;
use Despi\Aiconnector\Main\Services\Module\LangMsg;
use Despi\Aiconnector\Main\Settings\Map\GeneralSettings;
use Despi\Aiconnector\Main\Settings\SettingsUtils;

final class AssistantProviderFactory
{
    
    public const MODEL_MAX_LENGTH = 200;

    






    public function create(int $timeout = 0, string $model = ''): AssistantProvider
    {
        $providerCode = GeneralSettings::getProviderType();
        $providerType = ProviderType::tryFrom($providerCode);
        if ($providerType === null) {
            throw new AssistantProviderException(
                AssistantProviderException::CODE_UNKNOWN_PROVIDER,
                LangMsg::get('PROMPT_IMPROVER_ACTIONS_UNKNOWN_PROVIDER', ['#TYPE#' => $providerCode]),
            );
        }

        $apiKey = GeneralSettings::getApiKey();
        if ($apiKey === '' && $providerType !== ProviderType::OpenAICompatible) {
            throw new AssistantProviderException(
                AssistantProviderException::CODE_NO_API_KEY,
                LangMsg::get('PROMPT_IMPROVER_ACTIONS_NO_API_KEY'),
            );
        }

        $model = mb_substr(trim($model), 0, self::MODEL_MAX_LENGTH);
        if ($model === '') {
            $model = SettingsUtils::resolveModel();
        }
        if ($model === '') {
            throw new AssistantProviderException(
                AssistantProviderException::CODE_NO_MODEL,
                LangMsg::get('PROMPT_IMPROVER_ACTIONS_NO_MODEL'),
            );
        }

        $config = ProviderConfigFactory::create($providerType, $apiKey, $model, $timeout);

        try {
            $provider = ProviderFactory::create($config);
        } catch (\Throwable $e) {
            throw new AssistantProviderException(
                AssistantProviderException::CODE_PROVIDER_ERROR,
                LangMsg::get('PROMPT_IMPROVER_ACTIONS_PROVIDER_ERROR', ['#MESSAGE#' => $e->getMessage()]),
                $e,
            );
        }

        return new AssistantProvider($provider, $providerType, $model);
    }
}
