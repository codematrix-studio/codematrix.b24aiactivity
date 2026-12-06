<?php

function hcaig_render_scripts(): void
{
    global $basePath, $ajaxUrl, $sessid, $moduleId, $appBaseUrl, $assetQuery, $currentPage;

    $assetQuery = $assetQuery ?? '';

    $config = [
        'ajaxUrl' => $ajaxUrl,
        'sessid' => $sessid,
        'moduleMode' => true,
        'isBitrixAdmin' => \Hardcode\AiContentGenerator\Access\Permission::isBitrixAdmin(),
        'appBaseUrl' => $appBaseUrl ?? ('/bitrix/tools/' . $moduleId . '/app.php'),
        'lang' => defined('LANGUAGE_ID') ? LANGUAGE_ID : 'ru',
        'serverTimezone' => date_default_timezone_get() ?: 'UTC',
        'shareware' => \Hardcode\AiContentGenerator\License\ModuleLicense::getSharewareInfo(),
    ];
    $initUrl = '/bitrix/tools/' . $moduleId . '/init.js.php';
    ?>
<script type="application/json" id="hcaig-app-config"><?= htmlspecialchars(json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8') ?></script>
<script src="<?= htmlspecialcharsbx($initUrl) ?>"></script>
<script src="<?= htmlspecialcharsbx($basePath) ?>hcaig.api.js<?= htmlspecialcharsbx($assetQuery) ?>"></script>
<?php if (($currentPage ?? '') === 'dashboard'): ?>
<script src="<?= htmlspecialcharsbx($basePath) ?>vendor/hammer.min.js<?= htmlspecialcharsbx($assetQuery) ?>"></script>
<script src="<?= htmlspecialcharsbx($basePath) ?>vendor/chart.umd.min.js<?= htmlspecialcharsbx($assetQuery) ?>"></script>
<script src="<?= htmlspecialcharsbx($basePath) ?>vendor/chartjs-plugin-zoom.min.js<?= htmlspecialcharsbx($assetQuery) ?>"></script>
<?php endif; ?>
<script src="<?= htmlspecialcharsbx($basePath) ?>ai.generator.js<?= htmlspecialcharsbx($assetQuery) ?>"></script>
    <?php
}
