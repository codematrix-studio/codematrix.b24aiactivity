<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

use Bitrix\Main\Localization\Loc;

/** Первый шаг удаления: сохранить ли данные модуля. */
if (!check_bitrix_sessid()) {
    return;
}
Loc::loadMessages(__FILE__);
?>
<form action="<?= htmlspecialcharsbx($APPLICATION->GetCurPage()) ?>" method="post">
    <?= bitrix_sessid_post() ?>
    <input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
    <input type="hidden" name="id" value="regiomedia.agentgate">
    <input type="hidden" name="uninstall" value="Y">
    <input type="hidden" name="step" value="2">
    <?php CAdminMessage::ShowMessage(['MESSAGE' => Loc::getMessage('OVERPLAN_AG_UNSTEP_WARN'), 'TYPE' => 'ERROR']); ?>
    <p><?= Loc::getMessage('OVERPLAN_AG_UNSTEP_TEXT') ?></p>
    <p>
        <input type="checkbox" name="savedata" id="savedata" value="Y" checked>
        <label for="savedata"><?= Loc::getMessage('OVERPLAN_AG_UNSTEP_SAVE') ?></label>
    </p>
    <p class="adm-info-message-wrap"><?= Loc::getMessage('OVERPLAN_AG_UNSTEP_FILES') ?></p>
    <input type="submit" name="inst" value="<?= Loc::getMessage('OVERPLAN_AG_UNSTEP_SUBMIT') ?>">
</form>
