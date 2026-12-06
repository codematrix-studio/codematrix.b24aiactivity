<?php



namespace Despi\Aiconnector\AdminApp\System;

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Despi\Aiconnector\Core\Profiles\ProfileManager;
use Despi\Aiconnector\Core\Services\Files\ModuleFilesService;
use Despi\Aiconnector\Core\Services\Module\ConfigService;
use Despi\Aiconnector\Core\Settings\Core\SettingsService;
use Despi\Aiconnector\Orm\Install\CoreSeeds;
use Despi\Aiconnector\Orm\Install\CoreTables;
use Despi\Aiconnector\Orm\Install\MainSeeds;
use Despi\Aiconnector\Orm\Install\MainTables;

class SystemActions
{
    private const OPTION_MODULE_INITIALIZED = 'module_initialized';

    private const OPTION_INSTALL_ID = 'install_id';

    public const ACTION_MAP = [
        'getMethodMapping' => [
            'params' => []
        ],
        'getLicenseData' => [
            'params' => [
                'nonce' => 'string',
            ]
        ],
        'getDemoState' => [
            'params' => []
        ],
        'getModuleInfo' => [
            'params' => []
        ],
        'installDb' => [
            'params' => []
        ],
        'reinstallDb' => [
            'params' => []
        ],
        'uninstallDb' => [
            'params' => []
        ],
        'initializeModule' => [
            'params' => []
        ],
        'getOrmTablesStats' => [
            'params' => [
                'profileId' => 'int',
            ]
        ],
    ];

    


    public function getModuleInfo(): array
    {
        $moduleFilesService = ModuleFilesService::getInstance();
        $moduleDir = $moduleFilesService->getModuleDir();
        $versionFile = $moduleDir . '/install/version.php';

        
        $arModuleVersion = [];
        if (file_exists($versionFile)) {
            include $versionFile;
        }

        $version = $arModuleVersion['VERSION'] ?? 'unknown';

        
        
        Loc::loadMessages($moduleDir . '/install/index.php');

        return [
            'name' => (string) Loc::getMessage('despi.aiconnector_MODULE_NAME'),
            'description' => (string) Loc::getMessage('despi.aiconnector_MODULE_DESC'),
            'version' => $version,
            'initialized' => $this->isModuleInitialized(),
            'tablesInstalled' => CoreTables::installedCount() + MainTables::installedCount(),
            'tablesTotal' => CoreTables::totalCount() + MainTables::totalCount(),
        ];
    }

    













    public function getLicenseData(string $nonce): array
    {
        return [
            'licenseData' => \CDespiAiconnector::getLicenseData($nonce)
        ];
    }

    










    public function getDemoState(): array
    {
        $state = Loader::includeSharewareModule(\CDespiAiconnector::MODULE_ID);

        return [
            'isDemo' => $state === Loader::MODULE_DEMO || $state === Loader::MODULE_DEMO_EXPIRED,
            'isExpired' => $state === Loader::MODULE_DEMO_EXPIRED,
        ];
    }

    




    public function installDb(): array
    {
        CoreTables::install();
        MainTables::install();
        CoreSeeds::seedDefaults();
        MainSeeds::seedDefaults();
        SettingsService::resetCache();

        return [
            'success' => true,
            'coreInstalled' => CoreTables::isInstalled(),
            'mainInstalled' => MainTables::isInstalled(),
        ];
    }

    




    public function reinstallDb(): array
    {
        MainTables::uninstall();
        CoreTables::uninstall();
        CoreTables::install();
        MainTables::install();
        CoreSeeds::seedDefaults();
        MainSeeds::seedDefaults();
        
        SettingsService::resetCache();

        return [
            'success' => true,
            'coreInstalled' => CoreTables::isInstalled(),
            'mainInstalled' => MainTables::isInstalled(),
        ];
    }

    




    public function uninstallDb(): array
    {
        MainTables::uninstall();
        CoreTables::uninstall();
        SettingsService::resetCache();

        return ['success' => true];
    }

    









    public function initializeModule(): array
    {
        ConfigService::setOption(self::OPTION_MODULE_INITIALIZED, 'Y');

        $installId = ConfigService::getOption(self::OPTION_INSTALL_ID);
        if ($installId === '') {
            $installId = $this->generateInstallId();
            ConfigService::setOption(self::OPTION_INSTALL_ID, $installId);
        }

        return [
            'success' => true,
            'initialized' => $this->isModuleInitialized(),
            'install_id' => $installId,
        ];
    }

    





    public function getOrmTablesStats(): array
    {
        return [
            'success' => true,
            'tables' => OrmTablesStats::collect(ProfileManager::getInstance()->getProfileId()),
        ];
    }

    


    private function isModuleInitialized(): bool
    {
        return ConfigService::checkFeature(self::OPTION_MODULE_INITIALIZED);
    }

    


    private function generateInstallId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
