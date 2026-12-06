<?php

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_before.php';
require_once __DIR__ . '/../lib/entry_bootstrap.php';

use Bitrix\Main\Loader;
use Bitrix\Main\Page\Asset;
use Hardcode\AiContentGenerator\Access\Permission;
use Hardcode\AiContentGenerator\License\ModuleLicense;

$moduleStatus = ModuleLicense::includeShareware();
if ($moduleStatus === Loader::MODULE_NOT_FOUND) {
    require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';
    echo 'Модуль hardcode.aicontentgenerator не установлен';
    require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
    return;
}

$currentPage = $hcaigAdminPage ?? 'dashboard';

if (!Permission::canAccessModule()) {
    $APPLICATION->AuthForm('Доступ запрещён');
}

if (!Permission::canAccessPage($currentPage)) {
    $APPLICATION->AuthForm('Доступ к разделу запрещён');
}

require __DIR__ . '/includes/bootstrap.php';

IncludeModuleLangFile(__DIR__ . '/menu.php');

if (!defined('ADMIN_MODULE_NAME')) {
    define('ADMIN_MODULE_NAME', 'hardcode.aicontentgenerator');
}

$moduleMenuText = GetMessage('HCAIG_MENU_MODULE') ?: ModuleLicense::MODULE_DISPLAY_NAME;
$pageTitle = $pages[$currentPage]['title'] ?? ModuleLicense::MODULE_DISPLAY_NAME;
$pageFile = $pages[$currentPage]['file'] ?? 'hardcode_aicontentgenerator_dashboard.php';

$APPLICATION->SetTitle($pageTitle);

Asset::getInstance()->addCss('/bitrix/css/hardcode.aicontentgenerator/admin.menu.css');

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_admin_after.php';

$frameUrl = $appBaseUrl
    . '?page=' . urlencode($currentPage)
    . '&lang=' . urlencode(LANGUAGE_ID);
?>
<style>
  .adm-workarea .adm-detail-content-item-block,
  .adm-workarea .adm-detail-content-wrap {
    padding: 0;
  }
  .hcaig-admin-frame-wrap {
    margin: 0 -12px -12px;
    line-height: 0;
  }
  .hcaig-admin-frame {
    width: 100%;
    border: 0;
    display: block;
    min-height: calc(100vh - 118px);
    background: #eef1f4;
  }
</style>
<div class="hcaig-admin-frame-wrap">
  <iframe
    class="hcaig-admin-frame"
    id="hcaig-admin-frame"
    src="<?= htmlspecialcharsbx($frameUrl) ?>"
    title="<?= htmlspecialcharsbx($pages[$currentPage]['title'] ?? ModuleLicense::MODULE_DISPLAY_NAME) ?>"
  ></iframe>
</div>
<script>
  (function () {
    var frame = document.getElementById('hcaig-admin-frame');
    if (!frame) {
      return;
    }
    function resizeFrame() {
      var rect = frame.getBoundingClientRect();
      var height = window.innerHeight - rect.top - 8;
      if (height > 320) {
        frame.style.height = height + 'px';
      }
    }
    window.addEventListener('resize', resizeFrame);
    frame.addEventListener('load', resizeFrame);
    resizeFrame();
  })();
</script>
<?php
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_admin.php';
