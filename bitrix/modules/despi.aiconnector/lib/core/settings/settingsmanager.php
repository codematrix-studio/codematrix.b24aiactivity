<?php


namespace Despi\Aiconnector\Core\Settings;

use Despi\Aiconnector\Core\Settings\Core\SettingsService;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Core\Settings\Core\SettingsTypes;

class SettingsManager
{
    
    private static array $instances = [];
    private SettingsService $service;
    private ?int $profileId = null;

    private function __construct(?int $profileId = null, ?SettingsService $service = null)
    {
        $this->profileId = $profileId;
        $this->service = $service ?? new SettingsService();
    }

    private function __clone() {}

    public static function getInstance(?int $profileId = null, ?SettingsService $service = null): self
    {
        if ($profileId === null) {
            $profileId = ProfileManager::getInstance()->getProfileId();
        }

        $cacheKey = "profile_{$profileId}";
        if (!isset(self::$instances[$cacheKey])) {
            self::$instances[$cacheKey] = new self($profileId, $service);
        }

        return self::$instances[$cacheKey];
    }

    private function getProfileId(): int
    {
        if ($this->profileId === null) {
            throw new \Bitrix\Main\ObjectNotFoundException('Profile is not set for this SettingsManager instance');
        }
        return $this->profileId;
    }

    public function setValue(string $code, mixed $value, SettingsTypes $type, bool $sensitive = false): bool
    {
        $profileId = $this->getProfileId();
        return $this->service->setSettingValue($profileId, $code, $value, $type, $sensitive);
    }

    public function getValue(string $code, mixed $default = null): mixed
    {
        $profileId = $this->getProfileId();
        return $this->service->getSettingValue($profileId, $code, $default);
    }

    public function clearAll(): bool
    {
        $profileId = $this->getProfileId();
        return $this->service->clearProfileSettings($profileId);
    }

    public function copyFromProfile(int $sourceProfileId): int
    {
        $targetProfileId = $this->getProfileId();
        return $this->service->copyProfileSettings($sourceProfileId, $targetProfileId);
    }

}