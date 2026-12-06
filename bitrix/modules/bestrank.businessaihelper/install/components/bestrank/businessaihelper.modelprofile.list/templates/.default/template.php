<?php
/**
 * @var $component \BusinessAiHelperModelProfileList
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

global $APPLICATION;
$APPLICATION->SetTitle(Loc::getMessage('BR_BAH_TITLE'));

\Bitrix\UI\Toolbar\Facade\Toolbar::deleteFavoriteStar();

Main\UI\Extension::load([
    'ui.dialogs.messagebox',
]);

$APPLICATION->IncludeComponent(
    "bitrix:main.ui.grid",
    "",
    $arResult['GRID_PARAMS'],
);
?>
<script>
    BX.message(<?=Main\Web\Json::encode(Main\Localization\Loc::loadLanguageFile(__FILE__))?>);

    BX.ready(function () {
        if (!BX.Reflection.getClass('BX.BusinessAiHelper.Component.ModelProfileList.Instance')) {
            BX.BusinessAiHelper.Component.ModelProfileList.Instance = new BX.BusinessAiHelper.Component.ModelProfileList({
                gridId: '<?=CUtil::JSEscape($arResult['GRID_PARAMS']['GRID_ID'])?>',
                listUrl: '<?=CUtil::JSEscape($arResult['LIST_URL'])?>',
                detailUrl: '<?=CUtil::JSEscape($arResult['DETAIL_URL'])?>',
                sliderOptions: <?=Main\Web\Json::encode($arResult['SLIDER_OPTIONS'])?>,
                userData:<?=Main\Web\Json::encode($arResult['USER_DATA'])?>
            });
        }
        window.addEventListener('b24:form:init', (event) => {
            let form = event.detail.object;
            const formId = form?.identification?.id;
            if ((formId == 450 || formId == 456)) {
                const fields = form?.pager?.pages?.[0]?.fields;
                if (Array.isArray(fields)) {
                    BX.BusinessAiHelper.Component.ModelProfileList.Instance.tryFillForm(form, formId);
                }
            }
    });
        BX.BusinessAiHelper.Component.ModelProfileList.Instance.addFormButtons();
    });
</script>
