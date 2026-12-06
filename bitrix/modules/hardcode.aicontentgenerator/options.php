<?php

use Bitrix\Main\Localization\Loc;

defined('B_PROLOG_INCLUDED') || die();

$moduleId = 'hardcode.aicontentgenerator';

Loc::loadMessages(__FILE__);

if ($APPLICATION->GetGroupRight($moduleId) < 'R') {
    $APPLICATION->AuthForm(Loc::getMessage('HCAIG_ACCESS_DENIED'));
}

$settingsUrl = 'hardcode_aicontentgenerator_settings.php?lang=' . LANGUAGE_ID;
$dashboardUrl = 'hardcode_aicontentgenerator_dashboard.php?lang=' . LANGUAGE_ID;

$aTabs = [
    [
        'DIV' => 'edit1',
        'TAB' => Loc::getMessage('HCAIG_OPT_TAB_MAIN'),
        'TITLE' => Loc::getMessage('HCAIG_OPT_TAB_MAIN_TITLE'),
    ],
];

$tabControl = new CAdminTabControl('tabControl', $aTabs);
$tabControl->Begin();
?>
<form method="post" action="<?= $APPLICATION->GetCurPage() ?>?mid=<?= urlencode($moduleId) ?>&lang=<?= LANGUAGE_ID ?>">
    <?= bitrix_sessid_post() ?>
    <?php
    $tabControl->BeginNextTab();
    ?>
    <tr>
        <td colspan="2">
            <p><?= Loc::getMessage('HCAIG_OPT_DESC') ?></p>
            <p>
                <a class="adm-btn adm-btn-green" href="<?= htmlspecialcharsbx($settingsUrl) ?>">
                    <?= Loc::getMessage('HCAIG_OPT_OPEN_SETTINGS') ?>
                </a>
                <a class="adm-btn" href="<?= htmlspecialcharsbx($dashboardUrl) ?>">
                    <?= Loc::getMessage('HCAIG_OPT_OPEN_DASHBOARD') ?>
                </a>
            </p>
        </td>
    </tr>
    <?php
    $tabControl->Buttons();
    $tabControl->End();
    ?>
</form>
