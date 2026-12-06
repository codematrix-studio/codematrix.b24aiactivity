<?php

$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_TITLE'] = 'Module event handlers';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_DESCRIPTION'] = 'Recursively scans module PHP files and finds event handler registration, dispatch and declarations: RegisterModuleDependences, registerEventHandler, ExecuteModuleEventEx, Event::send, On* methods, EVENT_ON_* constants and ORM events. The code is not executed.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_PARAM_MODULE_ID'] = 'Module ID, for example dev.pricestocklog.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_PARAM_LIMIT'] = 'Maximum number of matches per category.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_HINT_CATEGORIES'] = 'Categories separate handler registration from event dispatch, method declarations and ORM events. Empty categories are kept: they mean the module has no such constructs.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_HINT_LIMIT'] = '`truncated` on a category means there are more matches than `limit`. `files_truncated` means scanning stopped at the file limit.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_ERROR_ACCESS'] = 'Insufficient permissions to scan module code.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_ERROR_MODULE'] = 'Invalid module ID.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_ERROR_NOT_FOUND'] = 'Module directory #ID# was not found.';
$MESS['WD_AI_COMMAND_MAIN_HANDLER_SCAN_ERROR_READABLE'] = 'Module directory is not readable.';
