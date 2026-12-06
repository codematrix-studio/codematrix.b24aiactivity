<?php



namespace Despi\Aiconnector\Main\Settings;

use Despi\Aiconnector\Main\Enum\OpenaiCompatibleAuthScheme;
use Despi\Aiconnector\Main\Enum\OpenaiCompatibleImageMode;
use Despi\Aiconnector\Main\Enum\OpenaiCompatibleReasoningFormat;
use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Services\HttpHeaderLines;
use Despi\Aiconnector\Main\Settings\Map\GeneralSettings;

class SettingsUtils
{
    
    public const GIGACHAT_SCOPE_DEFAULT = 'GIGACHAT_API_PERS';

    
    public const GIGACHAT_SCOPES = ['GIGACHAT_API_PERS', 'GIGACHAT_API_B2B', 'GIGACHAT_API_CORP'];

    
    public const DEFAULT_TIMEOUT = 60;

    
    public const OPENAI_COMPATIBLE_TIMEOUT_MIN = 5;
    public const OPENAI_COMPATIBLE_TIMEOUT_MAX = 1800;

    
    public const OPENAI_COMPATIBLE_MAX_INPUT_IMAGES_MAX = 100;

    



    public static function resolveModel(): string
    {
        $providerType = ProviderType::tryFrom(GeneralSettings::getProviderType());

        return match ($providerType) {
            ProviderType::OpenRouter => GeneralSettings::getDefaultModelOpenrouter(),
            ProviderType::Polza => GeneralSettings::getDefaultModelPolza(),
            ProviderType::OpenAICompatible => GeneralSettings::getDefaultModelOpenaiCompatible(),
            ProviderType::DeepSeek => GeneralSettings::getDefaultModelDeepseek(),
            ProviderType::GigaChat => GeneralSettings::getDefaultModelGigachat(),
            ProviderType::Yandex => GeneralSettings::getDefaultModelYandex(),
            null => '',
        };
    }

    






    public static function resolveEndpoint(): string
    {
        $providerType = ProviderType::tryFrom(GeneralSettings::getProviderType());

        return $providerType === ProviderType::OpenAICompatible
            ? GeneralSettings::getOpenaiCompatibleEndpoint()
            : '';
    }

    







    public static function resolveExtraHeaders(): array
    {
        $providerType = ProviderType::tryFrom(GeneralSettings::getProviderType());
        if ($providerType !== ProviderType::OpenAICompatible) {
            return [];
        }

        return HttpHeaderLines::parse(GeneralSettings::getOpenaiCompatibleExtraHeaders())['headers'];
    }

    




    public static function resolveTimeout(): int
    {
        if (!self::isOpenaiCompatibleSelected()) {
            return self::DEFAULT_TIMEOUT;
        }

        $timeout = GeneralSettings::getOpenaiCompatibleTimeout();

        return $timeout >= self::OPENAI_COMPATIBLE_TIMEOUT_MIN && $timeout <= self::OPENAI_COMPATIBLE_TIMEOUT_MAX
            ? $timeout
            : self::DEFAULT_TIMEOUT;
    }

    












    public static function resolveProxy(): string
    {
        if (!GeneralSettings::isProxyEnabled()) {
            return '';
        }

        $address = trim(GeneralSettings::getProxyAddress());
        if ($address === '') {
            return '';
        }

        $parsed = parse_url(str_contains($address, '://') ? $address : 'http://' . $address);
        if ($parsed === false || ($parsed['host'] ?? '') === '') {
            return '';
        }

        $scheme = ($parsed['scheme'] ?? '') !== '' ? $parsed['scheme'] : 'http';

        $userinfo = '';
        $login = trim(GeneralSettings::getProxyLogin());
        if ($login !== '') {
            $password = GeneralSettings::getProxyPassword();
            $userinfo = rawurlencode($login) . ($password !== '' ? ':' . rawurlencode($password) : '') . '@';
        }

        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';

        return $scheme . '://' . $userinfo . $parsed['host'] . $port;
    }

    



    public static function resolveSslVerify(): bool
    {
        return !self::isOpenaiCompatibleSelected() || GeneralSettings::isOpenaiCompatibleSslVerify();
    }

    



