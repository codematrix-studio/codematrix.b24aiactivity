<?php



namespace Despi\Aiconnector\AdminApp\System;

use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Main\Settings\Map\SensitiveSettings;
use Despi\Aiconnector\Main\Settings\SettingsState;

class SettingsActions
{
    public const ACTION_MAP = [
        'saveSettingsBatch' => [
            'params' => [
                'settingsValues' => 'array',
                'profileId' => 'int',
            ]
        ],
        'getSettingsBatch' => [
            'params' => [
                'codes' => 'array',
                'profileId' => 'int',
            ]
        ],
        'clearSettings' => [
            'params' => [
                'profileId' => 'int',
            ]
        ],
        'copySettingsFromProfile' => [
            'params' => [
                'sourceProfileId' => 'int',
                'profileId' => 'int',
            ]
        ],
    ];

    



    public function saveSettingsBatch(array $settingsValues): array
    {
        try {
            $settingsState = SettingsState::getInstance();

            foreach ($settingsValues as $code => $settingsData) {
                $value = $settingsData['value'];
                $type = $settingsData['type'];

                
                
                
                $isSensitive = SensitiveSettings::isSensitive($code);

                $settingsState->setValue($code, $value, $type, $isSensitive);
            }
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
        return ['success' => true];
    }

    


    public function clearSettings(): array
    {
        try {
            SettingsState::getInstance()->clearAll();
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
        return ['success' => true];
    }

    


    public function copySettingsFromProfile(int $sourceProfileId): array
    {
        try {
            $profileManager = ProfileManager::getInstance();
            if (!$profileManager->profileExists($sourceProfileId)) {
                throw new \Bitrix\Main\ObjectNotFoundException("Source profile with ID {$sourceProfileId} not found");
            }
            $currentProfileId = $profileManager->getProfileId();
            if ($sourceProfileId === $currentProfileId) {
                return ['success' => true, 'copied' => 0];
            }
            $copied = SettingsState::getInstance()->copyFromProfile($sourceProfileId);
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
        return ['success' => true, 'copied' => $copied];
    }

    



    public function getSettingsBatch(array $codes): array
    {
        $result = [];

        foreach ($codes as $code) {
            $result[$code] = SettingsState::getInstance()->getValue($code);
        }

        return [
            'success' => true,
            'settings' => $result
        ];
    }
}
