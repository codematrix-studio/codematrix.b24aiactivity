<?php

$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_TITLE'] = 'Фильтр JSON (jq)';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_DESCRIPTION'] = 'Read-only подмножество jq: навигация, select, map, операторы, объекты и массивы.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_FILTER'] = 'jq-выражение, например `.items[] | {id, name}`.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_PATH'] = 'Путь к JSON-файлу внутри DOCUMENT_ROOT.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_CONTENT'] = 'JSON строкой вместо файла.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_RAW'] = 'Выводить строки без JSON-кавычек.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_COMPACT'] = 'Компактный JSON без отступов.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_SORT_KEYS'] = 'Сортировать ключи объектов.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_INDENT'] = 'Отступ от 0 до 8.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_LINES'] = 'Вернуть вывод массивом строк.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_HINT_SUBSET'] = 'Поддерживается подмножество jq без reduce, try/catch, переменных и модулей.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_HINT_INPUT'] = 'Укажи либо `path`, либо `content`.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_HINT_RAW'] = '`raw=true` убирает кавычки только у строковых результатов.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_HINT_OUTPUT'] = 'Несколько результатов выводятся по одному на строку.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_ERROR_FILTER'] = 'Не указан фильтр.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_ERROR_INPUT'] = 'Укажи путь к файлу или JSON в `content`.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_ERROR_RIGHTS'] = 'Недостаточно прав для чтения JSON-файла.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_ERROR_TOO_LARGE'] = 'JSON-файл превышает лимит 5 МБ.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_ERROR_JSON'] = 'Некорректный JSON: #MESSAGE#';
