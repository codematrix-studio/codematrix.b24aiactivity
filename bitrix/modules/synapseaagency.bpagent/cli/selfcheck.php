<?php
/**
 * Самопроверка кодека на боевых данных.
 *
 *   php /bitrix/modules/synapseaagency.bpagent/cli/selfcheck.php
 *   php /bitrix/modules/synapseaagency.bpagent/cli/selfcheck.php --limit=200 --verbose
 *
 * Прогоняет каждый шаблон портала через полный цикл преобразования —
 * распаковка, вывод в JSON, разбор обратно, упаковка — и сравнивает
 * результат с исходником. Ничего не пишет.
 *
 * Запускать это надо до выдачи первого ключа на запись. Кодек проверен
 * на 31 шаблоне разработки, но диалекты формата отличаются от портала к
 * порталу, и убедиться, что на конкретной инсталляции ничего не теряется,
 * дешевле заранее, чем по факту испорченного процесса согласования.
 */

require_once __DIR__ . '/bootstrap.php';

use Bitrix\Main\Application;
use Synapsea\BpAgent\Codec;
use Synapsea\BpAgent\Db;
use Synapsea\BpAgent\Validator;

$args = bpagent_args($argv);
bpagent_bootstrap($args);

$limit = isset($args['limit']) ? (int)$args['limit'] : 0;
$verbose = isset($args['verbose']);

$connection = Application::getConnection();

$sql = 'SELECT ID, NAME, DOCUMENT_TYPE, AUTO_EXECUTE, ' . Db::templateSelectColumns() . '
        FROM b_bp_workflow_template ORDER BY ID';
if ($limit > 0)
{
	$sql .= ' LIMIT ' . $limit;
}

$stats = [
	'total' => 0,
	'roots' => [],
	'inner_ok' => 0,
	'inner_bad' => [],
	'json_ok' => 0,
	'json_bad' => [],
	'compressed_same' => 0,
	'empty' => 0,
	'unknown_root' => [],
	'oversize' => [],
	'with_errors' => 0,
];

$result = $connection->query($sql);

while ($row = $result->fetch())
{
	// Снимаем явное hex-представление PostgreSQL до разбора.
	$row = Db::normalizeRow($row);

	$stats['total']++;
	$id = (int)$row['ID'];

	$raw = $row['TEMPLATE'];
	if ($raw === null || $raw === '')
	{
		$stats['empty']++;
		continue;
	}

	// --- слой 1: serialize. Ловит потерю данных.
	try
	{
		$plain = Codec::inflate($raw);
		$tree = Codec::decodeColumn($raw);
	}
	catch (\Throwable $e)
	{
		$stats['inner_bad'][] = [$id, 'не распаковался: ' . $e->getMessage()];
		continue;
	}

	if (serialize($tree) === $plain)
	{
		$stats['inner_ok']++;
	}
	else
	{
		$stats['inner_bad'][] = [$id, 'serialize не совпал'];
	}

	// --- слой 2: сжатые байты. Справочно, не критерий.
	// Разные сборки zlib на одном уровне 9 дают разный вывод, поэтому
	// расхождение здесь ошибкой не считается.
	if (Codec::encodeColumn($tree) === $raw)
	{
		$stats['compressed_same']++;
	}

	// --- слой 3: полный цикл через JSON. Главная проверка.
	$renumbered = 0;
	$json = Codec::treeToJson($tree);
	$back = Codec::treeFromJson(json_decode(json_encode($json, JSON_UNESCAPED_UNICODE), true), $renumbered);

	if ($back === $tree)
	{
		$stats['json_ok']++;
	}
	else
	{
		$stats['json_bad'][] = [$id, (string)$row['NAME'], firstDiff($tree, $back)];
	}

	// --- тип корня
	$rootType = $tree[0]['Type'] ?? '(нет)';
	$stats['roots'][$rootType] = ($stats['roots'][$rootType] ?? 0) + 1;

	if (!in_array($rootType, Codec::KNOWN_ROOTS, true))
	{
		$stats['unknown_root'][] = [$id, $rootType];
	}

	// --- потолок колонки. VARIABLES и PARAMETERS это blob на 65 535 байт.
	foreach (['VARIABLES' => 65535, 'PARAMETERS' => 65535] as $column => $cap)
	{
		$size = strlen((string)$row[$column]);
		if ($size > $cap * 0.9)
		{
			$stats['oversize'][] = [$id, $column, $size, $cap];
		}
	}

	// --- структурная валидация
	$validation = (new Validator(
		$tree,
		Codec::decodeColumn($row['VARIABLES']) ?: [],
		Codec::decodeColumn($row['CONSTANTS']) ?: [],
		Codec::decodeColumn($row['PARAMETERS']) ?: []
	))->run();

	if (!$validation['ok'])
	{
		$stats['with_errors']++;
		if ($verbose)
		{
			fwrite(STDOUT, "#{$id} {$row['NAME']}\n");
			foreach ($validation['errors'] as $error)
			{
				fwrite(STDOUT, "    {$error['code']} {$error['path']} — {$error['message']}\n");
			}
		}
	}
}

report($stats);

