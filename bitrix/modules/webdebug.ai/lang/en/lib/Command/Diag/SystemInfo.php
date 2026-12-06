<?php

$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_TITLE'] = 'System information';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_DESCRIPTION'] = 'Returns environment parameters: DOCUMENT_ROOT, disk quota, PHP version, SAPI, OS, timezone, host, memory, temporary directory, key ini settings, PHP extensions, OPcache state, the SSL certificate and the domain registration expiry date of the current site.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_HINT_QUOTA'] = '`DISK_QUOTA` is free/total, for example `35.5Gb/57.7Gb`.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_HINT_ROOT'] = 'DOCUMENT_ROOT is the site root used by all file commands.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_HINT_DOMAIN'] = '`DOMAIN` is the current site domain, its registration expiry (`EXPIRES`), days left (`DAYS_LEFT`) and a lookup error when the data is unavailable.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_HINT_PHP'] = '`PHP` contains `EXTENSIONS`, `INI` and `OPCACHE`; this block is enough to check PHP limits and cache.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_HINT_SSL'] = '`SSL` checks the HTTPS certificate of the current site domain: `VALID`, `DAYS_LEFT`, `VALID_FROM`, `VALID_TO`, `ISSUER`, `SUBJECT` and `ERROR`.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_ACCESS'] = 'Insufficient permissions to get system information.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_DOMAIN'] = 'Failed to determine the current site domain.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_DOMAIN_CONNECT'] = 'Failed to connect to the WHOIS server.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_DOMAIN_EXPIRY'] = 'Failed to determine the domain registration expiry date.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_DOMAIN_HTTP'] = 'The RDAP request failed.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_SSL_DOMAIN'] = 'Failed to determine the current site domain.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_SSL_OPENSSL'] = 'The OpenSSL extension is unavailable.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_SSL_CONNECT'] = 'Failed to connect to the site over HTTPS.';
$MESS['WD_AI_COMMAND_DIAG_SYSTEM_INFO_ERROR_SSL_CERTIFICATE'] = 'The certificate was not received.';
