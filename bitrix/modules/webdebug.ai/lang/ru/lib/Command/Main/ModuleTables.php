<?php

$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_TITLE'] = 'Таблицы модуля';
$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_DESCRIPTION'] = 'Возвращает SQL-файлы из каталога install/ модуля и таблицы базы данных, объявленные в этих файлах или найденные по префиксам модуля.';
$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_PARAM_MODULE_ID'] = 'Идентификатор модуля, например my.module.';
$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_HINT_SQL_FILES'] = 'Поле sql_files содержит пути к SQL-файлам; для чтения содержимого используйте file:get.';
$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_HINT_PREFIX'] = 'Таблицы берутся из `CREATE TABLE` в SQL-файлах, а также ищутся по префиксам: точка в идентификаторе модуля заменяется на подчёркивание, например my.module ? my_module_ и b_my_module_.';
$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_ERROR_MODULE_ID'] = 'Некорректный идентификатор модуля.';
$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_ERROR_ACCESS'] = 'Недостаточно прав для чтения таблиц модуля.';
