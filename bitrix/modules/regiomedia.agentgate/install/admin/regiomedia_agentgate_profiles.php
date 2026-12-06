<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.
// Модуль может стоять в /bitrix/modules (из Маркетплейса) или в /local/modules.
foreach (['/local', '/bitrix'] as $root) {
    $file = $_SERVER['DOCUMENT_ROOT'] . $root . '/modules/regiomedia.agentgate/admin/regiomedia_agentgate_profiles.php';
    if (is_file($file)) {
        require $file;
        break;
    }
}
