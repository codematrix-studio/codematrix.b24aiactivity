<?php

use Bitrix\Main;
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

/** @global CAdminPage $adminPage */
global $adminPage;
$adminPage->hideTitle();

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

global $APPLICATION;
$request = Main\Context::getCurrent()->getRequest();

$itemId = $request->get('ID');
$backUrl = '/bitrix/admin/bestrank_businessaihelper_history.php?lang=' . LANGUAGE_ID;
$editable = true;

if (!is_null($itemId)) {
    $APPLICATION->IncludeComponent(
        'bitrix:ui.sidepanel.wrapper',
        '',
        [
            'POPUP_COMPONENT_NAME' => 'bestrank:businessaihelper.history.detail',
            'POPUP_COMPONENT_TEMPLATE_NAME' => '',
            'POPUP_COMPONENT_PARAMS' => [
                'ID' => $itemId,
            ],
            'USE_BACKGROUND_CONTENT' => false,
            'USE_UI_TOOLBAR' => 'Y',
            'USE_TOP_MENU' => false,
            'USE_PADDING' => false,
            'PAGE_MODE' => false,
            'RELOAD_GRID_AFTER_SAVE' => true,
            'CLOSE_AFTER_SAVE' => true,
            'PAGE_MODE_OFF_BACK_URL' => $backUrl,
        ]
    );
} else {
    $APPLICATION->IncludeComponent(
        'bitrix:ui.toolbar',
        'admin',
        []
    );

    $APPLICATION->IncludeComponent(
        'bestrank:businessaihelper.history.list',
        '',
        [
            'BACK_URL' => $backUrl,
            'EDITABLE' => $editable,
        ]
    );
}



require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
