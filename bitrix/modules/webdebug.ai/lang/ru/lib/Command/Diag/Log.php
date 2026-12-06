<?php

$MESS['WD_AI_COMMAND_DIAG_LOG_TITLE'] = 'Логи';
$MESS['WD_AI_COMMAND_DIAG_LOG_DESCRIPTION'] = 'Возвращает последние строки двух логов: `main` из `LOG_FILENAME` и `settings` из `exception_handling.log.settings.file`.';
$MESS['WD_AI_COMMAND_DIAG_LOG_PARAM_LINES'] = 'Сколько последних строк вернуть.';
$MESS['WD_AI_COMMAND_DIAG_LOG_PARAM_STRIP_TRACE'] = 'Убирать стек-трейс, оставляя заголовок и текст ошибки.';
$MESS['WD_AI_COMMAND_DIAG_LOG_HINT_MAIN'] = '`main` — лог из `LOG_FILENAME`; `null` означает, что путь не задан.';
$MESS['WD_AI_COMMAND_DIAG_LOG_HINT_SETTINGS'] = '`settings` — лог из `exception_handling.log.settings.file`; `null` означает, что он не настроен.';
$MESS['WD_AI_COMMAND_DIAG_LOG_HINT_LINES'] = 'Если `truncated=true`, файл длиннее запрошенного числа строк.';
$MESS['WD_AI_COMMAND_DIAG_LOG_HINT_STRIP_TRACE'] = 'При `strip_trace=false` возвращается полный стек-трейс.';
$MESS['WD_AI_COMMAND_DIAG_LOG_ERROR_ACCESS'] = 'Недостаточно прав для чтения логов.';
