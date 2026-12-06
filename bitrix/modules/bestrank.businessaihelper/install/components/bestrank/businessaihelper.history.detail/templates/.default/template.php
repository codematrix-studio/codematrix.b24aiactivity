<?php
/**
 * @var $component \BusinessAiHelperHistoryDetail
 * @var $this \CBitrixComponentTemplate
 * @var \CMain $APPLICATION
 * @var array $arParams
 * @var array $arResult
 */

if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main;

Main\UI\Extension::load([
    'ui.entity-editor',
    'ui.buttons'
]);
global $APPLICATION;

if (!empty($arResult['ERROR_MESSAGES']) && is_array($arResult['ERROR_MESSAGES']))
{
    $APPLICATION->IncludeComponent(
        'bitrix:ui.info.error',
        '',
        [
            'TITLE' => $arResult['ERROR_MESSAGES'][0],
        ]
    );

    return;
}

$APPLICATION->SetTitle($arResult['TITLE']);
\Bitrix\UI\Toolbar\Facade\Toolbar::deleteFavoriteStar();
$componentParams = [
    'GUID' => 'BR_BUSINESS_AI_HELPER_HISTORY_DETAIL',
    'INITIAL_MODE' => $arResult['INITIAL_MODE'],
    'ENTITY_ID' => $arResult['ENTITY_ID'],
    'ENTITY_TYPE_NAME' => 'prompt',
    'ENTITY_FIELDS' => $arResult['ENTITY_FIELDS'],
    'ENTITY_CONFIG' => $arResult['ENTITY_CONFIG'],
    'ENTITY_DATA' => $arResult['ENTITY_DATA'],
    'ENABLE_PAGE_TITLE_CONTROLS' => true,
    'ENABLE_COMMON_CONFIGURATION_UPDATE' => true,
    'ENABLE_PERSONAL_CONFIGURATION_UPDATE' => true,
    'ENABLE_SECTION_DRAG_DROP' => false,
    'ENABLE_CONFIG_CONTROL' => false,
    'ENABLE_FIELD_DRAG_DROP' => false,
    'ENABLE_FIELDS_CONTEXT_MENU' => false,
    'READ_ONLY' => true,
    'SERVICE_URL' => '/local/components/bestrank/businessaihelper.history.detail/class.php?' . bitrix_sessid_get(),
];
$APPLICATION->IncludeComponent(
    'bitrix:ui.form',
    '.default',
    $componentParams,
    $component
);
?>