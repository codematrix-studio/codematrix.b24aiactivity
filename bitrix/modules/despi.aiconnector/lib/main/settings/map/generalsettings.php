<?php



namespace Despi\Aiconnector\Main\Settings\Map;

use Despi\Aiconnector\Main\Settings\SettingsState;

class GeneralSettings
{
    



    public static function getProviderType(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_PROVIDER_TYPE', (object)[]);
        if (is_object($val)) {
            return isset($val->id) ? (string)$val->id : '';
        }
        if (is_array($val)) {
            $v = $val['id'] ?? '';
            return is_scalar($v) ? (string)$v : '';
        }
        return '';
    }

    



    public static function getProviderTypeRaw(): object
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_PROVIDER_TYPE', (object)[]);
        return is_object($val) ? $val : (object)(is_array($val) ? $val : []);
    }

    



    public static function getApiKey(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_API_KEY', '');
        return is_scalar($val) ? (string)$val : '';
    }

    



    public static function getYandexFolderId(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_YANDEX_FOLDER_ID', '');
        return is_scalar($val) ? (string)$val : '';
    }

    



    public static function getOpenaiCompatibleEndpoint(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_OPENAI_COMPATIBLE_ENDPOINT', '');
        return is_scalar($val) ? (string)$val : '';
    }

    




    public static function getOpenaiCompatibleAuthScheme(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_OPENAI_COMPATIBLE_AUTH_SCHEME', 'bearer');
        return is_scalar($val) ? (string)$val : 'bearer';
    }

    



    public static function getOpenaiCompatibleAuthHeader(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_OPENAI_COMPATIBLE_AUTH_HEADER', '');
        return is_scalar($val) ? (string)$val : '';
    }

    



    public static function getOpenaiCompatibleExtraHeaders(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_OPENAI_COMPATIBLE_EXTRA_HEADERS', '');
        return is_scalar($val) ? (string)$val : '';
    }

    



    public static function getOpenaiCompatibleTimeout(): int
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_OPENAI_COMPATIBLE_TIMEOUT', 60);
        return is_scalar($val) ? (int)$val : 60;
    }

    



    public static function isOpenaiCompatibleSslVerify(): bool
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_OPENAI_COMPATIBLE_SSL_VERIFY', true);
        return is_scalar($val) ? (bool)$val : false;
    }

    




    public static function getOpenaiCompatibleReasoningFormat(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_OPENAI_COMPATIBLE_REASONING_FORMAT', 'none');
        return is_scalar($val) ? (string)$val : 'none';
    }

    



    public static function getOpenaiCompatibleVisionModels(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_OPENAI_COMPATIBLE_VISION_MODELS', '');
        return is_scalar($val) ? (string)$val : '';
    }

    



    public static function getOpenaiCompatibleMaxInputImages(): int
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_OPENAI_COMPATIBLE_MAX_INPUT_IMAGES', 0);
        return is_scalar($val) ? (int)$val : 0;
    }

    




    public static function getOpenaiCompatibleImageMode(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_OPENAI_COMPATIBLE_IMAGE_MODE', 'none');
        return is_scalar($val) ? (string)$val : 'none';
    }

    



    public static function getOpenaiCompatibleImageModels(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_OPENAI_COMPATIBLE_IMAGE_MODELS', '');
        return is_scalar($val) ? (string)$val : '';
    }

    



    public static function getOpenaiCompatibleImageExtra(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_OPENAI_COMPATIBLE_IMAGE_EXTRA', '');
        return is_scalar($val) ? (string)$val : '';
    }

    




    public static function getGigachatScope(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_GIGACHAT_SCOPE', 'GIGACHAT_API_PERS');
        return is_scalar($val) ? (string)$val : 'GIGACHAT_API_PERS';
    }

    



    public static function isGigachatSslVerify(): bool
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_GIGACHAT_SSL_VERIFY', false);
        return is_scalar($val) ? (bool)$val : false;
    }

    



    public static function isProxyEnabled(): bool
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_PROXY_ENABLED', false);
        return is_scalar($val) ? (bool)$val : false;
    }

    



    public static function getProxyAddress(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_PROXY_ADDRESS', '');
        return is_scalar($val) ? (string)$val : '';
    }

    



    public static function getProxyLogin(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_PROXY_LOGIN', '');
        return is_scalar($val) ? (string)$val : '';
    }

    



    public static function getProxyPassword(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_PROXY_PASSWORD', '');
        return is_scalar($val) ? (string)$val : '';
    }

    



    public static function getDefaultModelOpenrouter(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_MODEL_OPENROUTER', (object)[]);
        if (is_object($val)) {
            return isset($val->id) ? (string)$val->id : '';
        }
        if (is_array($val)) {
            $v = $val['id'] ?? '';
            return is_scalar($v) ? (string)$v : '';
        }
        return '';
    }

    



    public static function getDefaultModelOpenrouterRaw(): object
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_MODEL_OPENROUTER', (object)[]);
        return is_object($val) ? $val : (object)(is_array($val) ? $val : []);
    }

    



    public static function getDefaultModelPolza(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_MODEL_POLZA', (object)[]);
        if (is_object($val)) {
            return isset($val->id) ? (string)$val->id : '';
        }
        if (is_array($val)) {
            $v = $val['id'] ?? '';
            return is_scalar($v) ? (string)$v : '';
        }
        return '';
    }

    



    public static function getDefaultModelPolzaRaw(): object
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_MODEL_POLZA', (object)[]);
        return is_object($val) ? $val : (object)(is_array($val) ? $val : []);
    }

    



    public static function getDefaultModelDeepseek(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_MODEL_DEEPSEEK', (object)[]);
        if (is_object($val)) {
            return isset($val->id) ? (string)$val->id : '';
        }
        if (is_array($val)) {
            $v = $val['id'] ?? '';
            return is_scalar($v) ? (string)$v : '';
        }
        return '';
    }

    



    public static function getDefaultModelDeepseekRaw(): object
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_MODEL_DEEPSEEK', (object)[]);
        return is_object($val) ? $val : (object)(is_array($val) ? $val : []);
    }

    



    public static function getDefaultModelGigachat(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_MODEL_GIGACHAT', (object)[]);
        if (is_object($val)) {
            return isset($val->id) ? (string)$val->id : '';
        }
        if (is_array($val)) {
            $v = $val['id'] ?? '';
            return is_scalar($v) ? (string)$v : '';
        }
        return '';
    }

    



    public static function getDefaultModelGigachatRaw(): object
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_MODEL_GIGACHAT', (object)[]);
        return is_object($val) ? $val : (object)(is_array($val) ? $val : []);
    }

    



    public static function getDefaultModelYandex(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_MODEL_YANDEX', (object)[]);
        if (is_object($val)) {
            return isset($val->id) ? (string)$val->id : '';
        }
        if (is_array($val)) {
            $v = $val['id'] ?? '';
            return is_scalar($v) ? (string)$v : '';
        }
        return '';
    }

    



    public static function getDefaultModelYandexRaw(): object
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_MODEL_YANDEX', (object)[]);
        return is_object($val) ? $val : (object)(is_array($val) ? $val : []);
    }

    



    public static function getDefaultModelOpenaiCompatible(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_MODEL_OPENAI_COMPATIBLE', '');
        return is_scalar($val) ? (string)$val : '';
    }

    



    public static function isReasoningEnabled(): bool
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_REASONING_ENABLED', false);
        return is_scalar($val) ? (bool)$val : false;
    }

    




    public static function getReasoningEffort(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_REASONING_EFFORT', '');
        return is_scalar($val) ? (string)$val : '';
    }

    



    public static function getReasoningMaxTokens(): int
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_REASONING_MAX_TOKENS', 0);
        return is_scalar($val) ? (int)$val : 0;
    }

    



    public static function isReasoningExclude(): bool
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_REASONING_EXCLUDE', false);
        return is_scalar($val) ? (bool)$val : false;
    }

    



    public static function getDefaultImageModelPolza(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_IMAGE_MODEL_POLZA', (object)[]);
        if (is_object($val)) {
            return isset($val->id) ? (string)$val->id : '';
        }
        if (is_array($val)) {
            $v = $val['id'] ?? '';
            return is_scalar($v) ? (string)$v : '';
        }
        return '';
    }

    



    public static function getDefaultImageModelPolzaRaw(): object
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_IMAGE_MODEL_POLZA', (object)[]);
        return is_object($val) ? $val : (object)(is_array($val) ? $val : []);
    }

    



    public static function getDefaultImageModelOpenrouter(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_IMAGE_MODEL_OPENROUTER', (object)[]);
        if (is_object($val)) {
            return isset($val->id) ? (string)$val->id : '';
        }
        if (is_array($val)) {
            $v = $val['id'] ?? '';
            return is_scalar($v) ? (string)$v : '';
        }
        return '';
    }

    



    public static function getDefaultImageModelOpenrouterRaw(): object
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_IMAGE_MODEL_OPENROUTER', (object)[]);
        return is_object($val) ? $val : (object)(is_array($val) ? $val : []);
    }

    



    public static function getDefaultImageModelYandex(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_IMAGE_MODEL_YANDEX', (object)[]);
        if (is_object($val)) {
            return isset($val->id) ? (string)$val->id : '';
        }
        if (is_array($val)) {
            $v = $val['id'] ?? '';
            return is_scalar($v) ? (string)$v : '';
        }
        return '';
    }

    



    public static function getDefaultImageModelYandexRaw(): object
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_IMAGE_MODEL_YANDEX', (object)[]);
        return is_object($val) ? $val : (object)(is_array($val) ? $val : []);
    }

    



    public static function getDefaultImageModelGigachat(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_IMAGE_MODEL_GIGACHAT', (object)[]);
        if (is_object($val)) {
            return isset($val->id) ? (string)$val->id : '';
        }
        if (is_array($val)) {
            $v = $val['id'] ?? '';
            return is_scalar($v) ? (string)$v : '';
        }
        return '';
    }

    



    public static function getDefaultImageModelGigachatRaw(): object
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_IMAGE_MODEL_GIGACHAT', (object)[]);
        return is_object($val) ? $val : (object)(is_array($val) ? $val : []);
    }

    



    public static function getDefaultImageModelOpenaiCompatible(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFAULT_IMAGE_MODEL_OPENAI_COMPATIBLE', '');
        return is_scalar($val) ? (string)$val : '';
    }

    



    public static function getImageSnapshotLimit(): int
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_IMAGE_SNAPSHOT_LIMIT', 5);
        return is_scalar($val) ? (int)$val : 5;
    }

    



    public static function getEntityType(): string
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_ENTITY_TYPE', (object)[]);
        if (is_object($val)) {
            return isset($val->id) ? (string)$val->id : '';
        }
        if (is_array($val)) {
            $v = $val['id'] ?? '';
            return is_scalar($v) ? (string)$v : '';
        }
        return '';
    }

    



    public static function getEntityTypeRaw(): object
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_ENTITY_TYPE', (object)[]);
        return is_object($val) ? $val : (object)(is_array($val) ? $val : []);
    }

    



    public static function getSourceEntityId(): int
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_SOURCE_ENTITY_ID', (object)[]);
        if (is_object($val)) {
            return isset($val->id) ? (int)$val->id : 0;
        }
        if (is_array($val)) {
            $v = $val['id'] ?? 0;
            return is_numeric($v) ? (int)$v : 0;
        }
        return 0;
    }

    



    public static function getSourceEntityIdRaw(): object
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_SOURCE_ENTITY_ID', (object)[]);
        return is_object($val) ? $val : (object)(is_array($val) ? $val : []);
    }

    




    public static function getFilterFieldsBx(): array
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_FILTER_FIELDS_BX', []);
        return is_array($val) ? $val : [];
    }

    




    public static function getSectionIds(): array
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_SECTION_IDS', []);
        if (is_array($val)) {
            return array_values($val);
        }
        if (is_string($val) && $val !== '') {
            $decoded = json_decode($val, true);
            return is_array($decoded) ? array_values($decoded) : [];
        }
        return [];
    }

    



    public static function isCatchCreate(): bool
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_CATCH_CREATE', false);
        return is_scalar($val) ? (bool)$val : false;
    }

    



    public static function isCatchUpdate(): bool
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_CATCH_UPDATE', false);
        return is_scalar($val) ? (bool)$val : false;
    }

    



    public static function getTickBudget(): int
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_TICK_BUDGET', 15);
        return is_scalar($val) ? (int)$val : 15;
    }

    



    public static function getDeferredMaxWaitHours(): int
    {
        $val = SettingsState::getInstance()->getValue('GENERAL_DEFERRED_MAX_WAIT_HOURS', 24);
        return is_scalar($val) ? (int)$val : 24;
    }
}
