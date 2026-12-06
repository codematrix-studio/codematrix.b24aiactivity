<?php

/**
 * Single CLI entrypoint.
 */

declare(strict_types=1);

namespace WD\AI\Cli;

use WD\AI\Audit\ExecutionContext;
use WD\AI\Cli\CommandTree;
use WD\AI\Container;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Support\Json;
use WD\AI\Localization\Loc;
use WD\AI\Bitrix\Module;
use WD\AI\Bitrix\User;
use WD\AI\ModuleTables;
use WD\AI\Provider\Secrets;
use WD\AI\Security\Exception\AccessDeniedException;
use WD\AI\Security\Exception\CommandNotFoundException;

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit(1);
}

/** @var array<string,mixed> $options */
$options = require_once __DIR__ . '/include/bootstrap/cli.php';
$container = new Container();

Loc::loadMessages(__FILE__);

$command = trim((string)($options['command'] ?? ''));
$help = (bool)($options['help'] ?? false);

$showHelp = static function (int $exitCode): never {
	$stream = $exitCode === 0 ? STDOUT : STDERR;
	fwrite(
		$stream,
		(string)Loc::getMessage('HELP')
	);
	exit($exitCode);
};

if ($help || $command === '') {
	$showHelp($command === '' ? 1 : 0);
}

if ($command === 'module:info') {
	$moduleId = WD_AI;
	$version = Module::getModuleVersion($moduleId) ?? 'unknown';

	fwrite(STDOUT, Loc::getMessage('MODULE_LABEL', ['#ID#' => $moduleId]) . "\n");
	fwrite(STDOUT, Loc::getMessage('VERSION_LABEL', ['#VERSION#' => $version]) . "\n");
	fwrite(STDOUT, Loc::getMessage('PHP_LABEL', ['#VERSION#' => PHP_VERSION]) . "\n");
	fwrite(STDOUT, Loc::getMessage('DOCUMENT_ROOT_LABEL', [
		'#PATH#' => $_SERVER['DOCUMENT_ROOT'] ?? '',
	]) . "\n");
	exit(0);
}

if ($command === 'db:update') {
	global $DB;

	if (!is_object($DB)) {
		fwrite(STDERR, Loc::getMessage('DB_UNAVAILABLE') . "\n");
		exit(1);
	}

	$schemaFile = __DIR__ . '/install/db/' . strtolower((string)$DB->type) . '/install.sql';

	if (!is_file($schemaFile)) {
		fwrite(STDERR, Loc::getMessage('SCHEMA_NOT_FOUND', ['#FILE#' => $schemaFile]) . "\n");
		exit(1);
	}

	$errors = $DB->RunSQLBatch($schemaFile);

	if ($errors !== false) {
		fwrite(STDERR, implode(PHP_EOL, $errors) . PHP_EOL);
		exit(1);
	}

	fwrite(STDOUT, Loc::getMessage('TABLES_UPDATED') . "\n");
	exit(0);
}

if ($command === 'tables:show') {
	fwrite(STDOUT, (new ModuleTables())->getSql());
	exit(0);
}

if ($command === 'tables:dump') {
	$tables = new ModuleTables();

	$schemaDir = __DIR__ . '/install/db/mysql';

	$written = file_put_contents($schemaDir . '/install.sql', $tables->getSql()) !== false
		&& file_put_contents($schemaDir . '/uninstall.sql', $tables->getUninstallSql()) !== false;

	if (!$written) {
		fwrite(STDERR, Loc::getMessage('SCHEMA_WRITE_FAILED') . "\n");
		exit(1);
	}

	fwrite(STDOUT, Loc::getMessage('SCHEMA_WRITTEN') . "\n");
	exit(0);
}

if ($command === 'commands:list') {
	$commands = $container->commandRegistry()->getCatalog();

	foreach ($commands as $item) {
		$mutating = ($item['mutating'] ?? true) === true;
		$mode = $mutating ? 'write' : 'read';
		$id = (string)($item['id'] ?? '');
		$group = (string)($item['group'] ?? '');
		$title = (string)($item['title'] ?? '');

		fwrite(STDOUT, sprintf("%-24s %-10s %-6s %s\n", $id, $group, $mode, $title));
	}

	exit(0);
}

