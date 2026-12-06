<?php

$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_TITLE'] = 'Module recon';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_DESCRIPTION'] = 'Validates a module directory, reads its version and builds a map of dangerous signals in `*.php` files only. Available to administrators only.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_PARAM_PATH'] = 'Module directory path relative to DOCUMENT_ROOT.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_HINT_MODULE'] = 'The command requires install/version.php and module code.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_HINT_TARGETS'] = '`target_files` contains only `*.php` files.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_HINT_SIGNALS'] = '`categories[].items` is an object `file:line => match`; `truncated` means the limit was reached.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_ERROR_ACCESS'] = 'Available to administrators only.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_ERROR_PATH'] = 'Module path is not specified.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_ERROR_NOT_DIR'] = 'The specified path is not a directory.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_ERROR_VERSION_FILE'] = 'The directory has no readable install/version.php.';
$MESS['WD_AI_COMMAND_SECURITY_MODULE_RECON_ERROR_NO_CODE'] = 'No PHP or template files were found in the module directory.';
