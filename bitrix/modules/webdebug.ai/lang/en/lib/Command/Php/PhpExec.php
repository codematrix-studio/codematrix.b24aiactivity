<?php

$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_TITLE'] = 'Run PHP file';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_DESCRIPTION'] = 'Runs a PHP file from the temporary storage in a separate PHP CLI process and returns the output and exit code.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_PARAM_NAME'] = 'File name in the tmp directory without directories, for example job-123.php.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_PARAM_ARGS'] = 'Command-line arguments passed to the script.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_PARAM_TIMEOUT'] = 'Execution timeout in seconds.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_HINT_STORAGE'] = 'Create the file with `php:tmpfile`; the name must not contain directories.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_HINT_ADMIN'] = 'The command is available to administrators only and requires `action` mode.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_HINT_ARGS'] = 'Arguments are passed to PHP CLI as argv, without a shell and without special-character interpretation.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_HINT_LIMIT'] = 'Output is limited to 1 MB; timeout is limited to 300 seconds.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_ERROR_ACCESS'] = 'Only an administrator can run PHP files.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_ERROR_NAME'] = 'The temporary file name is missing.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_ERROR_ARGS'] = 'Arguments must be strings without NUL and at most 50 items.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_ERROR_PROC_OPEN'] = 'The proc_open function is not available on the server.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_ERROR_PROCESS'] = 'Failed to start the PHP process.';
$MESS['WD_AI_COMMAND_PHP_PHP_EXEC_ERROR_PHP_BINARY'] = 'PHP CLI executable was not found.';
