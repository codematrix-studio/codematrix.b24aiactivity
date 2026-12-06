<?php

$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_TITLE'] = 'Edit file';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_DESCRIPTION'] = 'Completely replaces the content of a text file.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PARAM_PATH'] = 'File path relative to DOCUMENT_ROOT.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PARAM_CONTENT'] = 'New file content.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PARAM_LANGUAGE'] = 'Highlighting language for confirmation: php, javascript, json, etc.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PARAM_EXPECTED_HASH'] = 'Required SHA-256 of the current content.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_HINT_REPLACE'] = 'Content is replaced entirely, not appended.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_HINT_EXPECTED_HASH'] = 'Pass `SHA256` from `file:stat` as `expected_hash` to avoid overwriting someone else\'s change.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_HINT_RIGHTS'] = 'Before editing, check permissions via `file:path.check`.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_HINT_LANGUAGE'] = '`language` sets content highlighting in the confirmation; otherwise the language is detected from the extension.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PREVIEW_PATH'] = 'Path';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PREVIEW_CONTENT'] = 'New content';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_PREVIEW_HASH'] = 'Expected hash';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_SYMLINK'] = 'Symbolic links are not supported.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_NOT_FILE'] = 'The specified path is not a file.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_RIGHTS'] = 'Insufficient Bitrix permissions to modify the file.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_WRITABLE'] = 'Insufficient server permissions: the file is not writable.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_HASH_REQUIRED'] = 'expected_hash is missing.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_HASH'] = 'The file content has changed: expected_hash does not match.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_HINT_LINT'] = 'Files with the `.php` extension are syntax-checked before writing; a file with errors is not saved.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_SYNTAX'] = 'PHP syntax error on line #LINE#: #MESSAGE#';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_ERROR_WRITE'] = 'Failed to write the file.';
$MESS['WD_AI_COMMAND_FILE_FILE_EDIT_EXAMPLE_CONTENT'] = 'New text';
