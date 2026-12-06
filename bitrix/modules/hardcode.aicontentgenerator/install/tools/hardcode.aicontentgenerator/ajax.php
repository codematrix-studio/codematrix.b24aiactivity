<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Loader;
use Hardcode\AiContentGenerator\Access\Permission;
use Hardcode\AiContentGenerator\Controller\AdminApi;
use Hardcode\AiContentGenerator\License\ModuleLicense;

require_once Loader::getLocal('modules/hardcode.aicontentgenerator/lib/entry_bootstrap.php');

header('Content-Type: application/json; charset=UTF-8');

$moduleStatus = ModuleLicense::includeShareware();
if ($moduleStatus === Loader::MODULE_NOT_FOUND) {
    echo json_encode(['success' => false, 'error' => 'Модуль не установлен'], JSON_UNESCAPED_UNICODE);
    return;
}

global $USER;

if (!$USER->IsAuthorized()) {
    echo json_encode(['success' => false, 'error' => 'Требуется авторизация'], JSON_UNESCAPED_UNICODE);
    return;
}

if (!Permission::canAccessModule()) {
    echo json_encode(['success' => false, 'error' => 'Доступ к модулю запрещён'], JSON_UNESCAPED_UNICODE);
    return;
}

if ($moduleStatus === Loader::MODULE_DEMO_EXPIRED) {
    $action = (string)($_REQUEST['action'] ?? '');
    if ($action !== 'system.status') {
        echo json_encode(['success' => false, 'error' => ModuleLicense::getExpiredMessage()], JSON_UNESCAPED_UNICODE);
        return;
    }

    echo json_encode(
        ['success' => true, 'data' => ModuleLicense::getExpiredSystemStatus()],
        JSON_UNESCAPED_UNICODE
    );
    return;
}

if ($moduleStatus === Loader::MODULE_DEMO && ModuleLicense::isDemoProductLimitReached()) {
    $action = (string)($_REQUEST['action'] ?? '');
    if ($action !== 'system.status') {
        echo json_encode(['success' => false, 'error' => ModuleLicense::getDemoProductLimitMessage()], JSON_UNESCAPED_UNICODE);
        return;
    }
}

AdminApi::handle();
