<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);
?>
<div class="adm-info-message">
    <h3><?= Loc::getMessage('MCP_STEP_SUCCESS_TITLE') ?></h3>
    <p><?= Loc::getMessage('MCP_STEP_SUCCESS_DESC') ?></p>
    <ol style="margin: 10px 0 0 18px; line-height: 1.7;">
        <li><?= Loc::getMessage('MCP_STEP_NEXT_ACCESS') ?></li>
        <li><?= Loc::getMessage('MCP_STEP_NEXT_CONNECT') ?></li>
    </ol>
    <p style="margin-top: 15px;">
        <a href="/bitrix/admin/settings.php?mid=yurich.bxmcp&amp;lang=<?= LANGUAGE_ID ?>" class="adm-btn adm-btn-save">
            <?= Loc::getMessage('MCP_GOTO_SETTINGS') ?>
        </a>
    </p>
</div>