if ($command === 'commands:all') {
	$registry = $container->commandRegistry();

	fwrite(
		STDOUT,
		Json::encode(
			[
				'commands' => $registry->getCatalog(),
				'groups' => $registry->getGroups(),
			],
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
		) . "\n"
	);
	exit(0);
}

if ($command === 'commands:tree') {
	fwrite(
		STDOUT,
		(new CommandTree())->render($container->commandRegistry()->getCatalog())
	);
	exit(0);
}

if ($command === 'commands:show') {
	/** @var array<int, string> $arguments */
	$arguments = is_array($options['arguments'] ?? null) ? $options['arguments'] : [];
	$id = (string)($arguments[0] ?? '');

	$registry = $container->commandRegistry();
	$target = $registry->get($id);

	if ($target === null) {
		fwrite(STDERR, Loc::getMessage('COMMAND_NOT_FOUND', ['#ID#' => $id]) . "\n");
		exit(1);
	}

	fwrite(
		STDOUT,
		Json::encode(
			$registry->describe($target),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
		) . "\n"
	);
	exit(0);
}

if ($command === 'commands:run') {
	/** @var array<int, string> $arguments */
	$arguments = is_array($options['arguments'] ?? null) ? $options['arguments'] : [];
	$id = (string)($arguments[0] ?? '');

	/** @var ?\CUser $USER */
	global $USER;

	$userId = (int)($options['user'] ?? 0);

	if ($userId > 0 && $USER instanceof \CUser) {
		$USER->Authorize($userId);
	}

	if (!User::isAdmin()) {
		fwrite(STDERR, Loc::getMessage('ADMIN_ONLY') . "\n");
		exit(1);
	}

	$params = Json::decode((string)($options['params'] ?? '{}'));

	if (!is_array($params)) {
		fwrite(STDERR, Loc::getMessage('PARAMS_JSON') . "\n");
		exit(1);
	}

	$mode = is_string($options['mode'] ?? null) ? $options['mode'] : '';

	if ($mode === '') {
		fwrite(STDERR, Loc::getMessage('MODE_REQUIRED') . "\n");
		exit(1);
	}

	$dryRun = (bool)($options['dry-run'] ?? false);
	$trace = (bool)($options['trace'] ?? false);

	if ($dryRun || $trace) {
		$report = $container->gateway()->debug(
			ExecutionContext::cli(User::getId() ?? 0),
			$id,
			$params,
			$mode,
			$dryRun
		);

		fwrite(
			STDOUT,
			Json::encode(
				$report,
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
			) . "\n"
		);
		exit(($report['error'] ?? null) === null ? 0 : 1);
	}

	try {
		$result = $container->gateway()->execute(
			ExecutionContext::cli(User::getId() ?? 0),
			$id,
			$params,
			$mode
		);
	} catch (CommandNotFoundException | CommandAccessDeniedException | AccessDeniedException | CommandException $error) {
		fwrite(STDERR, $error->getMessage() . "\n");
		exit(1);
	} catch (\InvalidArgumentException $error) {
		fwrite(STDERR, $error->getMessage() . "\n");
		exit(1);
	} catch (\Throwable $error) {
		fwrite(STDERR, Loc::getMessage('EXECUTION_FAILED', ['#ERROR#' => $error->getMessage()]) . "\n");
		exit(1);
	}

	fwrite(
		STDOUT,
		Json::encode(
			['command' => $id, 'result' => $result],
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
		) . "\n"
	);
	exit(0);
}

