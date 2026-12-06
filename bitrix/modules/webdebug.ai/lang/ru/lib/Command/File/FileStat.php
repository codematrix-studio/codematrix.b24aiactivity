<?php

$MESS['WD_AI_COMMAND_FILE_FILE_STAT_TITLE'] = 'Метаданные файлов';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_DESCRIPTION'] = 'Возвращает метаданные файлов и каталогов: тип, размер, время, права, владельца, symlink и SHA-256. Доступно только администратору.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_PARAM_ITEMS'] = 'По одному пути на строке; суффиксы диапазона и контекста игнорируются.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_PARAM_HASH'] = 'Считать SHA-256. По умолчанию включено.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_PARAM_MAX_HASH_SIZE'] = 'Максимальный размер файла для SHA-256. По умолчанию 10 МБ.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_HINT_HASH'] = '`SHA256` не считается для ссылок, каталогов, защищённых и слишком больших файлов; причина в `HASH_SKIPPED`.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_HINT_LINK'] = 'Для symlink возвращаются `LINK=true` и `LINK_TARGET`.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_HINT_ERRORS'] = 'Ошибка по одному пути не отменяет остальные: она попадает в `errors`.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_ERROR_ACCESS'] = 'Метаданные файлов доступны только администратору.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_ERROR_ITEMS'] = 'Не переданы пути.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_ERROR_NOT_FOUND'] = 'Путь не найден: #PATH#';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_ERROR_STAT'] = 'Не удалось получить метаданные: #PATH#';
