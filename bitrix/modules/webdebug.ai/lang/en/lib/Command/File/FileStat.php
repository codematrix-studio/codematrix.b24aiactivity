<?php

$MESS['WD_AI_COMMAND_FILE_FILE_STAT_TITLE'] = 'File metadata';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_DESCRIPTION'] = 'Returns metadata of files and directories: type, size, time, permissions, owner, symlink and SHA-256. Administrators only.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_PARAM_ITEMS'] = 'One path per line; range and context suffixes are ignored.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_PARAM_HASH'] = 'Compute SHA-256. Enabled by default.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_PARAM_MAX_HASH_SIZE'] = 'Maximum file size for SHA-256. Defaults to 10 MB.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_HINT_HASH'] = '`SHA256` is not computed for links, directories, protected and too large files; the reason is in `HASH_SKIPPED`.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_HINT_LINK'] = 'For symlinks `LINK=true` and `LINK_TARGET` are returned.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_HINT_ERRORS'] = 'An error for one path does not cancel the others: it goes to `errors`.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_ERROR_ACCESS'] = 'File metadata is available to administrators only.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_ERROR_ITEMS'] = 'No paths were passed.';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_ERROR_NOT_FOUND'] = 'Path not found: #PATH#';
$MESS['WD_AI_COMMAND_FILE_FILE_STAT_ERROR_STAT'] = 'Failed to read metadata: #PATH#';
