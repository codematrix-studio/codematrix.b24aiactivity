<?php

/** @global CMain $APPLICATION */

use Bitrix\Main\Localization\Loc;
?>
<form action="<?= $APPLICATION->GetCurPage() ?>">
    <?= bitrix_sessid_post() ?>
    <input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
    <input type="hidden" name="id" value="bestrank.businessaihelper">
    <input type="hidden" name="uninstall" value="Y">
    <input type="hidden" name="step" value="2">
    <?php
    CAdminMessage::ShowMessage(Loc::getMessage("MOD_UNINST_WARN"));
    ?>
    <p><?= Loc::getMessage("MOD_UNINST_SAVE") ?></p>
    <p>
        <input type="checkbox" name="saveDbTables" id="saveDbTables" value="Y" checked>
        <label for="saveDbTables"><?= Loc::getMessage('BR_BAH_UNINSTALL_SAVE_DB_TABLES'); ?></label>
    </p>
    <input type="submit" name="inst" value="<?= Loc::getMessage("MOD_UNINST_DEL") ?>">
</form>