<?php

$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_TITLE'] = 'Mail event queue';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_DESCRIPTION'] = 'Shows the number of mail events by SUCCESS_EXEC status: 0 — no event template, Y — success, N — pending, F — error, plus the last 10 events of each status. Without site_id it returns statistics for every active site.';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_PARAM_SITE_ID'] = 'Site ID. When specified, only that site statistics are returned.';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_HINT_FILTER'] = 'Without `site_id` the command returns all sites; with `site_id` it returns only the specified site.';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_HINT_STATUSES'] = '`0` — no event template, `Y` — success, `N` — pending, `F` — error; status names are returned in `statuses`, `total` is the sum of all statuses.';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_HINT_FORMAT'] = '`headers` defines the event row columns. `items` is keyed by site: for statuses `0`, `Y`, `N`, `F` it returns `total` and `last` (the last 10 events); the site `total` is the sum of all statuses, and `statuses` explains the status codes. Rows are tab-separated, empty values and `false` are rendered as `—`.';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_ERROR_ACCESS'] = 'Insufficient permissions to read the mail event queue.';
$MESS['WD_AI_COMMAND_DIAG_EVENT_QUEUE_ERROR_SITE_NOT_FOUND'] = 'Site `#SITE#` was not found.';
