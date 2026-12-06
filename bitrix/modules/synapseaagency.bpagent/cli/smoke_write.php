<?php
/**
 * Дымовой тест записи. Работает с самого сервера портала.
 *
 *   php cli/smoke_write.php --root=/home/bitrix/ext_www/portal \
 *       --url=https://portal/bitrix/tools/synapseaagency.bpagent/gateway.php \
 *       --token=... \
 *       --document-type=DYNAMIC_1046 \
 *       --insecure
 *
 * Проверяет полный цикл через HTTP: создание, чтение, стабильность хэша,
 * запись, отклонение записи со старым хэшем, версии, откат.
 *
 * Тест работает ТОЛЬКО на шаблоне, который создал сам. Существующие шаблоны
 * не трогаются — иначе первый прогон на портале с боевыми данными стал бы
 * последним.
 *
 * Версия на PHP есть потому, что коробочный портал обычно закрыт от внешней
 * сети, а Python на нём не стоит. Тот же тест на Python лежит в
 * scripts/smoke_write.py — для запуска с рабочей машины.
 */

if (PHP_SAPI !== 'cli')
{
	http_response_code(404);
	exit;
}

$args = [];
foreach (array_slice($argv, 1) as $arg)
{
	if (preg_match('/^--([\w-]+)(?:=(.*))?$/', $arg, $m))
	{
		$args[$m[1]] = $m[2] ?? '1';
	}
}

foreach (['url', 'token', 'document-type'] as $required)
{
	if (empty($args[$required]))
	{
		fwrite(STDERR, "нужен --{$required}\n");
		exit(1);
	}
}

$base = rtrim($args['url'], '/');
$token = $args['token'];
$insecure = isset($args['insecure']);
$documentType = $args['document-type'];
$keep = isset($args['keep']);

// Правильный путь для портала с собственным сертификатом: указать
// CA-бандл, а не отключать проверку целиком.
$GLOBALS['cainfo'] = $args['cainfo'] ?? null;

$passed = 0;
$failed = [];

/**
 * Вызов шлюза. Возвращает [код, разобранное тело].
 *
 * Запись идёт POST с заголовком X-HTTP-Method-Override, а не настоящим PUT.
 * Причина в платформе: на Битрикс24 в коробке модуль WebDAV перехватывает
 * PUT для всего сайта и отвечает 401 с пустым телом, не доходя до скрипта.
 * Видно это только по заголовкам X-WebDAV-Status и X-Dav-Powered-By, а по
 * коду ответа выглядит как отказ авторизации — при полностью рабочем ключе.
 *
 * Настоящий PUT шлюз тоже понимает, если WebDAV на портале выключен, но
 * рассчитывать на это нельзя.
 */
function call(string $method, string $path, ?array $body = null, array $headers = []): array
{
	if ($method === 'PUT')
	{
		$method = 'POST';
		$headers[] = 'X-HTTP-Method-Override: PUT';
	}

	[$status, $decoded, $raw] = request($method, $path, $body, $headers);

	if (!is_array($decoded))
	{
		fwrite(STDERR, "ответ не JSON (код {$status}):\n" . substr($raw, 0, 400) . "\n");
		exit(1);
	}

	return [$status, $decoded];
}

function request(string $method, string $path, ?array $body, array $headers): array
{
	global $base, $token, $insecure;

	$ch = curl_init($base . $path);
	curl_setopt_array($ch, [
		CURLOPT_CUSTOMREQUEST => $method,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT => 120,
		CURLOPT_HTTPHEADER => array_merge(
			['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
			$headers
		),
	]);

	if ($body !== null)
	{
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
	}

	if ($insecure)
	{
		// Отключение проверки TLS разрешено только для loopback.
		//
		// В заголовке Authorization уходит ключ на правку бизнес-процессов.
		// С выключенной проверкой сертификата на произвольном адресе его
		// можно перехватить, и флаг «для удобства отладки» превращается в
		// канал утечки. На 127.0.0.1 перехватывать нечего, а именно там
		// тест и запускают — с самого сервера портала.
		$host = parse_url($base, PHP_URL_HOST) ?? '';

		if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true))
		{
			fwrite(STDERR,
				"--insecure разрешён только для loopback, получено: {$host}\n"
				. "Для портала с самоподписанным сертификатом укажите CA-бандл\n"
				. "через --cainfo=/путь/к/ca.pem либо обращайтесь на 127.0.0.1\n"
				. "с заголовком Host.\n"
			);
			exit(1);
		}

		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
	}

	if (!empty($GLOBALS['cainfo']))
	{
		curl_setopt($ch, CURLOPT_CAINFO, $GLOBALS['cainfo']);
	}

	$raw = curl_exec($ch);
	$status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$error = curl_error($ch);
	curl_close($ch);

	if ($raw === false)
	{
		fwrite(STDERR, "curl не смог: {$error}\n");
		exit(1);
	}

	return [$status, json_decode($raw, true), trim($raw)];
}

function check(string $name, bool $condition, string $detail = ''): void
{
	global $passed, $failed;

	if ($condition)
	{
		$passed++;
		fwrite(STDOUT, "  ok     {$name}\n");
	}
	else
	{
		$failed[] = [$name, $detail];
		fwrite(STDOUT, "  ПРОВАЛ {$name}" . ($detail !== '' ? "  {$detail}" : '') . "\n");
	}
}

function brief($value, int $limit = 200): string
{
	return substr(json_encode($value, JSON_UNESCAPED_UNICODE), 0, $limit);
}

