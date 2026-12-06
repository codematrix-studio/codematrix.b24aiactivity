<?php
/**
 * @var $component \BusinessAiHelperPromptDetail
 * @var $this \CBitrixComponentTemplate
 * @var \CMain $APPLICATION
 * @var array $arParams
 * @var array $arResult
 */

if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main;
use Bitrix\Main\Localization\Loc;

Main\UI\Extension::load([
    'ui.entity-editor',
    'ui.buttons',
    'ui.alerts',
    'ui.viewer'
]);

global $APPLICATION;
$entityTypeName = 'prompt';
$guid = $entityTypeName . "_" . $arResult['ENTITY_ID'];
$containerId = "{$guid}_container";
$tabContainerId = "{$guid}_tabs";

if (!empty($arResult['ERROR_MESSAGES']) && is_array($arResult['ERROR_MESSAGES'])) {
    $APPLICATION->IncludeComponent(
        'bitrix:ui.info.error',
        '',
        [
            'TITLE' => $arResult['ERROR_MESSAGES'][0],
        ]
    );

    return;
} ?>


<div id="<?= htmlspecialcharsbx($containerId) ?>" class="crm-entity-wrap"><?php
    //region mainTab info
    ob_start();

    if ($arResult['ID'] > 0) {
        $APPLICATION->SetTitle($arResult['TITLE']);
    } else {
        $APPLICATION->SetTitle(Loc::getMessage('BR_BAH_TITLE'));
    }


    \Bitrix\UI\Toolbar\Facade\Toolbar::deleteFavoriteStar();

    $entityEditorControllerFactory = 'BX.UI.EntityEditorControllerFactory';

    $componentParams = [
        'GUID' => 'BR_BUSINESS_AI_HELPER_PROMPT_DETAIL',
        'INITIAL_MODE' => $arResult['INITIAL_MODE'],
        'ENTITY_ID' => $arResult['ENTITY_ID'],
        'ENTITY_TYPE_NAME' => 'prompt',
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
            'ACTION_NAME' => $arResult['ACTION'],
            'RELOAD_ACTION_NAME' => 'reload',
            'RELOAD_FORM_DATA' => [
                'test' => 21
            ],
            'SIGNED_PARAMETERS' => $component->getSignedParameters(),
        ],
        'SERVICE_URL' => '/local/components/bestrank/businessaihelper.prompt.detail/ajax.php?' . bitrix_sessid_get(),
    ];
    ?>
    <script>
        BX.message(<?= Main\Web\Json::encode(Loc::loadLanguageFile(__FILE__)) ?>);
        let restrictParams = <?= \CUtil::PhpToJSObject($arResult['RESTRICTIONS']) ?>;

        BX.BusinessAiHelper.Component.PromptDetail.registerControllerFactory('<?= \CUtil::JSEscape($entityEditorControllerFactory) ?>');
        BX.addCustomEvent('BX.UI.EntityEditor:onControlChange', (editor, item) => {
            BX.BusinessAiHelper.Component.PromptDetail.changeTemperatureInput(item);
        });
    </script>
    <? if ($arResult['ACTION'] == 'copy') { ?>
        <script>
            BX.addCustomEvent('BX.UI.EntityEditor:onInit', (editor) => {
                BX.BusinessAiHelper.Component.PromptDetail.crmMarkAsChanged(editor);
            });
        </script>
    <? } ?>
    <?php
    $APPLICATION->IncludeComponent(
        'bitrix:ui.form',
        '.default',
        $componentParams,
        $component
    );

    $mainTabHTML = ob_get_clean();

    $tabMenuContainerId = 'prompt_detail';

    $menuTabs = array_map(function ($tab) use ($guid) {
        $locked = false;
        if (isset($tab['tariffLock']) && is_string($tab['tariffLock']) && $tab['tariffLock'] !== '') {
            $onClickValue = $tab['tariffLock'];
            $locked = true;
        } else {
            $onClickValue = "BX.onCustomEvent('" . htmlspecialcharsbx(CUtil::JSEscape($guid . "_click_" . $tab['id'])) . "');";
        }
        $result = [
            'TEXT' => $tab['name'],
            'ID' => $tab['id'],
            'ON_CLICK' => $onClickValue,
            'IS_ACTIVE' => isset($tab['active']) && $tab['active'],
            'IS_PASSIVE' => isset($tab['enabled']) && !$tab['enabled'],
            'IS_LOCKED' => $locked,
        ];

        if (!empty($tab['url'])) {
            $result['URL'] = (string)$tab['url'];
            unset($result['ON_CLICK']);
        }

        return $result;
    }, $arResult['TABS']);

    $mode = false;

    // in case ui module is of the required version
    $results = $APPLICATION->IncludeComponent(
        "bitrix:main.interface.buttons",
        "",
        [
            "ID" => $tabMenuContainerId,
            "ITEMS" => $menuTabs,
            "DISABLE_SETTINGS" => true,
            "EDIT_MODE" => $mode,
            "THEME" => 'flat-adaptive',
        ]
    );
    ?>
    <div id="<?= htmlspecialcharsbx($tabContainerId) ?>" style="position: relative;"><?php
        foreach ($arResult['TABS'] as $tab) {
            $tabID = $tab['id'];
            $className = "crm-entity-section crm-entity-section-info";
            $styleString = '';
            if ($tab['active'] !== true) {
                $className .= " crm-entity-section-tab-content-hide crm-entity-section-above-overlay";
                $styleString = 'style="display: none;"';
            }
            if ($tabID !== 'main') {
                ?>
                <div data-tab-id="<?= htmlspecialcharsbx($tabID) ?>" class="<?= $className ?>" <?= $styleString ?>><?php
                if (isset($tab['html'])) {
                    echo $tab['html'];
                }
                ?></div><?php
                continue;
            }
            ?>
        <div data-tab-id="<?= htmlspecialcharsbx($tabID) ?>" class="<?= $className ?>" <?= $styleString ?>>
            <div class="crm-entity-card-container"><?= $mainTabHTML ?></div>
            <div style="clear: both;"></div>
            </div><?php
        }
        ?>

        <script>
            <?php if (!empty($arResult['TABS']) && count($arResult['TABS']) > 1) :?>
            BX.ready(function () {
                BX.Crm.PromptUsesTabManager.create(
                    "<?=CUtil::JSEscape($guid)?>",
                    {
                        container: BX("<?=CUtil::JSEscape($tabContainerId)?>"),
                        menuId: "<?=CUtil::JSEscape($tabMenuContainerId)?>",
                        data: <?=CUtil::PhpToJSObject($arResult['TABS'])?>,
                    }
                );
            });
            <?php endif;?>
        </script>
    </div>
