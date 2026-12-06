<?php
/**
 * @var $component \BusinessAiHelperModelProfileDetail
 * @var $this \CBitrixComponentTemplate
 * @var \CMain $APPLICATION
 * @var array $arParams
 * @var array $arResult
 */

if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) {
    die();
}
use Bitrix\Main;
use Bitrix\UI;
use Bitrix\Main\Localization\Loc;

Main\UI\Extension::load([
    'ui.entity-editor',
    'ui.dialogs.messagebox',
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

if ($arResult['ID'] > 0)
{
    $APPLICATION->SetTitle($arResult['TITLE']);
}
else
{
    $APPLICATION->SetTitle(Loc::getMessage('BR_BAH_TITLE'));
}


\Bitrix\UI\Toolbar\Facade\Toolbar::deleteFavoriteStar();

$entityEditorControllerFactory = 'BX.UI.EntityEditorControllerFactory';

$componentParams = [
    'GUID' => 'BR_BUSINESS_AI_HELPER_ADMIN_DETAIL',
    'INITIAL_MODE' => $arResult['INITIAL_MODE'],
    'ENTITY_ID' => $arResult['ENTITY_ID'],
    'ENTITY_TYPE_NAME' => 'llm_model',
    'ENTITY_FIELDS' => $arResult['ENTITY_FIELDS'],
    'ENTITY_CONFIG' => $arResult['ENTITY_CONFIG'],
    'ENTITY_DATA' => $arResult['ENTITY_DATA'],
    'ENTITY_CONTROLLERS' => $arResult['ENTITY_CONTROLLERS'],
    'ENABLE_PAGE_TITLE_CONTROLS' => true,
    'ENABLE_COMMON_CONFIGURATION_UPDATE' => true,
    'ENABLE_PERSONAL_CONFIGURATION_UPDATE' => true,
    'ENABLE_SECTION_DRAG_DROP' => false,
    'ENABLE_CONFIG_CONTROL' => false,
    'ENABLE_FIELD_DRAG_DROP' => false,
    'ENABLE_FIELDS_CONTEXT_MENU' => false,
    'COMPONENT_AJAX_DATA' => [
        'COMPONENT_NAME' => $component->getName(),
        'ACTION_NAME' => 'save',
        'SIGNED_PARAMETERS' => $component->getSignedParameters(),
    ],
    'SERVICE_URL' => '/local/components/bestrank/businessaihelper.modelprofile.detail/ajax.php?' . bitrix_sessid_get(),
];
?>
    <script>
        BX.BusinessAiHelper.Component.ModelProfileDetail.registerControllerFactory('<?= \CUtil::JSEscape($entityEditorControllerFactory) ?>');
    </script>
<?php
$APPLICATION->IncludeComponent(
    'bitrix:ui.form',
    '.default',
    $componentParams,
    $component
);
?>