<?php

$MESS['WD_AI_COMMAND_FILE_FILE_GREP_TITLE'] = 'Content search';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_DESCRIPTION'] = 'Searches text in text files inside DOCUMENT_ROOT. Returns the path, line number and snippet.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_PARAM_PATH'] = 'Search start directory relative to DOCUMENT_ROOT.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_PARAM_QUERY'] = 'Search string (single pattern).';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_PARAM_EXTENSIONS'] = 'File extensions. Text ones by default; `["*"]` disables the filter.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_PARAM_DEPTH'] = 'Maximum nesting depth.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_PARAM_LIMIT'] = 'Maximum number of matches.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_PARAM_OFFSET'] = 'Offset among found matches for paginated reading.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_PARAM_CONTEXT'] = 'Lines of context before and after each match, 0 to 20.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_HINT_OFFSET'] = 'To continue the search, increase `offset` by the number of matches already received.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_PARAM_MAX_SIZE'] = 'Maximum size of the file being checked.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_PARAM_MODE'] = 'Search mode: literal or regex.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_HINT_MODE'] = '`mode=literal` searches for an exact substring, `mode=regex` for a regular expression.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_HINT_EXTENSIONS'] = '`extensions` narrows the search by file extensions; `["*"]` searches all files.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_PARAM_INCLUDE'] = 'Glob patterns of paths and names to include.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_HINT_INCLUDE'] = '`include` limits the search with glob patterns such as `*.php` or `local/*`.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_HINT_CONTEXT'] = 'Use `context` instead of reading the whole file when surrounding lines are needed.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_ERROR_QUERY'] = 'Search string is not specified.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_ERROR_NOT_DIR'] = 'The specified path is not a directory.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_ERROR_RIGHTS'] = 'Insufficient Bitrix permissions to search.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_ERROR_READABLE'] = 'Insufficient server permissions: the directory is not readable.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_ERROR_REGEX_LONG'] = 'The regular expression is too long.';
$MESS['WD_AI_COMMAND_FILE_FILE_GREP_ERROR_REGEX_INVALID'] = 'Invalid regular expression.';
