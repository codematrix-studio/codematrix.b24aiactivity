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
$pathTo = [
    'LIST' => '/bitrix/admin/bestrank_businessaihelper_prompt.php',
    'DETAIL' => '/bitrix/admin/bestrank_businessaihelper_prompt.php?ID=#PROMPT_ID#',
];
$backUrl = '/bitrix/admin/bestrank_businessaihelper_prompt.php?lang=' . LANGUAGE_ID;
$editable = true;

if (!is_null($itemId)) {
    $APPLICATION->IncludeComponent(
        'bitrix:ui.sidepanel.wrapper',
        '',
        [
            'POPUP_COMPONENT_NAME' => 'bestrank:businessaihelper.prompt.detail',
            'POPUP_COMPONENT_TEMPLATE_NAME' => '',
            'POPUP_COMPONENT_PARAMS' => [
                'ID' => $itemId,
                'PATH_TO' => $pathTo,
                'EDITABLE' => $editable,
                'COPY_MODE' => $request->get('COPY_MODE'),
                'MODEL_ID' => (int)$request->get('MODEL_ID'),
            ],
            'USE_BACKGROUND_CONTENT' => false,
//            'USE_UI_TOOLBAR' => 'Y',
            'USE_UI_TOOLBAR' => true,
            'USE_TOP_MENU' => false,
            'USE_PADDING' => false,
            'PAGE_MODE' => false,
            'RELOAD_GRID_AFTER_SAVE' => true,
//            'CLOSE_AFTER_SAVE' => true,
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
        'bestrank:businessaihelper.prompt.list',
        '',
        [
            'PATH_TO' => $pathTo,
            'BACK_URL' => $backUrl,
            'EDITABLE' => $editable,
        ]
    );
}



require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
