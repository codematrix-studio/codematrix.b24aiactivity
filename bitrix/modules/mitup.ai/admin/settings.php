<?
/**
 * Created by @aviseen
 * mitup.ru
 */

require_once($_SERVER['DOCUMENT_ROOT'] . "/bitrix/modules/main/include/prolog_admin_before.php");

use \Bitrix\Main\Loader;
use \Bitrix\Main\Localization\Loc;
use \Mitup\Ai\Helper\CModuleOptions;
use \Mitup\Ai\Helper\MitupHelper;
use \Mitup\Ai\CMitupAi;

Loc::LoadMessages(__FILE__);

$module_id = 'mitup.ai';

$POST_RIGHT = $APPLICATION->GetGroupRight($module_id);
if ($POST_RIGHT < "W") {
    $APPLICATION->AuthForm('');
}

$includeResult = Loader::includeSharewareModule($module_id);
if ($includeResult == MODULE_DEMO_EXPIRED) {
    require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_admin_after.php");
    echo CMitupAi::GetMessage();
    require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin.php");
    die();
}
if(!$includeResult)
{
    require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_admin_after.php");
    echo CMitupAi::GetMessage();
    require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin.php");
    die();
}


$APPLICATION->SetTitle(Loc::getMessage("MITUP_AI_TITLE"));

/* =========================================================== */

require($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin.php");

$arTabs = array(
   array(
      'DIV' => 'edit1',
      'TAB' => Loc::getMessage("MITUP_AI_TAB_TITLE"),
      'ICON' => '',
      'TITLE' => Loc::getMessage("MITUP_AI_TAB_TITLE"),
   )
);
$arGroups = array(
    'MITUP' => array(
        'TITLE' => Loc::getMessage("MITUP_AI_TAB_GROUP1_TITLE"),
        'TAB' => 0,
    ),
);

$arOptions = array(
    'LIMITE_MINUTE' => array(
        'GROUP' => 'MITUP',
        'TITLE' => Loc::getMessage("MITUP_AI_FIELD1_TITLE"),
        'TYPE' => 'CUSTOM',
        'VALUE' => '',
        'SORT' => '1',
        'REFRESH' => 'N',
    ),
    'LIMITE_DAY' => array(
        'GROUP' => 'MITUP',
        'TITLE' => Loc::getMessage("MITUP_AI_FIELD2_TITLE"),
        'TYPE' => 'CUSTOM',
        'VALUE' => '',
        'SORT' => '2',
        'REFRESH' => 'N',
    ),
    'MASS_LIMIT_ENABLED' => array(
        'GROUP' => 'MITUP',
        'TITLE' => Loc::getMessage("MITUP_AI_FIELD3_TITLE"),
        'TYPE' => 'CHECKBOX',
        'DEFAULT' => 'Y',
        'SORT' => '3',
        'REFRESH' => 'N',
    ),
    'API_KEY' => array(
        'GROUP' => 'MITUP',
        'TITLE' => Loc::getMessage("MITUP_AI_FIELD4_TITLE"),
        'TYPE' => 'STRING',
        'DEFAULT' => '',
        'SORT' => '4',
        'REFRESH' => 'N',
        'NOTES' => Loc::getMessage("MITUP_AI_FIELD4_NOTE"),
    ),
);
$showRightsTab = false;
/**
more https://dev.1c-bitrix.ru/community/webdev/user/104863/blog/5296/
*/
// Сначала сохраняем настройки (в т.ч. API_KEY), затем запрашиваем лимиты уже с актуальным ключом
$opt = new CModuleOptions($module_id, $arTabs, $arGroups, $arOptions, $showRightsTab);

$apiLimits = MitupHelper::getApiLimits();
$limitErrorHtml = '<div class="ui-alert ui-alert-warning">' . Loc::getMessage("MITUP_AI_LIMIT_ERROR") . '</div>';
$formatLimitHtml = static function ($value) use ($limitErrorHtml) {
    if (!isset($value)) {
        return $limitErrorHtml;
    }

    return '<div class="ui-info-block ui-info-block-info" style="margin: 10px 0;">
                <div class="ui-info-block-inner">
                    <div class="ui-info-block-content">
                        <div class="ui-info-block-text">
                            <strong>' . htmlspecialchars((string)$value) . '</strong>
                        </div>
                    </div>
                </div>
            </div>';
};
$opt->setCustomOptionValue('LIMITE_MINUTE', $formatLimitHtml($apiLimits['minute'] ?? null));
$opt->setCustomOptionValue('LIMITE_DAY', $formatLimitHtml($apiLimits['day'] ?? null));

$opt->ShowHTML();
require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/epilog_admin.php");?>
