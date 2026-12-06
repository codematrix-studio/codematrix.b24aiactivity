<?php



namespace Despi\Aiconnector\Main\Image;

use Despi\Aiconnector\Main\Enum\ProviderType;
use Despi\Aiconnector\Main\Settings\Map\GeneralSettings;

final class ImageSettings
{
    
    public const DEFAULT_SNAPSHOT_LIMIT = 5;
    public const SNAPSHOT_LIMIT_MIN = 1;
    public const SNAPSHOT_LIMIT_MAX = 20;

    






    public static function getDefaultImageModel(ProviderType $type): string
    {
        return match ($type) {
            ProviderType::Polza => trim(GeneralSettings::getDefaultImageModelPolza()),
            ProviderType::OpenRouter => trim(GeneralSettings::getDefaultImageModelOpenrouter()),
            ProviderType::Yandex => trim(GeneralSettings::getDefaultImageModelYandex()),
            ProviderType::GigaChat => trim(GeneralSettings::getDefaultImageModelGigachat()),
            ProviderType::OpenAICompatible => trim(GeneralSettings::getDefaultImageModelOpenaiCompatible()),
            default => '',
        };
    }

    







    public static function getSnapshotLimit(): int
    {
        return self::clamp(GeneralSettings::getImageSnapshotLimit(), self::SNAPSHOT_LIMIT_MIN, self::SNAPSHOT_LIMIT_MAX);
    }

    private static function clamp(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }
}
