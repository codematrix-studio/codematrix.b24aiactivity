<?php

$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_TITLE'] = 'Разведка модуля';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_DESCRIPTION'] = 'Проверяет каталог модуля, читает версию и собирает карту опасных сигналов только в файлах `*.php`. Доступно только администратору.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_PARAM_PATH'] = 'Путь к каталогу модуля относительно DOCUMENT_ROOT.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_HINT_MODULE'] = 'Проверяется наличие install/version.php и кода модуля.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_HINT_TARGETS'] = '`target_files` — только файлы `*.php`.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_HINT_SIGNALS'] = '`categories[].items` — объект `file:line => match`; `truncated` означает лимит.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_ERROR_ACCESS'] = 'Доступно только администратору.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_ERROR_PATH'] = 'Не указан путь к модулю.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_ERROR_NOT_DIR'] = 'Указанный путь не является каталогом.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_ERROR_VERSION_FILE'] = 'В каталоге нет читаемого install/version.php.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_ERROR_NO_CODE'] = 'В каталоге не найдено PHP или шаблонных файлов модуля.';
