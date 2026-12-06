<?php

define('NO_KEEP_STATISTIC', true);
define('NO_AGENT_STATISTIC', true);
define('DisableEventsCheck', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';
require_once __DIR__ . '/../lib/entry_bootstrap.php';

use Bitrix\Main\Loader;
use Hardcode\AiContentGenerator\Access\Permission;
use Hardcode\AiContentGenerator\License\ModuleLicense;

$moduleStatus = ModuleLicense::includeShareware();
if ($moduleStatus === Loader::MODULE_NOT_FOUND) {
    http_response_code(503);
    echo 'Модуль hardcode.aicontentgenerator не установлен';
    return;
}

if (!Permission::canAccessModule()) {
    http_response_code(403);
    echo 'Доступ запрещён';
    return;
}

$allowedPages = Permission::getAccessiblePageIds();
if ($allowedPages === []) {
    http_response_code(403);
    echo 'Доступ запрещён';
    return;
}

$page = (string)($_GET['page'] ?? 'dashboard');
if (!isset(Permission::PAGES[$page]) || !in_array($page, $allowedPages, true)) {
    http_response_code(403);
    echo 'Доступ к разделу запрещён';
    return;
}

$hcaigAdminPage = $page;
$currentPage = $page;
$hcaigStandalone = true;

require __DIR__ . '/includes/bootstrap.php';

$viewFiles = [
    'dashboard' => __DIR__ . '/views/dashboard.php',
    'seo' => __DIR__ . '/views/seo.php',
    'queue' => __DIR__ . '/views/queue.php',
    'settings' => __DIR__ . '/views/settings.php',
    'docs' => __DIR__ . '/views/docs.php',
    'seo_billing' => __DIR__ . '/views/seo_billing.php',
];
$viewFile = $viewFiles[$page] ?? $viewFiles['dashboard'];

$configJson = htmlspecialchars(
    json_encode([
        'ajaxUrl' => $ajaxUrl,
        'sessid' => $sessid,
        'moduleMode' => true,
        'appBaseUrl' => $appBaseUrl,
        'lang' => LANGUAGE_ID,
        'serverTimezone' => date_default_timezone_get() ?: 'UTC',
        'shareware' => ModuleLicense::getSharewareInfo(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ENT_QUOTES,
    'UTF-8'
);

?><!DOCTYPE html>
<html lang="<?= htmlspecialcharsbx(LANGUAGE_ID) ?>">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= htmlspecialcharsbx($pages[$page]['title'] ?? ModuleLicense::MODULE_DISPLAY_NAME) ?></title>
  <link rel="stylesheet" href="<?= htmlspecialcharsbx($cssPath) ?>style.css<?= htmlspecialcharsbx($assetQuery ?? '') ?>" />
</head>
<body class="ai-generator-module ai-generator-module--iframe" data-hcaig-config="<?= $configJson ?>" data-ai-page="<?= htmlspecialcharsbx($page) ?>">
<?php
require $viewFile;
if (empty($GLOBALS['hcaigScriptsRendered'])) {
    require __DIR__ . '/includes/scripts.php';
    hcaig_render_scripts();
    $GLOBALS['hcaigScriptsRendered'] = true;
}
?>
</body>
</html>
