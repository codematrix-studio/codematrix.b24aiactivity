<?php

namespace Bestrank\BusinessAiHelper\V2\Provider;

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\SystemException;

Loc::loadMessages(dirname(__DIR__) . '/Request.php');

class Registry
{
    /**
     * Провайдеры, поддерживаемые Responses API в модуле.
     */
    private const SUPPORTED_PROVIDERS = [
        'Yandex',
        'YandexQwen3',
        'BotHub',
        'Perplexity',
    ];

    public static function isSupportedProvider(string $provider): bool
    {
        return in_array($provider, self::SUPPORTED_PROVIDERS, true);
    }

    /**
     * @param array $profileRow Строка ModelProfileTable (нужны PROVIDER, SETTINGS)
     */
    public static function createFromProfile(array $profileRow): ProviderInterface
    {
        $name = (string)($profileRow['PROVIDER'] ?? '');

        if (!self::isSupportedProvider($name)) {
            throw new SystemException(
                Loc::getMessage('BR_BAH_V2_ERROR_PROVIDER_UNSUPPORTED', ['#PROVIDER#' => $name]),
            );
        }

        switch ($name) {
            case 'Yandex':
            case 'YandexQwen3':
                return new Yandex($profileRow);
            case 'BotHub':
                return new BotHub($profileRow);
            case 'Perplexity':
                return new Perplexity($profileRow);
        }

        throw new SystemException(
            Loc::getMessage('BR_BAH_V2_ERROR_PROVIDER_UNSUPPORTED', ['#PROVIDER#' => $name]),
        );
    }
}