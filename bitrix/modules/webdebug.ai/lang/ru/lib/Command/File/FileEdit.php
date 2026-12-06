<?php

$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_TITLE'] = 'Изменить файл';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_DESCRIPTION'] = 'Полностью заменяет содержимое текстового файла.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PARAM_PATH'] = 'Путь к файлу относительно DOCUMENT_ROOT.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PARAM_CONTENT'] = 'Новое содержимое файла.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PARAM_LANGUAGE'] = 'Язык подсветки для подтверждения: php, javascript, json и т. п.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PARAM_EXPECTED_HASH'] = 'Обязательный SHA-256 текущего содержимого.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_HINT_REPLACE'] = 'Содержимое заменяется целиком, а не дополняется.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_HINT_EXPECTED_HASH'] = '`expected_hash` обязателен: получи `SHA256` из `file:stat` и передай без изменений.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_HINT_RIGHTS'] = 'Перед изменением проверь права через `file:path.check`.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_HINT_LANGUAGE'] = '`language` задаёт подсветку содержимого в подтверждении; иначе язык определяется по расширению.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PREVIEW_PATH'] = 'Путь';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PREVIEW_CONTENT'] = 'Новое содержимое';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PREVIEW_HASH'] = 'Ожидаемый хэш';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_SYMLINK'] = 'Символические ссылки не поддерживаются.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_NOT_FILE'] = 'Указанный путь не является файлом.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_RIGHTS'] = 'Недостаточно прав Битрикса для изменения файла.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_WRITABLE'] = 'Недостаточно прав сервера: файл недоступен для записи.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_HASH_REQUIRED'] = 'Не указан expected_hash.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_HASH'] = 'Содержимое файла изменилось: expected_hash не совпадает.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_HINT_LINT'] = 'Файлы с расширением `.php` проверяются на синтаксис перед записью; файл с ошибкой не сохраняется.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_SYNTAX'] = 'Синтаксическая ошибка PHP в строке #LINE#: #MESSAGE#';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_WRITE'] = 'Не удалось записать файл.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_EXAMPLE_CONTENT'] = 'Новый текст';
