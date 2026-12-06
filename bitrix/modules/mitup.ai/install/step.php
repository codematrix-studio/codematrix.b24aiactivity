<?
/**
 * Created by @aviseen
 * mitup.ru
 */

use \Bitrix\Main\Localization\Loc;

if(!check_bitrix_sessid())
    return;

Loc::LoadMessages(__FILE__);
$module_id = 'mitup.ai';

if($ex = $APPLICATION->GetException()) {
    echo CAdminMessage::ShowMessage(array(
        "TYPE" => "ERROR",
        "MESSAGE" => Loc::getMessage("MITUP_AI_MOD_INST_ERR"),
        "DETAILS" => $ex->GetString(),
        "HTML" => true,
    ));
} else {
    echo CAdminMessage::ShowNote(Loc::getMessage("MITUP_AI_MOD_INST_OK"));
}
?>
<form action="<?=$APPLICATION->GetCurPage();?>">
    <input type="hidden" name="lang" value="<?=LANGUAGE_ID?>">
    <input type="submit" name="" value="<?=Loc::getMessage("MITUP_AI_MOD_BACK");?>">
</form>