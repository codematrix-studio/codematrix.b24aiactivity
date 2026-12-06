<?php

$MESS['WD_AI_COMMAND_FILE_FILE_GET_TITLE'] = 'Прочитать несколько файлов';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_DESCRIPTION'] = 'Возвращает содержимое нескольких файлов или выбранные диапазоны строк с контекстом. Ключ результата — исходная строка запроса.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_PARAM_ITEMS'] = 'По одному файлу на строке: `путь`, `путь:строка`, `путь:с:`, `путь::по`, `путь:с:по`, в конце можно `:C<контекст>`.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_PARAM_CONTEXT'] = 'Сколько строк добавить до и после диапазона. По умолчанию 0; `:C` в строке переопределяет.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_PARAM_MAX_SIZE'] = 'Максимальный размер одного файла. По умолчанию 16 КБ.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_PARAM_TOTAL_MAX_SIZE'] = 'Общий лимит возвращаемого содержимого. По умолчанию 128 КБ.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_HINT_LIMIT'] = 'Если общий лимит достигнут, `truncated=true`, оставшиеся строки не читаются.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_HINT_SMALL'] = 'Читай только нужный диапазон: суффиксы `:10:20` или `:48:C5` вместо файла целиком.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_HINT_RANGE'] = 'Диапазон задаётся суффиксом пути: `/file.php:48`, `/file.php:100:120`, `/file.php:48:C5`; нумерация с 1.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_HINT_STATS'] = 'Для метаданных, прав и SHA-256 используй `file:stat`; эта команда возвращает только содержимое.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_ERROR_ITEMS'] = 'Не переданы файлы.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_ERROR_RANGE'] = 'Некорректный диапазон строк.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_ERROR_BINARY'] = 'Бинарный файл не читается как текст.';
