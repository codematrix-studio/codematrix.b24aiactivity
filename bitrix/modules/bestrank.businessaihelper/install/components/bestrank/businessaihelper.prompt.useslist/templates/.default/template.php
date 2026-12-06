<?php
/**
 * @var $component \BusinessAiGelperAdminGrid
 * @var $this \CBitrixComponentTemplate
 * @var \CMain $APPLICATION
 * @var array $arParams
 * @var array $arResult
 */


global $APPLICATION;

CJSCore::Init([ 'ui.viewer' ]);
$APPLICATION->IncludeComponent(
    "bitrix:main.ui.grid",
    "",
    $arResult['GRID_PARAMS'],
);

?>
<script>

    if (!BX.Reflection.getClass('BX.BusinessAiHelper.Component.PromptUsesList.Instance')) {
        BX.BusinessAiHelper.Component.PromptUsesList.Instance = new BX.BusinessAiHelper.Component.PromptUsesList({
            gridId: '<?=CUtil::JSEscape($arResult['GRID_PARAMS']['GRID_ID'])?>',
            serviceUrl: '<?=CUtil::JSEscape($arParams['SERVICE_URL'])?>',
            promptId: <?=($arParams['PROMPT_ID']) ? CUtil::JSEscape($arParams['PROMPT_ID']) : "0";?>,
            modelId: <?=($arParams['MODEL_ID']) ? CUtil::JSEscape($arParams['MODEL_ID']) : "0";?>
        });
    }
</script>

