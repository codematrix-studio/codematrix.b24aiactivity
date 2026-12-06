<?php

$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_TITLE'] = 'Bitrix information';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_DESCRIPTION'] = 'Returns the Bitrix version, encoding, cache and composite state, settings, dbconn without secrets, modules, license edition and expiry date, available updates, users, database optimization, backup state and the public license hash.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_HINT_CONFIG'] = 'Config is read from `.settings.php` and `.settings_extra.php`; secrets are masked.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_HINT_MODULES'] = '`MODULES` contains installed modules only: `vendor.code => version`.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_HINT_UPDATES'] = '`LAST_UPDATE_CHECK` is the last update check time and `LAST_UPDATE_INSTALL` is the last update installation time. `LICENSE_EDITION` is the license edition name, `LICENSE_DATE_TO` is the active period end date and `LICENSE_DAYS_LEFT` is the number of days left. `SITE_UPDATE_REQUIRED` means the SiteUpdate update system must be updated; when `true`, standard updates are not returned. `UPDATES` and `PARTNER_UPDATES` map module codes to the latest available version for standard and partner modules.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_HINT_BACKUP'] = '`BACKUP_LAST` is the latest archive date, `BACKUP_COUNT` is the number of archives, `AUTO` means automatic backups.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_HINT_DB'] = '`DB` contains `dbconn.php` from `/bitrix/php_interface` and `/local/php_interface` with masked passwords.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_ACCESS'] = 'Insufficient permissions to get Bitrix information.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_DB_READ'] = 'Failed to read dbconn.php.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_UPDATES_CLIENT'] = 'Failed to load the update system client.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_UPDATES_LOCK'] = 'The update system is locked by another process.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_UPDATES_REQUEST'] = 'Failed to retrieve the standard update list.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_PARTNER_UPDATES_CLIENT'] = 'Failed to load the partner module update client.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_PARTNER_UPDATES_REQUEST'] = 'Failed to retrieve the partner module update list.';
