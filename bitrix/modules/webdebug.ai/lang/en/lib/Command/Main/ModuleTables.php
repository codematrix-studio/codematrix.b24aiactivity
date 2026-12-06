<?php

$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_TITLE'] = 'Module tables';
$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_DESCRIPTION'] = 'Returns SQL files from the module install/ directory and database tables declared in those files or matched by module prefixes.';
$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_PARAM_MODULE_ID'] = 'Module ID, for example my.module.';
$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_HINT_SQL_FILES'] = 'The sql_files field contains SQL file paths; use file:get to read their contents.';
$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_HINT_PREFIX'] = 'Tables are taken from `CREATE TABLE` statements in SQL files and matched by prefixes: a dot in the module ID is replaced with an underscore, for example my.module → my_module_ and b_my_module_.';
$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_ERROR_MODULE_ID'] = 'Invalid module ID.';
$MESS['WD_AI_COMMAND_MAIN_MODULE_TABLES_ERROR_ACCESS'] = 'Insufficient permissions to read module tables.';
