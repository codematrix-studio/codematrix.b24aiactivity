<?php

$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_TITLE'] = 'Create file';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_DESCRIPTION'] = 'Creates a new text file inside DOCUMENT_ROOT. An existing file is not overwritten.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_PARAM_PATH'] = 'File path relative to DOCUMENT_ROOT.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_PARAM_CONTENT'] = 'File content.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_PARAM_LANGUAGE'] = 'Highlighting language for confirmation: php, javascript, json, etc.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_HINT_PATH'] = 'The path is specified relative to `DOCUMENT_ROOT`.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_HINT_EXISTING'] = 'If the file already exists, use `file:edit` with `expected_hash`.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_HINT_CHECK'] = 'First check the path via `file:path.check`.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_HINT_LANGUAGE'] = '`language` sets content highlighting in the confirmation; otherwise the language is detected from the extension.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_PREVIEW_PATH'] = 'Path';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_PREVIEW_CONTENT'] = 'Content';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_SYMLINK'] = 'Symbolic links are not supported.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_IS_DIR'] = 'The specified path is a directory.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_EXISTS'] = 'The file already exists. Use `file:edit` with `expected_hash`.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_RIGHTS'] = 'Insufficient Bitrix permissions to create the file.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_WRITABLE'] = 'Insufficient server permissions: the directory is not writable.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_HINT_LINT'] = 'Files with the `.php` extension are syntax-checked before writing; a file with errors is not saved.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_SYNTAX'] = 'PHP syntax error on line #LINE#: #MESSAGE#';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_ERROR_WRITE'] = 'Failed to write the file.';
$MESS['WD_AI_COMMAND_FILE_FILE_CREATE_EXAMPLE_CONTENT'] = 'Text';
