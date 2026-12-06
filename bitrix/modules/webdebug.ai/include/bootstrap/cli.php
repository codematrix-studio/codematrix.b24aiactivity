<?php

declare(strict_types=1);

namespace WD\AI\Bootstrap;

use Bitrix\Main\Loader as BxLoader;

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit(1);
}

define('WD_AI_CLI', true);
define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);

$_SERVER['DOCUMENT_ROOT'] = $DOCUMENT_ROOT = realpath(__DIR__ . '/../../../../..');

$arguments = $argv ?? $_SERVER['argv'] ?? [];
if (!is_array($arguments)) {
	$arguments = [];
}

$options = [];
$positional = [];
$booleanFlags = ['debug', 'verbose', 'cron', 'auto', 'help', 'delete', 'refresh', 'dry-run', 'trace', 'ru'];
$count = count($arguments);

for ($i = 1; $i < $count; $i++) {
	$argument = $arguments[$i];

	if ($argument === '--') {
		break;
	}

	if (!str_starts_with($argument, '--')) {
		$positional[] = $argument;
		continue;
	}

	$key = substr($argument, 2);
	$equalsPosition = strpos($key, '=');
	if ($equalsPosition !== false) {
		$options[substr($key, 0, $equalsPosition)] = substr(
			$key,
			$equalsPosition + 1
		);
		continue;
	}

	if (in_array($key, $booleanFlags, true)) {
		$options[$key] = true;
		continue;
	}

	if ($i + 1 < $count && !str_starts_with($arguments[$i + 1], '--')) {
		$i++;
		$options[$key] = $arguments[$i];
		continue;
	}

	$options[$key] = true;
}

$options['command'] ??= $positional[0] ?? '';
$options['arguments'] = array_slice($positional, 1);

$moduleId = basename(dirname(__DIR__, 2));
$site = isset($options['site']) ? (string)$options['site'] : null;
$lang = isset($options['lang']) ? trim((string)$options['lang']) : '';
$debug = (bool)($options['debug'] ?? false);
$verbose = (bool)($options['verbose'] ?? false);

if ($site !== null && $site !== '') {
	define('SITE_ID', $site);
}

if ($lang === '') {
	$lang = ($options['ru'] ?? false) === true ? 'ru' : 'en';
}

define('LANGUAGE_ID', $lang);

if ($debug || $verbose) {
	define('WD_AI_CLI_DEBUG', true);
}

if ($verbose) {
	define('WD_AI_CLI_VERBOSE', true);
}

define('WD_AI_CLI_CRON', (bool)($options['cron'] ?? false));
define('WD_AI_CLI_AUTO', (bool)($options['auto'] ?? false));

$userId = (int)($options['user'] ?? 0);
if ($userId > 0) {
	define('WD_AI_CLI_USER_ID', $userId);
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/interface/init_admin.php';

ignore_user_abort(true);
set_time_limit(0);
ini_set('display_errors', '0');
error_reporting(0);

while (ob_end_clean()) {
}

if (!BxLoader::includeSharewareModule($moduleId)) {
	fwrite(STDERR, "Module '{$moduleId}' is not installed.\n");
	exit(1);
}

return $options;