// ------------------------------------------------------------------- прогон

fwrite(STDOUT, "\nсвязь\n");
[$status, $ping] = call('GET', '/ping');
check('ping отвечает', $status === 200 && !empty($ping['ok']), brief($ping));

if ($status !== 200)
{
	report();
}

fwrite(STDOUT, '  права ключа: ' . implode(', ', $ping['scopes'] ?? []) . "\n");

fwrite(STDOUT, "\nсоздание тестового шаблона\n");
[$status, $created] = call('POST', '/templates', [
	'name' => 'АВТОТЕСТ шлюза, можно удалять',
	'document_type' => $documentType,
	'auto_execute' => 0,
	'tree' => [[
		'Type' => 'SequentialWorkflowActivity',
		'Name' => 'Template',
		'Properties' => ['Title' => 'исходное состояние'],
		'Children' => [],
	]],
	'variables' => [],
	'constants' => [],
	'parameters' => [],
]);

check('шаблон создан', $status === 201 && !empty($created['id']), brief($created));

$id = (int)($created['id'] ?? 0);
if ($id <= 0)
{
	report();
}

fwrite(STDOUT, "  id = {$id}\n");

fwrite(STDOUT, "\nчтение\n");
[, $fetched] = call('GET', "/templates/{$id}");
check('hash присутствует', !empty($fetched['hash']));
check('дерево вернулось', !empty($fetched['tree']));
check(
	'корень распознан',
	($fetched['dialect']['root_kind'] ?? '') === 'sequential',
	brief($fetched['dialect'] ?? null)
);

$firstHash = $fetched['hash'] ?? '';

fwrite(STDOUT, "\nхэш стабилен между вызовами\n");
[, $again] = call('GET', "/templates/{$id}");
check(
	'хэш не плавает',
	($again['hash'] ?? '') === $firstHash,
	substr($firstHash, 0, 16) . ' против ' . substr($again['hash'] ?? '', 0, 16)
);

fwrite(STDOUT, "\nзапись\n");
$tree = $fetched['tree'];
$tree[0]['Properties']['Title'] = 'правка из дымового теста';

[$status, $written] = call('PUT', "/templates/{$id}", [
	'tree' => $tree,
	'comment' => 'дымовой тест',
], ['If-Match: ' . $firstHash]);

check('запись прошла', $status === 200 && !empty($written['version_id']), brief($written));
check('хэш изменился', ($written['hash'] ?? '') !== $firstHash);

$versionId = (int)($written['version_id'] ?? 0);

fwrite(STDOUT, "\nправка доехала\n");
[, $after] = call('GET', "/templates/{$id}");
check(
	'заголовок обновился',
	($after['tree'][0]['Properties']['Title'] ?? '') === 'правка из дымового теста',
	brief($after['tree'][0]['Properties']['Title'] ?? null)
);

fwrite(STDOUT, "\nзапись со старым хэшем должна быть отклонена\n");
[$status, $conflict] = call('PUT', "/templates/{$id}", [
	'tree' => $tree,
	'comment' => 'должен быть конфликт',
], ['If-Match: ' . $firstHash]);

check(
	'конфликт пойман',
	$status === 409 && ($conflict['error']['code'] ?? '') === 'CONFLICT',
	"код {$status}, " . brief($conflict, 120)
);

fwrite(STDOUT, "\nзапись без If-Match должна быть отклонена\n");
[$status, $noMatch] = call('PUT', "/templates/{$id}", [
	'tree' => $tree,
	'comment' => 'без If-Match',
]);

check(
	'запись без If-Match запрещена',
	$status === 428,
	"код {$status}, " . brief($noMatch, 120)
);

fwrite(STDOUT, "\nверсии\n");
[, $versions] = call('GET', "/templates/{$id}/versions");
$items = $versions['items'] ?? [];
check('снимок сохранён', count($items) >= 1, 'снимков ' . count($items));
check(
	'дата не схлопнулась в объект',
	is_string($items[0]['CREATED_AT'] ?? null),
	brief($items[0]['CREATED_AT'] ?? null)
);

if (!$keep && $versionId > 0)
{
	fwrite(STDOUT, "\nоткат\n");
	[$status, $restored] = call('POST', "/templates/{$id}/restore", ['version_id' => $versionId], ['If-Match: ' . $after['hash']]);
	check('откат выполнен', $status === 200 && !empty($restored['backup_version_id']), brief($restored));

	[, $back] = call('GET', "/templates/{$id}");
	check(
		'состояние вернулось',
		($back['tree'][0]['Properties']['Title'] ?? '') === 'исходное состояние',
		brief($back['tree'][0]['Properties']['Title'] ?? null)
	);
}

fwrite(STDOUT, "\nсправочник\n");
[$status, $users] = call('GET', '/users?limit=3');
check('справочник отвечает', $status === 200 && isset($users['items']), brief($users, 160));

fwrite(STDOUT, "\nтестовый шаблон #{$id} остался на портале, удалите его из интерфейса\n");
report();

function report(): void
{
	global $passed, $failed;

	$line = str_repeat('-', 62);
	fwrite(STDOUT, "\n{$line}\n");
	fwrite(STDOUT, sprintf("пройдено %d, провалено %d\n", $passed, count($failed)));

	foreach ($failed as [$name, $detail])
	{
		fwrite(STDOUT, "  {$name}: {$detail}\n");
	}

	fwrite(STDOUT, "{$line}\n\n");
	exit($failed ? 1 : 0);
}
