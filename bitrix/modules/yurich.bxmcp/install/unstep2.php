<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();
use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);
CAdminMessage::ShowNote(Loc::getMessage('MCP_UNSTEP2_SUCCESS'));
?>
<form action="<?= $APPLICATION->GetCurPage() ?>">
    <input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
    <input type="submit" name="" value="<?= htmlspecialcharsbx(Loc::getMessage('MCP_BACK_TO_MODULES')) ?>">
</form>
