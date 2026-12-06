<?php



define('NO_KEEP_STATISTIC', true);

define('NO_AGENT_STATISTIC', true);

define('DisableEventsCheck', true);



require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';



use Bitrix\Main\Loader;

use Hardcode\AiContentGenerator\Access\Permission;



header('Content-Type: application/javascript; charset=UTF-8');

header('Cache-Control: no-store, no-cache, must-revalidate');



global $USER;



$moduleId = 'hardcode.aicontentgenerator';

$isAuthorized = $USER instanceof CUser && $USER->IsAuthorized();

$config = [

    'ajaxUrl' => '/bitrix/tools/' . $moduleId . '/ajax.php',

    'sessid' => $isAuthorized ? bitrix_sessid() : '',

    'moduleMode' => false,

    'isBitrixAdmin' => false,

    'serverTimezone' => date_default_timezone_get() ?: 'UTC',

];



if (Loader::includeModule('main') && \Bitrix\Main\ModuleManager::isModuleInstalled($moduleId)) {

    $config['moduleMode'] = true;

    $moduleRoot = $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/' . $moduleId;

    $licenseFile = $moduleRoot . '/lib/License/ModuleLicense.php';

    if (is_file($licenseFile)) {

        $entryBootstrap = $moduleRoot . '/lib/entry_bootstrap.php';

        if (is_file($entryBootstrap)) {

            require_once $entryBootstrap;

        } else {

            $autoload = $moduleRoot . '/lib/autoload.php';

            if (is_file($autoload)) {

                require_once $autoload;

            }

        }

        \Hardcode\AiContentGenerator\License\ModuleLicense::clearMarketplaceLicenseCache();

        $config['shareware'] = \Hardcode\AiContentGenerator\License\ModuleLicense::getSharewareInfo();

    }

    Loader::includeModule($moduleId);

    if ($isAuthorized) {
        $config['isBitrixAdmin'] = Permission::isBitrixAdmin();
    }

    $versionFile = $moduleRoot . '/install/version.php';

    if (is_file($versionFile)) {

        $arModuleVersion = [];

        include $versionFile;

        $config['moduleVersion'] = (string)($arModuleVersion['VERSION'] ?? '');

    }

}



echo 'window.HCAIG_CONFIG = ' . json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';';

