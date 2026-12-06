<?php

$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_TITLE'] = 'Выполнить PHP-файл';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_DESCRIPTION'] = 'Запускает PHP-файл из временного хранилища отдельным процессом PHP CLI и возвращает вывод и код возврата.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_PARAM_NAME'] = 'Имя файла в каталоге tmp без каталогов, например job-123.php.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_PARAM_ARGS'] = 'Аргументы командной строки, передаваемые скрипту.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_PARAM_TIMEOUT'] = 'Таймаут выполнения в секундах.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_HINT_STORAGE'] = 'Файл должен быть создан через `php:tmpfile`; имя задаётся без каталогов.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_HINT_ADMIN'] = 'Команда доступна только администратору и требует режим `action`.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_HINT_ARGS'] = 'Аргументы передаются в PHP CLI как argv, без оболочки и без интерпретации спецсимволов.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_HINT_LIMIT'] = 'Вывод ограничен 1 МБ; таймаут — до 300 секунд.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_ERROR_ACCESS'] = 'Только администратор может выполнять PHP-файлы.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_ERROR_NAME'] = 'Не указано имя временного файла.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_ERROR_ARGS'] = 'Аргументы должны быть строками без NUL и не более 50 штук.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_ERROR_PROC_OPEN'] = 'Функция proc_open недоступна на сервере.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_ERROR_PROCESS'] = 'Не удалось запустить PHP-процесс.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_ERROR_PHP_BINARY'] = 'Не найден исполняемый файл PHP CLI.';