function report(array $s): void
{
	$line = str_repeat('-', 62);

	fwrite(STDOUT, "\n{$line}\nСамопроверка кодека\n{$line}\n");
	fwrite(STDOUT, sprintf("шаблонов всего            %d\n", $s['total']));
	fwrite(STDOUT, sprintf("пустых (нечего проверять) %d\n", $s['empty']));

	fwrite(STDOUT, "\nтипы корней:\n");
	foreach ($s['roots'] as $type => $count)
	{
		fwrite(STDOUT, sprintf("    %-36s %d\n", $type, $count));
	}

	$checked = $s['total'] - $s['empty'];

	fwrite(STDOUT, "\nслой serialize (потеря данных):\n");
	fwrite(STDOUT, sprintf("    совпало   %d из %d\n", $s['inner_ok'], $checked));

	fwrite(STDOUT, "\nполный цикл через JSON (главная проверка):\n");
	fwrite(STDOUT, sprintf("    совпало   %d из %d\n", $s['json_ok'], $checked));

	fwrite(STDOUT, "\nсжатые байты (справочно, расхождение не ошибка):\n");
	fwrite(STDOUT, sprintf("    совпало   %d из %d\n", $s['compressed_same'], $checked));

	if ($s['inner_bad'])
	{
		fwrite(STDOUT, "\nНЕ РАСПАКОВАЛОСЬ ИЛИ ПОТЕРЯЛОСЬ:\n");
		foreach ($s['inner_bad'] as [$id, $why])
		{
			fwrite(STDOUT, "    #{$id}  {$why}\n");
		}
	}

	if ($s['json_bad'])
	{
		fwrite(STDOUT, "\nЦИКЛ ЧЕРЕЗ JSON НЕ СОШЁЛСЯ — писать в эти шаблоны нельзя:\n");
		foreach ($s['json_bad'] as [$id, $name, $where])
		{
			fwrite(STDOUT, "    #{$id} {$name}\n        {$where}\n");
		}
	}

	if ($s['unknown_root'])
	{
		fwrite(STDOUT, "\nНЕИЗВЕСТНЫЙ ТИП КОРНЯ:\n");
		foreach ($s['unknown_root'] as [$id, $type])
		{
			fwrite(STDOUT, "    #{$id}  {$type}\n");
		}
	}

	if ($s['oversize'])
	{
		fwrite(STDOUT, "\nБЛИЗКО К ПОТОЛКУ КОЛОНКИ (blob = 65 535 байт):\n");
		foreach ($s['oversize'] as [$id, $column, $size, $cap])
		{
			fwrite(STDOUT, sprintf("    #%d  %s  %d из %d байт\n", $id, $column, $size, $cap));
		}
	}

	fwrite(STDOUT, sprintf("\nшаблонов со структурными ошибками: %d\n", $s['with_errors']));
	fwrite(STDOUT, "(это находки в самих шаблонах, а не проблемы кодека;\n");
	fwrite(STDOUT, " запустите с --verbose, чтобы увидеть подробности)\n");

	$fatal = $s['inner_bad'] || $s['json_bad'];

	fwrite(STDOUT, "\n{$line}\n");
	fwrite(STDOUT, $fatal
		? "ИТОГ: есть расхождения. Ключи на запись выдавать рано.\n"
		: "ИТОГ: расхождений нет, преобразование ничего не теряет.\n");
	fwrite(STDOUT, "{$line}\n\n");

	exit($fatal ? 1 : 0);
}

/**
 * Где именно разошлось. Без этого отчёт «не совпало» бесполезен.
 *
 * Сравнение обязано учитывать порядок ключей и их тип. Оператор === для
 * массивов в PHP считает разными и [a,b] против [b,a], и ['0'=>x] против
 * [0=>x]. Проверка через array_key_exists обе разницы пропускает и молча
 * возвращает «отличий нет» там, где они есть.
 */
function firstDiff($a, $b, string $path = ''): string
{
	if (is_array($a) && is_array($b))
	{
		$keysA = array_keys($a);
		$keysB = array_keys($b);

		if (count($keysA) !== count($keysB))
		{
			$lost = array_diff($keysA, $keysB);
			$extra = array_diff($keysB, $keysA);

			if ($lost)
			{
				return "{$path}: пропали ключи " . implode(', ', array_slice($lost, 0, 5));
			}

			return "{$path}: появились лишние ключи " . implode(', ', array_slice($extra, 0, 5));
		}

		if ($keysA !== $keysB)
		{
			// Либо порядок, либо тип ключа. Различаем: === на массивах
			// ключей ловит и то и другое, == только состав.
			if ($keysA == $keysB)
			{
				foreach ($keysA as $i => $key)
				{
					if ($key !== $keysB[$i])
					{
						return sprintf(
							'%s: ключ %s сменил тип — был %s, стал %s',
							$path,
							var_export($key, true),
							gettype($key),
							gettype($keysB[$i])
						);
					}
				}
			}

			return sprintf(
				"%s: порядок ключей изменился\n            было:  %s\n            стало: %s",
				$path,
				implode(', ', array_slice($keysA, 0, 8)),
				implode(', ', array_slice($keysB, 0, 8))
			);
		}

		foreach ($a as $key => $value)
		{
			$diff = firstDiff($value, $b[$key], "{$path}/{$key}");
			if ($diff !== '')
			{
				return $diff;
			}
		}

		return '';
	}

	if ($a === $b)
	{
		return '';
	}

	if ($a == $b)
	{
		return sprintf(
			'%s: значение сменило тип — было %s, стало %s',
			$path,
			gettype($a),
			gettype($b)
		);
	}

	return sprintf(
		'%s: было %s(%s), стало %s(%s)',
		$path,
		gettype($a),
		mb_strimwidth(var_export($a, true), 0, 40, '…'),
		gettype($b),
		mb_strimwidth(var_export($b, true), 0, 40, '…')
	);
}
