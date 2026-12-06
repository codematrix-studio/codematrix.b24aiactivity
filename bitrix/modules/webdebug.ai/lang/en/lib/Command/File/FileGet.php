<?php

$MESS['WD_AI_COMMAND_FILE_FILE_GET_TITLE'] = 'Read several files';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_DESCRIPTION'] = 'Returns contents of several files or selected line ranges with context. The result key is the original request line.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_PARAM_ITEMS'] = 'One file per line: `path`, `path:line`, `path:from:`, `path::to`, `path:from:to`, optionally followed by `:C<context>`.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_PARAM_CONTEXT'] = 'How many lines to add before and after the range. Defaults to 0; `:C` in a line overrides it.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_PARAM_MAX_SIZE'] = 'Maximum size of a single file. Defaults to 16 KB.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_PARAM_TOTAL_MAX_SIZE'] = 'Total limit of returned content. Defaults to 128 KB.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_HINT_LIMIT'] = 'When the total limit is reached, `truncated=true` and the remaining lines are not read.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_HINT_SMALL'] = 'Read only the needed range: `:10:20` or `:48:C5` suffixes instead of the whole file.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_HINT_RANGE'] = 'A range is a path suffix: `/file.php:48`, `/file.php:100:120`, `/file.php:48:C5`; lines are numbered from 1.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_HINT_STATS'] = 'Use `file:stat` for metadata, permissions and SHA-256; this command returns content only.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_ERROR_ITEMS'] = 'No files were passed.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_ERROR_RANGE'] = 'Invalid line range.';
$MESS['WD_AI_COMMAND_FILE_FILE_GET_ERROR_BINARY'] = 'A binary file cannot be read as text.';
