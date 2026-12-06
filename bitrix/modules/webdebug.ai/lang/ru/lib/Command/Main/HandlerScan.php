<?php

$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_TITLE'] = 'Обработчики событий модуля';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_DESCRIPTION'] = 'Рекурсивно сканирует PHP-файлы модуля и находит регистрацию, вызов и объявление обработчиков событий: RegisterModuleDependences, registerEventHandler, ExecuteModuleEventEx, Event::send, методы On*, константы EVENT_ON_* и ORM-события. Код не выполняется.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_PARAM_MODULE_ID'] = 'Идентификатор модуля, например dev.pricestocklog.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_PARAM_LIMIT'] = 'Максимальное число совпадений в каждой категории.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_HINT_CATEGORIES'] = 'Категории отделяют регистрацию обработчиков от вызова событий, объявления методов и ORM-событий. Пустые категории не отбрасываются: это значит, что в модуле нет соответствующих конструкций.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_HINT_LIMIT'] = '`truncated` у категории означает, что совпадений больше `limit`. `files_truncated` означает, что сканирование остановлено на лимите файлов.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_ERROR_ACCESS'] = 'Недостаточно прав для сканирования кода модуля.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_ERROR_MODULE'] = 'Некорректный идентификатор модуля.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_ERROR_NOT_FOUND'] = 'Каталог модуля #ID# не найден.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_ERROR_READABLE'] = 'Каталог модуля недоступен для чтения.';
