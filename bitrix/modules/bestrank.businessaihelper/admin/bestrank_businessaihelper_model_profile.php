<?php

use Bitrix\Main;
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';

/** @global CAdminPage $adminPage */
global $adminPage;
$adminPage->hideTitle();

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

global $APPLICATION;
$request = Main\Context::getCurrent()->getRequest();

$profileId = $request->get('ID');
$pathTo = [
    'LIST' => \Bestrank\BusinessAiHelper\ModelProfile\Grid::getPath(),
    'DETAIL' => \Bestrank\BusinessAiHelper\ModelProfile\UiForm::getPath().'?ID=#MODEL_PROFILE_ID#',
];
$backUrl = '/bitrix/admin/bestrank_businessaihelper_model_profile.php?lang=' . LANGUAGE_ID;

if (!is_null($profileId)) {
    $APPLICATION->IncludeComponent(
        'bitrix:ui.sidepanel.wrapper',
        '',
        [
            'POPUP_COMPONENT_NAME' => 'bestrank:businessaihelper.modelprofile.detail',
            'POPUP_COMPONENT_TEMPLATE_NAME' => '',
            'POPUP_COMPONENT_PARAMS' => [
                'ID' => $profileId,
                'PATH_TO' => $pathTo,
                'PROVIDER' => (string)$request->get('PROVIDER'),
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
        'bestrank:businessaihelper.modelprofile.list',
        '',
        [
            'PATH_TO' => $pathTo,
            'BACK_URL' => $backUrl,
        ]
    );
}

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
