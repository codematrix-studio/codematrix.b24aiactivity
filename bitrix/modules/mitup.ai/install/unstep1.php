<?
/**
 * Created by @aviseen
 * mitup.ru
 */

use \Bitrix\Main\Localization\Loc;

if(!check_bitrix_sessid())
    return;

global $APPLICATION;
Loc::LoadMessages(__FILE__);
$module_id = 'mitup.ai';
?>
<form action="<? echo $APPLICATION->GetCurPage(); ?>">
    <?=bitrix_sessid_post();?>
    <input type="hidden" name="lang" value="<? echo LANGUAGE_ID ?>">
    <input type="hidden" name="id" value="mitup.ai">
    <input type="hidden" name="uninstall" value="Y">
    <input type="hidden" name="step" value="2">
    <? echo CAdminMessage::ShowMessage(Loc::getMessage("MITUP_AI_MOD_UNIST_WARN"));?>
    <p><?=Loc::getMessage("MITUP_AI_MOD_UNIST_SAVE"); ?></p>
    <p>
        <input type="checkbox" name="savedata" id="savedata" value="Y" checked>
        <label for="savedata"><?=Loc::getMessage("MITUP_AI_MOD_UNIST_SAVE_TABLES"); ?></label>
    </p>
    <input type="submit" name="" value="<?=Loc::getMessage("MITUP_AI_MOD_UNIST_DEL"); ?>">
</form>
