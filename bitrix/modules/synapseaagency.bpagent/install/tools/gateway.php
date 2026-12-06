<?php
/**
 * Точка входа шлюза.
 *
 * Ставится в /bitrix/tools/synapseaagency.bpagent/gateway.php. Пути вида
 * /bitrix/tools/synapseaagency.bpagent/gateway.php/templates/934 разбираются через
 * PATH_INFO; если веб-сервер его не отдаёт, работает ?route=/templates/934.
 *
 * Ядро поднимается без пролога: нам не нужны ни сессия, ни права текущего
 * пользователя, ни шаблон сайта. Авторизация здесь своя, по ключу.
 */

define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('DisableEventsCheck', true);
define('BX_SECURITY_SHOW_MESSAGE', true);
define('NO_AGENT_CHECK', true);

require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Loader;
use Synapsea\BpAgent\Http;
use Synapsea\BpAgent\Router;

// IncludeModuleEx вместо IncludeModule: он различает установленный модуль,
// демо-режим и истёкший демо-режим. Обычный IncludeModule на истёкшем триале
// просто вернёт false, и клиент получит невнятную ошибку подключения вместо
// объяснения, что срок закончился.
$state = CModule::IncludeModuleEx('synapseaagency.bpagent');

if ($state === MODULE_DEMO_EXPIRED)
{
	require_once $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/synapseaagency.bpagent/lib/Http.php';

	Http::error(
		'FORBIDDEN',
		'срок демо-режима модуля истёк — работа через шлюз недоступна до покупки лицензии'
	);
	exit;
}

if ($state !== MODULE_INSTALLED && $state !== MODULE_DEMO)
{
	http_response_code(500);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(
		['error' => ['code' => 'INTERNAL', 'message' => 'модуль шлюза не подключён']],
		JSON_UNESCAPED_UNICODE
	);
	exit;
}

if (!Loader::includeModule('bizproc'))
{
	Http::error('INTERNAL', 'модуль бизнес-процессов недоступен');
	exit;
}

(new Router())->handle();

// Пролог не завершался, эпилог не нужен: ответ уже отдан как JSON,
// и любой вывод после него сломает разбор на клиенте.
exit;
