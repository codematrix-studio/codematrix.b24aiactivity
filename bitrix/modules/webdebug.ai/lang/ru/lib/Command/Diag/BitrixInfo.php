<?php

$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_TITLE'] = 'Информация о Битриксе';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_DESCRIPTION'] = 'Возвращает версию Битрикса, кодировку, кеш и композит, настройки, dbconn без секретов, модули, редакцию и срок лицензии, доступные обновления, пользователей, оптимизацию БД, состояние бэкапов и публичный хэш лицензии.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_HINT_CONFIG'] = 'Конфиг возвращается из `.settings.php` и `.settings_extra.php`, секреты маскируются.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_HINT_MODULES'] = '`MODULES` ? только установленные: `vendor.code => version`.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_HINT_UPDATES'] = '`LAST_UPDATE_CHECK` ? последняя проверка обновлений, `LAST_UPDATE_INSTALL` ? последняя установка обновлений. `LICENSE_EDITION` ? название редакции лицензии, `LICENSE_DATE_TO` ? дата окончания активного периода, `LICENSE_DAYS_LEFT` ? дней до окончания. `SITE_UPDATE_REQUIRED` ? требуется обновление системы обновлений SiteUpdate; при `true` штатные обновления не возвращаются. `UPDATES` и `PARTNER_UPDATES` ? справочники ?код модуля ? последняя доступная версия? для штатных и партнёрских модулей.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_HINT_BACKUP'] = '`BACKUP_LAST` ? дата последнего архива, `BACKUP_COUNT` ? количество, `AUTO` ? автоматические бэкапы.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_HINT_DB'] = '`DB` ? содержимое `dbconn.php` из `/bitrix/php_interface` и `/local/php_interface` с замаскированными паролями.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_ACCESS'] = 'Недостаточно прав для получения информации о Битриксе.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_DB_READ'] = 'Не удалось прочитать dbconn.php.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_UPDATES_CLIENT'] = 'Не удалось загрузить клиент системы обновлений.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_UPDATES_LOCK'] = 'Система обновлений занята другим процессом.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_UPDATES_REQUEST'] = 'Не удалось получить список штатных обновлений.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_PARTNER_UPDATES_CLIENT'] = 'Не удалось загрузить клиент обновлений партнёрских модулей.';
$MESS['WD_AI_COMMAND_DIAG_BITRIX_INFO_ERROR_PARTNER_UPDATES_REQUEST'] = 'Не удалось получить список обновлений партнёрских модулей.';
