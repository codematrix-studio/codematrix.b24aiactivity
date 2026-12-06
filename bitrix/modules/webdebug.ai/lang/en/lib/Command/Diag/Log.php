<?php

$MESS['WD_AI_COMMAND_DIAG_LOG_TITLE'] = 'Logs';
$MESS['WD_AI_COMMAND_DIAG_LOG_DESCRIPTION'] = 'Returns the last lines of two logs: `main` from `LOG_FILENAME` and `settings` from `exception_handling.log.settings.file`.';
$MESS['WD_AI_COMMAND_DIAG_LOG_PARAM_LINES'] = 'How many last lines to return.';
$MESS['WD_AI_COMMAND_DIAG_LOG_PARAM_STRIP_TRACE'] = 'Strip the stack trace, keeping the header and error text.';
$MESS['WD_AI_COMMAND_DIAG_LOG_HINT_MAIN'] = '`main` is the log from `LOG_FILENAME`; `null` means the path is not set.';
$MESS['WD_AI_COMMAND_DIAG_LOG_HINT_SETTINGS'] = '`settings` is the log from `exception_handling.log.settings.file`; `null` means it is not configured.';
$MESS['WD_AI_COMMAND_DIAG_LOG_HINT_LINES'] = 'When `truncated=true`, the file is longer than the requested number of lines.';
$MESS['WD_AI_COMMAND_DIAG_LOG_HINT_STRIP_TRACE'] = 'With `strip_trace=false` the full stack trace is returned.';
$MESS['WD_AI_COMMAND_DIAG_LOG_ERROR_ACCESS'] = 'Insufficient permissions to read logs.';
