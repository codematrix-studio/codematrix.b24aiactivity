<?php

$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_TITLE'] = 'JSON filter (jq)';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_DESCRIPTION'] = 'A read-only jq subset: navigation, select, map, operators, objects and arrays.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_FILTER'] = 'jq expression, for example `.items[] | {id, name}`.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_PATH'] = 'JSON file path inside DOCUMENT_ROOT.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_CONTENT'] = 'JSON string instead of a file.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_RAW'] = 'Output strings without JSON quotes.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_COMPACT'] = 'Compact JSON without indentation.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_SORT_KEYS'] = 'Sort object keys.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_INDENT'] = 'Indent from 0 to 8.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_PARAM_LINES'] = 'Return output as an array of lines.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_HINT_SUBSET'] = 'A jq subset without reduce, try/catch, variables or modules.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_HINT_INPUT'] = 'Pass either `path` or `content`.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_HINT_RAW'] = '`raw=true` removes quotes only from string results.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_HINT_OUTPUT'] = 'Multiple results are printed one per line.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_ERROR_FILTER'] = 'Filter is missing.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_ERROR_INPUT'] = 'Pass a file path or JSON in `content`.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_ERROR_RIGHTS'] = 'Insufficient permissions to read the JSON file.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_ERROR_TOO_LARGE'] = 'The JSON file exceeds the 5 MB limit.';
$MESS['WD_AI_COMMAND_FILE_FILE_JSON_QUERY_ERROR_JSON'] = 'Invalid JSON: #MESSAGE#';
