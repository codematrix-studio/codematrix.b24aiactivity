<?php


namespace Despi\Aiconnector\Main\Provider;

use Despi\Aiconnector\Main\Dto\ProviderConfig;
use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Provider\Deepseek\DeepseekProvider;
use Despi\Aiconnector\Main\Provider\Gigachat\GigachatProvider;
use Despi\Aiconnector\Main\Provider\OpenAICompatible\OpenAICompatibleProvider;
use Despi\Aiconnector\Main\Provider\Openrouter\OpenrouterProvider;
use Despi\Aiconnector\Main\Provider\Polza\PolzaProvider;
use Despi\Aiconnector\Main\Provider\Yandex\YandexProvider;

class ProviderFactory
{
    public static function create(ProviderConfig $config): ProviderInterface
    {
        return match ($config->type) {
            ProviderType::OpenRouter => new OpenrouterProvider($config),
            ProviderType::Polza => new PolzaProvider($config),
            ProviderType::OpenAICompatible => new OpenAICompatibleProvider($config),
            ProviderType::DeepSeek => new DeepseekProvider($config),
            ProviderType::GigaChat => new GigachatProvider($config),
            ProviderType::Yandex => new YandexProvider($config),
        };
    }

    





    public static function providerClass(ProviderType $type): string
    {
        return match ($type) {
            ProviderType::OpenRouter => OpenrouterProvider::class,
            ProviderType::Polza => PolzaProvider::class,
            ProviderType::OpenAICompatible => OpenAICompatibleProvider::class,
            ProviderType::DeepSeek => DeepseekProvider::class,
            ProviderType::GigaChat => GigachatProvider::class,
            ProviderType::Yandex => YandexProvider::class,
        };
    }
}
