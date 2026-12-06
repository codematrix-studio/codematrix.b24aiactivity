<?php

$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_TITLE'] = 'Создать файл';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_DESCRIPTION'] = 'Создаёт новый текстовый файл внутри DOCUMENT_ROOT. Существующий файл не перезаписывает.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_PARAM_PATH'] = 'Путь к файлу относительно DOCUMENT_ROOT.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_PARAM_CONTENT'] = 'Содержимое файла.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_PARAM_LANGUAGE'] = 'Язык подсветки для подтверждения: php, javascript, json и т. п.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_HINT_PATH'] = 'Путь указывается относительно `DOCUMENT_ROOT`.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_HINT_EXISTING'] = 'Если файл уже существует, используй `file:edit` с `expected_hash`.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_HINT_CHECK'] = 'Сначала проверь путь через `file:path.check`.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_HINT_LANGUAGE'] = '`language` задаёт подсветку содержимого в подтверждении; иначе язык определяется по расширению.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_PREVIEW_PATH'] = 'Путь';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_PREVIEW_CONTENT'] = 'Содержимое';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_SYMLINK'] = 'Символические ссылки не поддерживаются.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_IS_DIR'] = 'Указанный путь является каталогом.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_EXISTS'] = 'Файл уже существует. Используйте `file:edit` с `expected_hash`.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_RIGHTS'] = 'Недостаточно прав Битрикса для создания файла.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_WRITABLE'] = 'Недостаточно прав сервера: каталог недоступен для записи.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_HINT_LINT'] = 'Файлы с расширением `.php` проверяются на синтаксис перед записью; файл с ошибкой не сохраняется.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_SYNTAX'] = 'Синтаксическая ошибка PHP в строке #LINE#: #MESSAGE#';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_WRITE'] = 'Не удалось записать файл.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_EXAMPLE_CONTENT'] = 'Текст';
