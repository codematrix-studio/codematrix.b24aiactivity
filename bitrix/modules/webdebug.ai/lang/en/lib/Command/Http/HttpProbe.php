<?php

$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_TITLE'] = 'Probe path availability';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_DESCRIPTION'] = 'HEAD/GET checks for own domain paths: status, Content-Type, redirects, and security headers.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_PARAM_PATHS'] = 'Paths from the site root, for example `/.env` or `/bitrix/backup/`.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_PARAM_SITE_ID'] = 'Site ID; the default site is used when omitted.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_PARAM_METHOD'] = 'Probe method: head or get.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_PARAM_TIMEOUT'] = 'Request timeout in seconds.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_HINT_OWN_DOMAIN'] = 'Only domains of the current site are checked.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_HINT_HEAD'] = 'HEAD does not download the body; retry with `method=get` on 405/501.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_HINT_GIT'] = 'Typical targets: `/.git/config`, `/.env`, `/bitrix/backup/`, `/upload/`, `/bitrix/license_key.php`, `/bitrix/modules/main/include.php`.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_HINT_NOT_PROOF'] = 'Status 200 means HTTP availability, not guaranteed content.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_ERROR_ACCESS'] = 'Insufficient permissions to probe availability.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_ERROR_PATHS'] = 'Paths are missing.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_ERROR_PATH'] = 'A path must start with `/` and must not contain `..`.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_ERROR_SITE'] = 'Site not found.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_ERROR_DOMAIN'] = 'Domain is missing or does not belong to the site.';
$MESS['WD_AI_COMMAND_HTTP_HTTP_PROBE_ERROR_STATUS'] = 'The server returned no status.';
