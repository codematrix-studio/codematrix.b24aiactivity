<?php
/**
 * @var $component \BusinessAiHelperHistorytGrid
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
        if (!BX.Reflection.getClass('BX.BusinessAiHelper.Component.HistoryGrid.Instance')) {
            BX.BusinessAiHelper.Component.HistoryGrid.Instance = new BX.BusinessAiHelper.Component.HistoryGrid({
                gridId: '<?=CUtil::JSEscape($arResult['GRID_PARAMS']['GRID_ID'])?>',
                listUrl: '<?=CUtil::JSEscape($arResult['LIST_URL'])?>',
                detailUrl: '<?=CUtil::JSEscape($arResult['DETAIL_URL'])?>',
                sliderOptions: <?=Main\Web\Json::encode($arResult['SLIDER_OPTIONS']);?>
            });
        }
    });
</script>
