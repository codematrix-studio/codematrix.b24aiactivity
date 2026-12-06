<?php
/**
 * Подъём ядра для консольных скриптов.
 *
 * Корень портала не вычисляется от __DIR__. На боевых установках каталог
 * bitrix/modules нередко общий для нескольких сайтов через симлинк, и тогда
 * __DIR__ указывает не туда, где лежит нужный DOCUMENT_ROOT. Ошибка при этом
 * выглядит безобидно — просто «файл не найден» с удвоенным путём.
 *
 * Порядок поиска: явный --root, затем переменная окружения BITRIX_ROOT,
 * затем догадка от __DIR__ как последнее средство. В любом случае наличие
 * пролога проверяется до подключения.
 */

if (PHP_SAPI !== 'cli')
{
	http_response_code(404);
	exit;
}

/**
 * @param array $args разобранные аргументы командной строки
 */
function bpagent_bootstrap(array $args): void
{
	$candidates = [];

	if (array_key_exists('root', $args))
	{
		$explicitRoot = rtrim((string)$args['root'], '/');
		if ($explicitRoot === '' || !is_file($explicitRoot . '/bitrix/modules/main/include/prolog_before.php'))
		{
			fwrite(STDERR, "указанный --root не содержит портал Bitrix; другой корень не выбирался\n");
			exit(1);
		}
		$candidates['--root'] = $explicitRoot;
	}

	if ($env = getenv('BITRIX_ROOT'))
	{
		$candidates['BITRIX_ROOT'] = rtrim($env, '/');
	}

	// Догадка: .../<root>/bitrix/modules/synapseaagency.bpagent/cli
	$candidates['по расположению скрипта'] = dirname(__DIR__, 4);

	$root = null;
	$tried = [];

	foreach ($candidates as $source => $path)
	{
		$prolog = $path . '/bitrix/modules/main/include/prolog_before.php';
		$tried[] = "  {$source}: {$path}";

		if (is_file($prolog))
		{
			$root = $path;
			break;
		}
	}

	if ($root === null)
	{
		fwrite(STDERR, "не найден корень портала. Проверены пути:\n");
		fwrite(STDERR, implode("\n", $tried) . "\n\n");
		fwrite(STDERR, "Укажите явно: --root=/home/bitrix/ext_www/portal.example.com\n");
		fwrite(STDERR, "Это нужно, когда bitrix/modules общий для нескольких сайтов.\n");
		exit(1);
	}

	$_SERVER['DOCUMENT_ROOT'] = $root;

	if (!defined('NO_KEEP_STATISTIC'))
	{
		define('NO_KEEP_STATISTIC', true);
	}
	if (!defined('NOT_CHECK_PERMISSIONS'))
	{
		define('NOT_CHECK_PERMISSIONS', true);
	}

	require_once $root . '/bitrix/modules/main/include/prolog_before.php';

	if (!\Bitrix\Main\Loader::includeModule('synapseaagency.bpagent'))
	{
		fwrite(STDERR, "модуль synapseaagency.bpagent не установлен на портале {$root}\n");
		exit(1);
	}

	fwrite(STDOUT, "портал: {$root}\n\n");
}

/**
 * Разобрать --ключ=значение.
 */
function bpagent_args(array $argv, int $offset = 1): array
{
	$args = [];
	foreach (array_slice($argv, $offset) as $arg)
	{
		if (preg_match('/^--([\w-]+)(?:=(.*))?$/', $arg, $m))
		{
			$args[$m[1]] = $m[2] ?? '1';
		}
	}

	return $args;
}
