<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();
use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);
?>
<form action="<?= $APPLICATION->GetCurPage() ?>" method="post">
    <?= bitrix_sessid_post() ?>
    <input type="hidden" name="lang" value="<?= LANGUAGE_ID ?>">
    <input type="hidden" name="id" value="yurich.bxmcp">
    <input type="hidden" name="uninstall" value="Y">
    <input type="hidden" name="step" value="2">

    <div class="adm-info-message">
        <p><?= Loc::getMessage('MCP_UNSTEP1_WARNING') ?></p>
        <p>
            <label>
                <input type="checkbox" name="savedata" value="Y" checked>
                <?= Loc::getMessage('MCP_SAVE_DATA') ?>
            </label>
        </p>
    </div>

    <input type="submit" class="adm-btn-save" value="<?= htmlspecialcharsbx(Loc::getMessage('MCP_PROCEED_UNINSTALL')) ?>">
</form>
