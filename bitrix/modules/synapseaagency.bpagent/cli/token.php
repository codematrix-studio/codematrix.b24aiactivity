<?php
/**
 * Выпуск ключа доступа.
 *
 *   php /bitrix/modules/synapseaagency.bpagent/cli/token.php issue \
 *       --title="Claude, премии" \
 *       --scopes=templates:read,templates:write \
 *       --document-types=DYNAMIC_1046 \
 *       --template-ids=934,2787
 *
 *   php /bitrix/modules/synapseaagency.bpagent/cli/token.php list
 *   php /bitrix/modules/synapseaagency.bpagent/cli/token.php revoke --id=3
 *
 * Только из консоли. Скрипт, выдающий ключи на правку боевых
 * бизнес-процессов, не должен быть доступен по HTTP ни при какой
 * конфигурации веб-сервера.
 *
 * Если bitrix/modules общий для нескольких сайтов, портал надо назвать
 * явно через --root: ключ выпускается в базу конкретного портала.
 */

require_once __DIR__ . '/bootstrap.php';

use Synapsea\BpAgent\Auth;
use Synapsea\BpAgent\Input;
use Synapsea\BpAgent\Model\TokenTable;

$command = $argv[1] ?? 'help';
$args = bpagent_args($argv, 2);

if ($command === 'help')
{
	fwrite(STDOUT, "команды: issue, list, revoke\n");
	exit;
}

bpagent_bootstrap($args);

try
{
	switch ($command)
	{
		case 'issue':
			issueToken($args);
			break;

		case 'list':
			listTokens();
			break;

		case 'revoke':
			revokeToken(Input::positiveId($args['id'] ?? null));
			break;

		default:
			fwrite(STDOUT, "команды: issue, list, revoke\n");
	}
}
catch (\Throwable $e)
{
	fwrite(STDERR, $e->getMessage() . "\n");
	exit(1);
}

function issueToken(array $args): void
{
	$title = trim((string)($args['title'] ?? ''));
	if ($title === '')
	{
		fwrite(STDERR, "нужен --title: по нему потом искать ключ в журнале\n");
		exit(1);
	}

	$scopes = array_values(array_filter(array_map(
		'trim',
		explode(',', (string)($args['scopes'] ?? Auth::SCOPE_READ))
	)));

	$unknown = array_diff($scopes, Auth::ALL_SCOPES);
	if ($unknown)
	{
		fwrite(STDERR, 'неизвестные права: ' . implode(', ', $unknown) . "\n");
		fwrite(STDERR, 'допустимые: ' . implode(', ', Auth::ALL_SCOPES) . "\n");
		exit(1);
	}

	if (in_array(Auth::SCOPE_WRITE_CODE, $scopes, true))
	{
		fwrite(STDOUT, "\n  ВНИМАНИЕ: право templates:write_code разрешает менять ExecuteCode,\n");
		fwrite(STDOUT, "  то есть заливать произвольный PHP, который выполнится на этом сервере.\n");
		fwrite(STDOUT, "  Выдавайте его только если это действительно нужно.\n\n");
	}

	$documentTypes = Input::documentTypes((string)($args['document-types'] ?? ''));

	$templateIds = Input::idList((string)($args['template-ids'] ?? ''));

	if (!$documentTypes && !$templateIds && array_intersect($scopes, [Auth::SCOPE_WRITE, Auth::SCOPE_CREATE]))
	{
		fwrite(STDOUT, "  Область не ограничена: ключ сможет писать в любой шаблон портала.\n");
		fwrite(STDOUT, "  Обычно стоит задать --document-types или --template-ids.\n\n");
	}

	$ownerId = isset($args['owner-id']) ? Input::positiveId($args['owner-id'], 'owner-id') : null;
	if (in_array(Auth::SCOPE_RUN, $scopes, true) && $ownerId === null)
	{
		throw new \InvalidArgumentException('для runs:start укажите --owner-id активного сотрудника');
	}
	if ($ownerId !== null && !\Bitrix\Main\UserTable::getRow([
		'select' => ['ID'], 'filter' => ['=ID' => $ownerId, '=ACTIVE' => 'Y'],
	]))
	{
		throw new \InvalidArgumentException('owner-id должен указывать активного сотрудника');
	}
	$result = TokenTable::issue($title, $scopes, $documentTypes, $templateIds, $ownerId);

	fwrite(STDOUT, "ключ #{$result['id']} выпущен\n\n");
	fwrite(STDOUT, "  {$result['token']}\n\n");
	fwrite(STDOUT, "Сохраните его сейчас. В базе лежит только SHA-256, показать повторно нельзя.\n");
}

function listTokens(): void
{
	$rows = TokenTable::getList([
		'select' => ['ID', 'TITLE', 'SCOPES', 'ACTIVE', 'CREATED_AT', 'LAST_USED_AT', 'DOCUMENT_TYPES', 'TEMPLATE_IDS'],
		'order' => ['ID' => 'ASC'],
	])->fetchAll();

	if (!$rows)
	{
		fwrite(STDOUT, "ключей нет\n");

		return;
	}

	foreach ($rows as $row)
	{
		$used = $row['LAST_USED_AT'] ? (string)$row['LAST_USED_AT'] : 'ни разу';
		$state = $row['ACTIVE'] === 'Y' ? 'активен' : 'отозван';

		fwrite(STDOUT, sprintf(
			"#%-3d %-30s %-9s права: %s\n     область: %s | использован: %s\n",
			$row['ID'],
			mb_strimwidth((string)$row['TITLE'], 0, 30, '…'),
			$state,
			$row['SCOPES'] ?: '—',
			describeScope($row),
			$used
		));
	}
}

function revokeToken(int $id): void
{
	if ($id <= 0)
	{
		fwrite(STDERR, "нужен --id\n");
		exit(1);
	}

	TokenTable::revoke($id);
	fwrite(STDOUT, "ключ #{$id} отозван\n");
}

function describeScope(array $row): string
{
	$parts = [];
	if ($row['DOCUMENT_TYPES'])
	{
		$parts[] = 'типы ' . implode(',', (array)json_decode((string)$row['DOCUMENT_TYPES'], true));
	}
	if ($row['TEMPLATE_IDS'])
	{
		$parts[] = 'шаблоны ' . implode(',', (array)json_decode((string)$row['TEMPLATE_IDS'], true));
	}

	return $parts ? implode('; ', $parts) : 'весь портал';
}
