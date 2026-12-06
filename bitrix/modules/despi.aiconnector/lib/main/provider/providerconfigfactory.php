<?php


namespace Despi\Aiconnector\Main\Provider;

use Despi\Aiconnector\Main\Dto\ProviderConfig;
use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Settings\SettingsUtils;

class ProviderConfigFactory
{
    


    public static function create(ProviderType $type, string $apiKey, string $model, int $timeout = 0): ProviderConfig
    {
        
        
        
        $compatible = $type === ProviderType::OpenAICompatible;

        return new ProviderConfig(
            type: $type,
            apiKey: $apiKey,
            model: $model,
            endpoint: SettingsUtils::resolveEndpoint(),
            proxy: SettingsUtils::resolveProxy(),
            timeout: match (true) {
                $timeout > 0 => $timeout,
                $compatible => SettingsUtils::resolveTimeout(),
                default => SettingsUtils::DEFAULT_TIMEOUT,
            },
            extraHeaders: $compatible ? SettingsUtils::resolveExtraHeaders() : [],
            sslVerify: !$compatible || SettingsUtils::resolveSslVerify(),
        );
    }
}
