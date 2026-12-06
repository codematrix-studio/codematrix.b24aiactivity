<?php

$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_TITLE'] = 'Recently modified files';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_DESCRIPTION'] = 'Returns files and symlinks changed within the specified number of hours, newest first. Available to administrators only.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_PARAM_PATH'] = 'Traversal start directory relative to DOCUMENT_ROOT.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_PARAM_HOURS'] = 'Time window in hours.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_PARAM_DEPTH'] = 'Maximum nesting depth.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_PARAM_LIMIT'] = 'Maximum number of files in the response.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_PARAM_EXTENSIONS'] = 'File extensions; empty means all files.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_PARAM_EXCLUDE'] = 'Glob patterns of paths and names to exclude.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_PARAM_HIDDEN'] = 'Include hidden files and directories.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_HINT_HOURS'] = '`hours` sets the modification window; the default is 24 hours.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_HINT_EXCLUDE'] = 'Exclude backups and cache to keep the result focused.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_HINT_ORDER'] = 'Newest files come first; `truncated` means the limit was reached.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_ERROR_ACCESS'] = 'Available to administrators only.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_ERROR_NOT_DIR'] = 'The specified path is not a directory.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_ERROR_RIGHTS'] = 'Insufficient Bitrix permissions to traverse the directory.';
$MESS['WD_AI_COMMAND_FILE_FILE_RECENT_ERROR_READABLE'] = 'Insufficient server permissions: the directory is not readable.';
