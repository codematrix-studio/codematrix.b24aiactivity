<?
/**
 * Created by @aviseen
 * mitup.ru
 */

use \Bitrix\Main\Loader;
use \Bitrix\Main\Localization\Loc;
use \Bitrix\Main\Config\Option;
use \Bitrix\Main\Application;

$module_id = "mitup.ai";

Loc::LoadMessages(Application::getDocumentRoot().BX_ROOT."/modules/main/options.php");
//Loc::LoadMessages(__FILE__);

$POST_RIGHT = $APPLICATION->GetGroupRight($module_id);
if ($POST_RIGHT < "W") {
    $APPLICATION->AuthForm('');
}

Loader::includeModule($module_id);
$request = \Bitrix\Main\HttpApplication::getInstance()->getContext()->getRequest();

// Open redirect protection (same as bitrix/modules/main/admin/settings.php)
// Пропускаем только локальный путь: без схемы, без protocol-relative ("//evil.example"),
// без обратных слешей (браузеры нормализуют "/\evil.example" в "//evil.example")
// и без управляющих символов/пробелов, которые ломают разбор URL.
$isLocalBackUrl = static function (string $url): bool {
    return $url !== ''
        && strpos($url, '/') === 0
        && strncmp($url, '//', 2) !== 0
        && strpos($url, '://') === false
        && strpos($url, '\\') === false
        && preg_match('/[\x00-\x20]/', $url) !== 1;
};

$backUrlSettings = (string)$request->get('back_url_settings');
if (!$isLocalBackUrl($backUrlSettings)) {
    $backUrlSettings = '';
}
$_REQUEST['back_url_settings'] = $backUrlSettings;

//more parameters show https://dev.1c-bitrix.ru/community/webdev/user/203730/blog/13249/
$aTabs = array(
    array(
        'DIV' => 'edit2',
        'TAB' => Loc::getMessage("MAIN_TAB_RIGHTS"),
        'ICON' => "",
        'TITLE' => Loc::getMessage("MAIN_TAB_TITLE_RIGHTS")
    ),
);
$tabControl = new CAdminTabControl('tabcontrol', $aTabs);
?>

<?
//save post from form
if($request->isPost() && mb_strlen($request['Update'].$request['Apply'].$request['RestoreDefaults'])>0 && $POST_RIGHT=="W" && check_bitrix_sessid())
{
    foreach ($aTabs as $aTab)
    {
        foreach (($aTab['OPTIONS'] ?? []) as $arOptions)
        {
            if(!is_array($arOptions))
                continue;

            if(!empty($arOptions['note']))
                continue;

            $optionName = $arOptions[0] ?? '';

            if ($optionName === '')
                continue;

            $optionValue = $request->getPost($optionName);
            Option::set($module_id, $optionName, is_array($optionValue) ? implode(',', $optionValue) : $optionValue);
        }
    }

    if (strlen((string)$request['RestoreDefaults']) > 0) {
        Option::delete($module_id);
    }

    $Update = $request['Update'].$request['Apply'];
    ob_start();
    require_once($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/admin/group_rights.php");
    ob_end_clean();

    if(mb_strlen($_REQUEST["back_url_settings"]) > 0)
    {
        if((mb_strlen((string)$request['Apply']) > 0) || (mb_strlen((string)$request['RestoreDefaults']) > 0))
            LocalRedirect($APPLICATION->GetCurPage()."?mid=".urlencode($module_id)."&lang=".urlencode(LANGUAGE_ID)."&back_url_settings=".urlencode($_REQUEST["back_url_settings"])."&".$tabControl->ActiveTabParam());
        else {
            $backUrl = (string)$_REQUEST["back_url_settings"];

            // check $backUrl for hack: только локальный путь (см. $isLocalBackUrl выше)
            if ($isLocalBackUrl($backUrl)) {
                LocalRedirect($backUrl);
            } else {
                LocalRedirect($APPLICATION->GetCurPage() . "?mid=" . urlencode($module_id) . "&lang=" . urlencode(LANGUAGE_ID) . "&" . $tabControl->ActiveTabParam());
            }
        }
    }
    else
    {
        LocalRedirect($APPLICATION->GetCurPage()."?mid=".urlencode($module_id)."&lang=".urlencode(LANGUAGE_ID)."&".$tabControl->ActiveTabParam());
    }
}
?>

<? $tabControl->Begin(); ?>
<form method="POST" action="<?echo $APPLICATION->GetCurPage()?>?mid=<?=urlencode($module_id)?>&amp;lang=<?=LANGUAGE_ID?>" name="mitup_ai_settings">
    <?
        $tabControl->BeginNextTab();
        require_once(Application::getDocumentRoot()."/bitrix/modules/main/admin/group_rights.php");
        $tabControl->Buttons();
    ?>
    <input <?if ($POST_RIGHT<"W") echo "disabled" ?> type="submit" name="Update" value="<?=Loc::getMessage('MAIN_SAVE')?>" title="<?=Loc::getMessage("MAIN_OPT_SAVE_TITLE")?>" class="adm-btn-save">
    <input <?if ($POST_RIGHT<"W") echo "disabled" ?> type="submit" name="Apply" value="<?=Loc::getMessage("MAIN_OPT_APPLY")?>" title="<?=Loc::getMessage("MAIN_OPT_APPLY_TITLE")?>">
    <? if (strlen($_REQUEST["back_url_settings"]) > 0): ?>
        <input type="button" name="Cancel" value="<?=Loc::getMessage("DELIGHT_LAZY_SETTINGS_CANCEL") ?>" title="<?=Loc::getMessage("DELIGHT_LAZY_SETTINGS_CANCEL") ?>" onclick="window.location = '<? echo htmlspecialcharsbx(CUtil::addslashes($_REQUEST["back_url_settings"])) ?>'">
        <input type="hidden" name="back_url_settings" value="<?= htmlspecialcharsbx($_REQUEST["back_url_settings"]) ?>">
    <? endif ?>
    <input <?if ($POST_RIGHT<"W") echo "disabled" ?> type="submit" name="RestoreDefaults" title="<?echo Loc::getMessage("MAIN_HINT_RESTORE_DEFAULTS")?>" onclick="return confirm('<?echo AddSlashes(Loc::getMessage("MAIN_HINT_RESTORE_DEFAULTS_WARNING"))?>')" value="<?echo Loc::getMessage("MAIN_RESTORE_DEFAULTS")?>">
    <?=bitrix_sessid_post();?>
</form>
<? $tabControl->End(); ?>