if ($command === 'provider:key') {
	/** @var array<int, string> $arguments */
	$arguments = is_array($options['arguments'] ?? null) ? $options['arguments'] : [];
	$id = (string)($arguments[0] ?? '');

	if ($id === '') {
		fwrite(
			STDERR,
			Loc::getMessage('KEY_USAGE') . "\n"
		);
		exit(1);
	}

	$manager = $container->providerManager();

	if (($options['delete'] ?? false) === true) {
		$manager->deleteKey($id);
		fwrite(STDOUT, Loc::getMessage('KEY_DELETED', ['#ID#' => $id]) . "\n");
		exit(0);
	}

	$inlineKey = is_string($options['key'] ?? null) ? trim($options['key']) : '';
	$fromEnv = is_string($options['from-env'] ?? null) ? $options['from-env'] : '';
	$fromFile = is_string($options['from-file'] ?? null) ? $options['from-file'] : '';

	if ($inlineKey !== '') {
		$key = $inlineKey;
	} elseif ($fromEnv !== '') {
		$value = getenv($fromEnv);
		$key = is_string($value) ? trim($value) : '';

		if ($key === '') {
			fwrite(STDERR, Loc::getMessage('ENV_EMPTY', ['#NAME#' => $fromEnv]) . "\n");
			exit(1);
		}
	} elseif ($fromFile !== '') {
		if (!is_file($fromFile) || !is_readable($fromFile)) {
			fwrite(STDERR, Loc::getMessage('KEY_FILE_UNREADABLE', ['#FILE#' => $fromFile]) . "\n");
			exit(1);
		}

		$key = trim((string)file_get_contents($fromFile));
	} else {
		$interactive = stream_isatty(STDIN);

		if ($interactive) {
			fwrite(STDERR, Loc::getMessage('KEY_PROMPT', ['#ID#' => $id]));
		}

		$line = fgets(STDIN);
		$key = $line === false ? '' : trim($line);

		if (!$interactive && trim((string)stream_get_contents(STDIN)) !== '') {
			fwrite(STDERR, Loc::getMessage('KEY_SINGLE_LINE') . "\n");
			exit(1);
		}
	}

	if (!Secrets::isValidKey($key)) {
		fwrite(STDERR, Loc::getMessage('KEY_INVALID') . "\n");
		exit(1);
	}

	try {
		if ($manager->getInstance($id) === null) {
			fwrite(STDERR, Loc::getMessage('INTEGRATION_NOT_FOUND', ['#ID#' => $id]) . "\n");
			exit(1);
		}

		$manager->saveKey($id, $key);
	} catch (\InvalidArgumentException | \RuntimeException $error) {
		fwrite(STDERR, $error->getMessage() . "\n");
		exit(1);
	}

	fwrite(STDOUT, Loc::getMessage('KEY_SAVED', ['#ID#' => $id]) . "\n");
	exit(0);
}

if ($command === 'provider:check') {
	/** @var array<int, string> $arguments */
	$arguments = is_array($options['arguments'] ?? null) ? $options['arguments'] : [];
	$id = (string)($arguments[0] ?? '');

	try {
		$response = $container->providerClient()->chat(
			[['content' => Loc::getMessage('PROBE_PROMPT'), 'role' => 'user']],
			ExecutionContext::cli(User::getId() ?? 0),
			[],
			$id === '' ? null : $id
		);
	} catch (\Throwable $error) {
		fwrite(STDERR, $error->getMessage() . "\n");
		exit(1);
	}

	fwrite(
		STDOUT,
		Json::encode(
			[
				'finish_reason' => $response->finishReason,
				'text' => $response->text,
				'tool_calls' => $response->toolCalls,
				'usage' => $response->usage,
			],
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
		) . "\n"
	);
	exit(0);
}

if ($command === 'provider:models') {
	/** @var array<int, string> $arguments */
	$arguments = is_array($options['arguments'] ?? null) ? $options['arguments'] : [];
	$id = (string)($arguments[0] ?? '');

	if ($id === '') {
		fwrite(STDERR, Loc::getMessage('MODELS_USAGE') . "\n");
		exit(1);
	}

	$refresh = ($options['refresh'] ?? false) === true;

	try {
		$models = $container->modelCatalog()->get($id, $refresh);
	} catch (\InvalidArgumentException | \RuntimeException $error) {
		fwrite(STDERR, $error->getMessage() . "\n");
		exit(1);
	}

	fwrite(
		STDOUT,
		Json::encode(
			['integration' => $id, 'models' => $models],
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
		) . "\n"
	);
	exit(0);
}

fwrite(STDERR, Loc::getMessage('UNKNOWN_COMMAND', ['#COMMAND#' => $command]) . "\n\n");
$showHelp(1);