    public static function resolveOpenaiCompatibleAuthScheme(): OpenaiCompatibleAuthScheme
    {
        if (!self::isOpenaiCompatibleSelected()) {
            return OpenaiCompatibleAuthScheme::Bearer;
        }

        return OpenaiCompatibleAuthScheme::tryFrom(strtolower(trim(GeneralSettings::getOpenaiCompatibleAuthScheme())))
            ?? OpenaiCompatibleAuthScheme::Bearer;
    }

    



    public static function resolveOpenaiCompatibleAuthHeader(): string
    {
        return self::isOpenaiCompatibleSelected() ? trim(GeneralSettings::getOpenaiCompatibleAuthHeader()) : '';
    }

    



    public static function resolveOpenaiCompatibleReasoningFormat(): OpenaiCompatibleReasoningFormat
    {
        if (!self::isOpenaiCompatibleSelected()) {
            return OpenaiCompatibleReasoningFormat::None;
        }

        return OpenaiCompatibleReasoningFormat::tryFrom(strtolower(trim(GeneralSettings::getOpenaiCompatibleReasoningFormat())))
            ?? OpenaiCompatibleReasoningFormat::None;
    }

    




    public static function resolveOpenaiCompatibleVisionModels(): string
    {
        return self::isOpenaiCompatibleSelected() ? GeneralSettings::getOpenaiCompatibleVisionModels() : '';
    }

    





    public static function resolveOpenaiCompatibleMaxInputImages(): int
    {
        if (!self::isOpenaiCompatibleSelected()) {
            return 0;
        }

        $max = GeneralSettings::getOpenaiCompatibleMaxInputImages();

        return $max > 0 && $max <= self::OPENAI_COMPATIBLE_MAX_INPUT_IMAGES_MAX ? $max : 0;
    }

    



    public static function resolveOpenaiCompatibleImageMode(): OpenaiCompatibleImageMode
    {
        if (!self::isOpenaiCompatibleSelected()) {
            return OpenaiCompatibleImageMode::None;
        }

        return OpenaiCompatibleImageMode::tryFrom(strtolower(trim(GeneralSettings::getOpenaiCompatibleImageMode())))
            ?? OpenaiCompatibleImageMode::None;
    }

    



    public static function resolveOpenaiCompatibleImageModels(): string
    {
        return self::isOpenaiCompatibleSelected() ? GeneralSettings::getOpenaiCompatibleImageModels() : '';
    }

    






    public static function resolveOpenaiCompatibleImageExtra(): array
    {
        return self::isOpenaiCompatibleSelected() ? self::parseJsonObject(GeneralSettings::getOpenaiCompatibleImageExtra()) : [];
    }

    




    public static function parseJsonObject(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '' || $raw[0] !== '{') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        if (!is_array($decoded) || array_is_list($decoded) && $decoded !== []) {
            return [];
        }

        $result = [];
        foreach ($decoded as $key => $value) {
            $result[(string)$key] = $value;
        }

        return $result;
    }

    





    public static function resolveCatalogScope(ProviderType $providerType, string $endpoint): string
    {
        return match ($providerType) {
            ProviderType::GigaChat => $endpoint . "\n" . self::resolveGigachatScope(),
            ProviderType::Yandex => $endpoint . "\n" . self::resolveYandexFolderId(),
            ProviderType::OpenAICompatible => implode("\n", [
                $endpoint,
                trim(self::resolveOpenaiCompatibleVisionModels()),
                self::resolveOpenaiCompatibleImageMode()->value,
                trim(self::resolveOpenaiCompatibleImageModels()),
            ]),
            default => $endpoint,
        };
    }

    private static function isOpenaiCompatibleSelected(): bool
    {
        return ProviderType::tryFrom(GeneralSettings::getProviderType()) === ProviderType::OpenAICompatible;
    }

    



    public static function resolveGigachatScope(): string
    {
        $scope = strtoupper(trim(GeneralSettings::getGigachatScope()));

        return in_array($scope, self::GIGACHAT_SCOPES, true) ? $scope : self::GIGACHAT_SCOPE_DEFAULT;
    }

    



    public static function resolveGigachatSslVerify(): bool
    {
        return GeneralSettings::isGigachatSslVerify();
    }

    


    public static function resolveYandexFolderId(): string
    {
        return trim(GeneralSettings::getYandexFolderId());
    }
}
