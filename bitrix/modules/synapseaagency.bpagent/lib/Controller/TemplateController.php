<?php

namespace Synapsea\BpAgent\Controller;

use Bitrix\Main\ModuleManager;
use Synapsea\BpAgent\Auth;
use Synapsea\BpAgent\Codec;
use Synapsea\BpAgent\Http;
use Synapsea\BpAgent\Input;
use Synapsea\BpAgent\Model\AuditTable;
use Synapsea\BpAgent\Model\VersionTable;
use Synapsea\BpAgent\TemplateRepository;
use Synapsea\BpAgent\Validator;

class TemplateController
{
	public function __construct(private readonly Auth $auth)
	{}

	public function ping(): int
	{
		$arModuleVersion = [];
		include dirname(__DIR__, 2) . '/install/version.php';
		Http::json([
			'ok' => true,
			'module' => 'synapseaagency.bpagent',
			'version' => $arModuleVersion['VERSION'],
			'bitrix' => [
				'main' => ModuleManager::getVersion('main'),
				'bizproc' => ModuleManager::getVersion('bizproc'),
			],
			'php' => PHP_VERSION,
			'scopes' => $this->auth->scopes(),
			'template_scope' => $this->auth->scopeDescription(),
		]);

		return 200;
	}

	public function index(array $query): int
	{
		if (!$this->require(Auth::SCOPE_READ))
		{
			return 403;
		}

		$scope = $this->auth->scopeDescription();

		$result = TemplateRepository::listTemplates(
			[
				'document_type' => $query['document_type'] ?? null,
				'name' => $query['name'] ?? null,
				'include_robots' => !empty($query['include_robots']),
				'template_ids' => $scope['template_ids'],
				'document_types' => $scope['document_types'],
			],
			(int)($query['limit'] ?? 50),
			(int)($query['offset'] ?? 0)
		);

		$items = [];
		foreach ($result['rows'] as $row)
		{
			$sections = TemplateRepository::decode($row);
			$tree = $sections['TEMPLATE'] ?? [];

			$items[] = [
				'id' => (int)$row['ID'],
				'name' => $row['NAME'],
				'document_type' => $row['DOCUMENT_TYPE'],
				'auto_execute' => (int)$row['AUTO_EXECUTE'],
				'active' => $row['ACTIVE'] === 'Y',
				'modified' => self::formatDate($row['MODIFIED'] ?? null),
				'root_type' => is_array($tree) ? ($tree[0]['Type'] ?? null) : null,
				'node_count' => is_array($tree) ? Codec::countNodes($tree) : 0,
				'hash' => TemplateRepository::hash($row),
			];
		}

		Http::json(['items' => $items, 'total' => $result['total']]);

		return 200;
	}

	public function show(int $id, array $query): int
	{
		[$row, $status] = $this->load($id, Auth::SCOPE_READ);
		if (!$row)
		{
			return $status;
		}

		$sections = TemplateRepository::decode($row);
		$tree = $sections['TEMPLATE'] ?? [];

		$include = isset($query['include'])
			? array_map('trim', explode(',', (string)$query['include']))
			: ['tree', 'variables', 'constants', 'parameters'];

		$payload = [
			'id' => (int)$row['ID'],
			'name' => $row['NAME'],
			'document_type' => $row['DOCUMENT_TYPE'],
			'auto_execute' => (int)$row['AUTO_EXECUTE'],
			'hash' => TemplateRepository::hash($row),
			'dialect' => Codec::dialect($tree),
		];

		if (in_array('tree', $include, true))
		{
			$payload['tree'] = Codec::treeToJson($tree);
		}
		if (in_array('variables', $include, true))
		{
			$payload['variables'] = $sections['VARIABLES'] ?: new \stdClass();
		}
		if (in_array('constants', $include, true))
		{
			$payload['constants'] = $sections['CONSTANTS'] ?: new \stdClass();
		}
		if (in_array('parameters', $include, true))
		{
			$payload['parameters'] = $sections['PARAMETERS'] ?: new \stdClass();
		}

		Http::json($payload);

		return 200;
	}

	public function subtree(int $id, string $path): int
	{
		[$row, $status] = $this->load($id, Auth::SCOPE_READ);
		if (!$row)
		{
			return $status;
		}

		$tree = TemplateRepository::decode($row)['TEMPLATE'] ?? [];
		$node = Codec::at($tree, $path);

		if ($node === null)
		{
			Http::error('NOT_FOUND', "по пути {$path} узла нет");

			return 404;
		}

		Http::json([
			'path' => $path,
			'node' => Codec::nodeToJsonPublic($node),
		]);

		return 200;
	}

	public function find(int $id, array $query): int
	{
		[$row, $status] = $this->load($id, Auth::SCOPE_READ);
		if (!$row)
		{
			return $status;
		}

		$tree = TemplateRepository::decode($row)['TEMPLATE'] ?? [];
		$matches = Codec::find($tree, [
			'type' => $query['type'] ?? null,
			'title' => $query['title'] ?? null,
			'contains' => $query['contains'] ?? null,
			'name' => $query['name'] ?? null,
		]);

		Http::json(['matches' => $matches, 'total' => count($matches)]);

		return 200;
	}

	public function validate(int $id): int
	{
		[$row, $status] = $this->load($id, Auth::SCOPE_READ);
		if (!$row)
		{
			return $status;
		}

		$sections = TemplateRepository::decode($row);

		$result = (new Validator(
			$sections['TEMPLATE'] ?? [],
			$sections['VARIABLES'] ?? [],
			$sections['CONSTANTS'] ?? [],
			$sections['PARAMETERS'] ?? []
		))->run();

		Http::json($result);

		return 200;
	}

	public function versions(int $id): int
	{
		[$row, $status] = $this->load($id, Auth::SCOPE_READ);
		if (!$row)
		{
			return $status;
		}

		$items = [];
		foreach (VersionTable::listFor($id) as $version)
		{
			$version['CREATED_AT'] = self::formatDate($version['CREATED_AT'] ?? null);
			$items[] = $version;
		}

		Http::json(['items' => $items]);

		return 200;
	}

	/**
	 * Запись. Здесь собраны все пять защит, и порядок проверок важен:
	 * дешёвые и необратимые отказы идут раньше, снимок — последним перед
	 * записью, чтобы не плодить версии на заведомо отклонённых запросах.
	 */
	public function update(int $id, array $body): int
	{
		[$row, $status] = $this->load($id, Auth::SCOPE_WRITE);
		if (!$row)
		{
			return $status;
		}

		// 1. Оптимистическая блокировка. Без If-Match записывать нельзя:
		// иначе правки человека в визуальном редакторе молча затрутся.
		if ($status = $this->requireMatch($row))
		{
			return $status;
		}

		$current = TemplateRepository::decode($row);
		$nodesBefore = Codec::countNodes($current['TEMPLATE'] ?? []);
		$renumbered = 0;

		// 2. Разбор присланного. Разделы, которых нет в теле, не трогаем.
		[$sections, $status] = $this->readSections($body, $renumbered);
		if ($sections === null)
		{
			return $status;
		}

		if (!$sections)
		{
			Http::error('BAD_REQUEST', 'в теле нет ни одного раздела для записи');

			return 400;
		}

		// 3. Право на исполняемый код. Проверяем до записи и до снимка:
		// ExecuteCode — произвольный PHP на сервере портала, и ключ без
		// этого права не должен иметь возможности его поменять.
		$codeChanged = isset($sections['TEMPLATE'])
			? Codec::countCodeChanges($current['TEMPLATE'] ?? [], $sections['TEMPLATE'])
			: 0;

		if ($codeChanged > 0 && !$this->auth->has(Auth::SCOPE_WRITE_CODE))
		{
			AuditTable::write([
				'token_id' => $this->auth->id,
				'method' => 'PUT',
				'path' => "/templates/{$id}",
				'template_id' => $id,
				'status' => 403,
				'code_touched' => true,
			]);

			Http::error('CODE_SCOPE_DENIED', 'изменение блоков PHP требует права templates:write_code', [
				'code_activities_changed' => $codeChanged,
			]);

			return 403;
		}

		// 4. Самопроверка преобразования. Упаковываем, разворачиваем
		// обратно и сравниваем. Ловит весь класс ошибок конвертации до
		// того, как они попадут в базу.
		if ($status = $this->checkSerialization($sections))
		{
			return $status;
		}

		// 6. Валидация ссылок. Ошибки блокируют запись, обойти можно
		// только явным force, и факт обхода попадёт в журнал.
		$forced = ($body['force'] ?? false) === true;
		[$validation, $status] = $this->validateSections(array_replace($current, $sections), $forced);
		if ($status)
		{
			return $status;
		}

		// 7. Снимок. Кладём колонки как они лежат в базе, побитово.
		$versionId = TemplateRepository::snapshot(
			$row,
			$this->auth->id,
			isset($body['comment']) ? (string)$body['comment'] : null
		);

		// 8. Запись через загрузчик Битрикса, не через UPDATE.
		try
		{
			TemplateRepository::write($id, $sections, $row);
		}
		catch (\Throwable $e)
		{
			// Шаблон не изменился, значит снимок бессмысленен. Оставлять
			// его — засорять историю: несколько отклонённых попыток подряд
			// дают несколько одинаковых версий, и найти среди них настоящую
			// точку возврата становится трудно.
			VersionTable::delete($versionId);

			// Текст от загрузчика Битрикса содержит имена классов активити,
			// названия таблиц и куски SQL. В ответ уходит только класс
			// исключения, полный текст остаётся в журнале обращений.
			AuditTable::write([
				'token_id' => $this->auth->id,
				'method' => 'PUT',
				'path' => "/templates/{$id}",
				'template_id' => $id,
				'status' => 422,
				'details' => ['exception' => get_class($e), 'message' => $e->getMessage()],
			]);

			Http::error('VALIDATION_FAILED', 'загрузчик Битрикса отклонил шаблон', [
				'exception' => get_class($e),
				'hint' => 'шаблон не изменён, снимок не создан',
			]);

			return 422;
		}

		$fresh = TemplateRepository::fetchRaw($id);

		AuditTable::write([
			'token_id' => $this->auth->id,
			'method' => 'PUT',
			'path' => "/templates/{$id}",
			'template_id' => $id,
			'status' => 200,
			'forced' => $forced,
			'code_touched' => $codeChanged > 0,
			'details' => [
				'version_id' => $versionId,
				'comment' => $body['comment'] ?? null,
				'ignored_errors' => $forced ? $validation['errors'] : [],
			],
		]);

		Http::json([
			'id' => $id,
			'hash' => $fresh ? TemplateRepository::hash($fresh) : null,
			'version_id' => $versionId,
			'changes' => [
				'nodes_before' => $nodesBefore,
				'nodes_after' => isset($sections['TEMPLATE'])
					? Codec::countNodes($sections['TEMPLATE'])
					: $nodesBefore,
				'code_activities_changed' => $codeChanged,
				'children_renumbered' => $renumbered,
			],
			'validation' => [
				'ok' => $validation['ok'],
				'forced' => $forced,
				'warnings' => $validation['warnings'],
			],
		]);

		return 200;
	}

	/**
	 * Откат к сохранённой версии.
	 *
	 * Единственный способ вернуть шаблон, если правка оказалась неудачной.
	 * Перед откатом делается снимок текущего состояния — иначе откат сам
	 * стал бы необратимой операцией, и первая же ошибка в выборе версии
	 * уничтожила бы то, к чему потом захочется вернуться.
	 */
	public function restore(int $id, array $body): int
	{
		[$row, $status] = $this->load($id, Auth::SCOPE_WRITE);
		if (!$row)
		{
			return $status;
		}

		if ($status = $this->requireMatch($row))
		{
			return $status;
		}
		if (!$this->validForce($body))
		{
			return 400;
		}
		try
		{
			$versionId = Input::positiveId($body['version_id'] ?? null, 'version_id');
		}
		catch (\InvalidArgumentException $e)
		{
			Http::error('BAD_REQUEST', $e->getMessage());

			return 400;
		}

		$version = VersionTable::getRow([
			'filter' => ['=ID' => $versionId, '=TEMPLATE_ID' => $id],
		]);

		if (!$version)
		{
			Http::error('NOT_FOUND', "версии {$versionId} у шаблона {$id} нет");

			return 404;
		}

		$sections = [];
		foreach (['TEMPLATE', 'VARIABLES', 'PARAMETERS', 'CONSTANTS'] as $column)
		{
			$sections[$column] = Codec::decodeColumn(
				VersionTable::unpack($version[$column] ?? null)
			);
		}

		// Откат — такая же запись в боевой шаблон, как и update(), поэтому
		// и защиты те же. Иначе граница обходится с другой стороны: ключ
		// без права на код возвращает версию, в которой блок PHP ещё был,
		// и этот PHP снова исполняется на сервере портала.
		$rootType = $sections['TEMPLATE'][0]['Type'] ?? '';

		if (!in_array($rootType, Codec::WRITABLE_ROOTS, true))
		{
			Http::error('UNSUPPORTED_ROOT', "запись шаблонов с корнем {$rootType} не поддержана");

			return 422;
		}

		$current = TemplateRepository::decode($row);
		$codeChanged = Codec::changedCodeActivities(
			$current['TEMPLATE'] ?? [],
			$sections['TEMPLATE'] ?? []
		);

		if ($codeChanged && !$this->auth->has(Auth::SCOPE_WRITE_CODE))
		{
			AuditTable::write([
				'token_id' => $this->auth->id,
				'method' => 'POST',
				'path' => "/templates/{$id}/restore",
				'template_id' => $id,
				'status' => 403,
				'code_touched' => true,
				'details' => ['code_activities_changed' => $codeChanged],
			]);

			Http::error('CODE_SCOPE_DENIED', 'откат возвращает блоки PHP, нужно право templates:write_code', [
				'code_activities_changed' => count($codeChanged),
			]);

			return 403;
		}

		if ($status = $this->checkSerialization($sections))
		{
			return $status;
		}
		$forced = ($body['force'] ?? false) === true;
		[$validation, $status] = $this->validateSections($sections, $forced);
		if ($status)
		{
			return $status;
		}

		// Снимок текущего состояния — после проверок и перед самой записью.
		// Если откат отклонён, снимка быть не должно: несколько отклонённых
		// попыток подряд дают несколько одинаковых версий, и найти среди них
		// настоящую точку возврата становится трудно.
		$backupId = TemplateRepository::snapshot(
			$row,
			$this->auth->id,
			'состояние перед откатом к версии ' . $versionId
		);

		try
		{
			TemplateRepository::write($id, $sections, $row);
		}
		catch (\Throwable $e)
		{
			VersionTable::delete($backupId);

			AuditTable::write([
				'token_id' => $this->auth->id,
				'method' => 'POST',
				'path' => "/templates/{$id}/restore",
				'template_id' => $id,
				'status' => 422,
				'details' => ['exception' => get_class($e), 'message' => $e->getMessage()],
			]);

			Http::error('VALIDATION_FAILED', 'загрузчик отклонил сохранённую версию', [
				'exception' => get_class($e),
				'hint' => 'шаблон не изменён; вероятно, за это время поменялась схема сущности',
			]);

			return 422;
		}

		$fresh = TemplateRepository::fetchRaw($id);

		AuditTable::write([
			'token_id' => $this->auth->id,
			'method' => 'POST',
			'path' => "/templates/{$id}/restore",
			'template_id' => $id,
			'status' => 200,
			'forced' => $forced,
			'code_touched' => count($codeChanged) > 0,
			'details' => [
				'restored_from' => $versionId,
				'backup_version_id' => $backupId,
				'ignored_errors' => $forced ? $validation['errors'] : [],
			],
		]);

		Http::json([
			'id' => $id,
			'restored_from' => $versionId,
			'backup_version_id' => $backupId,
			'hash' => $fresh ? TemplateRepository::hash($fresh) : null,
			'validation' => ['ok' => $validation['ok'], 'forced' => $forced, 'warnings' => $validation['warnings']],
		]);

		return 200;
	}

	/**
	 * Создание шаблона.
	 *
	 * Отдельное право: создать процесс на типе документа, к которому ключ
	 * не имеет отношения, — не то же самое, что поправить существующий.
	 */
	public function create(array $body): int
	{
		if (!$this->require(Auth::SCOPE_CREATE))
		{
			return 403;
		}

		foreach (['name', 'document_type', 'tree'] as $field)
		{
			if (empty($body[$field]))
			{
				Http::error('BAD_REQUEST', "нужно поле {$field}");

				return 400;
			}
		}
		foreach (['name', 'document_type'] as $field)
		{
			if (!is_string($body[$field]))
			{
				Http::error('BAD_REQUEST', "{$field} должен быть строкой");
				return 400;
			}
		}

		$documentType = (string)$body['document_type'];
		$autoExecute = array_key_exists('auto_execute', $body) ? $body['auto_execute'] : 0;
		if (!is_int($autoExecute) || !in_array($autoExecute, [0, 1, 2, 3], true))
		{
			Http::error('BAD_REQUEST', 'auto_execute должен быть целым числом 0, 1, 2 или 3');
			return 400;
		}
		if ($autoExecute !== 0 && !$this->auth->has(Auth::SCOPE_RUN))
		{
			Http::error('SCOPE_DENIED', 'автозапуск процесса требует права runs:start');
			return 403;
		}

		if (!$this->auth->allowsTemplate(0, $documentType))
		{
			Http::error('SCOPE_DENIED', "ключ не допущен к типу документа {$documentType}");

			return 403;
		}

		$renumbered = 0;
		[$sections, $status] = $this->readSections($body, $renumbered);
		if ($sections === null)
		{
			return $status;
		}
		$tree = $sections['TEMPLATE'];

		// Право на исполняемый код проверяется и здесь, не только в update().
		// Иначе граница обходится с другой стороны: ключ с templates:create
		// без templates:write_code присылает дерево с узлом CodeActivity,
		// загрузчик его принимает, и при запуске процесса ExecuteCode
		// выполняется на сервере портала. Сравниваем с пустым деревом —
		// любой блок кода в новом шаблоне считается добавленным.
		$codeChanged = Codec::countCodeChanges([], $tree);

		if ($codeChanged > 0 && !$this->auth->has(Auth::SCOPE_WRITE_CODE))
		{
			AuditTable::write([
				'token_id' => $this->auth->id,
				'method' => 'POST',
				'path' => '/templates',
				'status' => 403,
				'code_touched' => true,
				'details' => ['code_activities' => $codeChanged],
			]);

			Http::error(
				'CODE_SCOPE_DENIED',
				'создание шаблонов с блоками исполняемого кода требует права templates:write_code',
				['code_activities' => $codeChanged]
			);

			return 403;
		}

		$fields = [
			'DOCUMENT_TYPE' => TemplateRepository::parseDocumentType($documentType),
			'NAME' => (string)$body['name'],
			'DESCRIPTION' => (string)($body['description'] ?? ''),
			'AUTO_EXECUTE' => $autoExecute,
			'TEMPLATE' => $tree,
			'VARIABLES' => $sections['VARIABLES'] ?? [],
			'PARAMETERS' => $sections['PARAMETERS'] ?? [],
			'CONSTANTS' => $sections['CONSTANTS'] ?? [],
		];

		if ($status = $this->checkSerialization($sections))
		{
			return $status;
		}
		$forced = ($body['force'] ?? false) === true;
		[$validation, $status] = $this->validateSections($sections, $forced);
		if ($status)
		{
			return $status;
		}

		try
		{
			$newId = (int)\CBPWorkflowTemplateLoader::add($fields);
		}
		catch (\Throwable $e)
		{
			AuditTable::write([
				'token_id' => $this->auth->id,
				'method' => 'POST',
				'path' => '/templates',
				'status' => 422,
				'details' => ['exception' => get_class($e), 'message' => $e->getMessage()],
			]);

			Http::error('VALIDATION_FAILED', 'загрузчик отклонил шаблон', [
				'exception' => get_class($e),
			]);

			return 422;
		}

		$fresh = TemplateRepository::fetchRaw($newId);

		AuditTable::write([
			'token_id' => $this->auth->id,
			'method' => 'POST',
			'path' => '/templates',
			'template_id' => $newId,
			'status' => 201,
			'forced' => $forced,
			'code_touched' => $codeChanged > 0,
			'details' => [
				'name' => $body['name'], 'document_type' => $documentType,
				'ignored_errors' => $forced ? $validation['errors'] : [],
			],
		]);

		Http::json([
			'id' => $newId,
			'hash' => $fresh ? TemplateRepository::hash($fresh) : null,
			'validation' => $validation,
		], 201);

		return 201;
	}

	/**
	 * Справочник сотрудников.
	 *
	 * Нужен затем, что в шаблонах исполнители записаны как user_271, и без
	 * сопоставления с живыми людьми правка маршрута согласования делается
	 * вслепую. В боевом шаблоне премий обнаружилось, что имя константы
	 * не соответствует тому, кто в ней лежит, — поймать такое можно только
	 * сверив с справочником.
	 */
	public function users(array $query): int
	{
		if (!$this->require(Auth::SCOPE_DIRECTORY))
		{
			return 403;
		}

		$search = trim((string)($query['query'] ?? ''));
		$limit = min(100, max(1, (int)($query['limit'] ?? 20)));

		$filter = ['=ACTIVE' => 'Y'];

		if (!empty($query['ids']))
		{
			// Принимаем и 271, и user_271: в шаблонах исполнители записаны
			// вторым способом, и заставлять чистить их вручную незачем.
			$ids = array_values(array_filter(array_map(
				static fn($v) => (int)preg_replace('/\D+/', '', (string)$v),
				explode(',', (string)$query['ids'])
			)));

			if ($ids)
			{
				$filter['@ID'] = $ids;
			}
		}

		if ($search !== '')
		{
			// NAME_SEARCH — фильтр CUser::GetList, в UserTable такого поля
			// нет, и запрос с ним падает с 500. Ищем по трём колонкам
			// через ИЛИ.
			$filter[] = [
				'LOGIC' => 'OR',
				['%LAST_NAME' => $search],
				['%NAME' => $search],
				['%SECOND_NAME' => $search],
			];
		}

		$rows = \Bitrix\Main\UserTable::getList([
			'select' => ['ID', 'NAME', 'LAST_NAME', 'SECOND_NAME', 'EMAIL', 'WORK_POSITION', 'ACTIVE'],
			'filter' => $filter,
			'order' => ['LAST_NAME' => 'ASC', 'ID' => 'ASC'],
			'limit' => $limit,
		])->fetchAll();

		$items = [];
		foreach ($rows as $user)
		{
			$items[] = [
				'id' => (int)$user['ID'],
				'code' => 'user_' . $user['ID'],
				'name' => trim(implode(' ', array_filter([
					$user['LAST_NAME'],
					$user['NAME'],
					$user['SECOND_NAME'],
				]))),
				'position' => $user['WORK_POSITION'] ?: null,
				'email' => $user['EMAIL'] ?: null,
			];
		}

		Http::json(['items' => $items, 'total' => count($items)]);

		return 200;
	}

	// ------------------------------------------------------------- служебное

	/** Общие условия записи: отсутствие полей отличается от их неверного типа. */
	private function readSections(array $body, int &$renumbered): array
	{
		if (!$this->validForce($body))
		{
			return [null, 400];
		}
		$sections = [];
		try
		{
			if (array_key_exists('tree', $body))
			{
				$tree = $body['tree'];
				if (!is_array($tree) || count($tree) !== 1 || !isset($tree[0]) || !is_array($tree[0]))
				{
					throw new \InvalidArgumentException('tree должен содержать один корневой узел');
				}
				$sections['TEMPLATE'] = Codec::treeFromJson($tree, $renumbered);
				if (!in_array($tree[0]['Type'], Codec::WRITABLE_ROOTS, true))
				{
					Http::error('UNSUPPORTED_ROOT', 'тип корня не поддержан на запись', ['writable' => Codec::WRITABLE_ROOTS]);
					return [null, 422];
				}
			}
			foreach (['variables' => 'VARIABLES', 'constants' => 'CONSTANTS', 'parameters' => 'PARAMETERS'] as $key => $column)
			{
				if (array_key_exists($key, $body))
				{
					$sections[$column] = Codec::sectionFromJson($body[$key]);
				}
			}
		}
		catch (\InvalidArgumentException $e)
		{
			Http::error('BAD_REQUEST', $e->getMessage());
			return [null, 400];
		}
		return [$sections, 0];
	}

	private function validForce(array $body): bool
	{
		if (array_key_exists('force', $body) && !is_bool($body['force']))
		{
			Http::error('BAD_REQUEST', 'force должен быть boolean: true или false');
			return false;
		}
		return true;
	}

	private function requireMatch(array $row): int
	{
		$expected = Http::header('If-Match');
		$actual = TemplateRepository::hash($row);
		if ($expected === null || $expected === '')
		{
			Http::error('PRECONDITION_REQUIRED', 'нужен заголовок If-Match с хэшем из GET');
			return 428;
		}
		if (trim($expected, '"') !== $actual)
		{
			Http::error('CONFLICT', 'шаблон изменился с момента чтения', ['expected' => trim($expected, '"'), 'actual' => $actual]);
			return 409;
		}
		return 0;
	}

	private function checkSerialization(array $sections): int
	{
		foreach ($sections as $column => $value)
		{
			if (!Codec::roundtripOk($value))
			{
				Http::error('ROUNDTRIP_FAILED', "раздел {$column} не проходит самопроверку упаковки", ['column' => $column]);
				return 500;
			}
		}
		$overflow = TemplateRepository::checkColumnLimits($sections);
		if ($overflow)
		{
			Http::error('COLUMN_OVERFLOW', 'раздел не влезает в колонку базы', ['columns' => $overflow]);
			return 422;
		}
		return 0;
	}

	private function validateSections(array $sections, bool $forced): array
	{
		$validation = (new Validator(
			$sections['TEMPLATE'] ?? [], $sections['VARIABLES'] ?? [],
			$sections['CONSTANTS'] ?? [], $sections['PARAMETERS'] ?? []
		))->run();
		if (!$validation['ok'] && !$forced)
		{
			Http::error('VALIDATION_FAILED', 'шаблон не прошёл проверку', [
				'errors' => $validation['errors'], 'hint' => 'исправить или прислать force: true',
			]);
			return [$validation, 422];
		}
		return [$validation, 0];
	}

	/**
	 * Дата в ISO 8601 без смещения.
	 *
	 * Драйвер базы отдаёт колонку datetime объектом Bitrix\Main\Type\DateTime,
	 * а json_encode превращает его в пустой объект: публичных свойств у него
	 * нет, и сериализатор выдаёт {}. Ошибка тихая — поле в ответе есть,
	 * значение потеряно.
	 *
	 * Смещение намеренно не пишем. В колонке datetime зоны нет, там лежит
	 * настенное время портала. PHP на сервере может стоять в UTC, и тогда
	 * DATE_ATOM допишет +00:00 к московскому времени — метка будет ложной,
	 * а расхождение в три часа заметят не сразу. Честнее отдать время без
	 * зоны, чем с выдуманной.
	 */
	private static function formatDate($value): ?string
	{
		if ($value === null || $value === '')
		{
			return null;
		}

		if ($value instanceof \DateTimeInterface
			|| $value instanceof \Bitrix\Main\Type\DateTime)
		{
			return $value->format('Y-m-d\TH:i:s');
		}

		return (string)$value;
	}

	private function require(string $scope): bool
	{
		if ($this->auth->has($scope))
		{
			return true;
		}

		Http::error('SCOPE_DENIED', "ключу не выдано право {$scope}");

		return false;
	}

	/**
	 * Загрузить шаблон с проверкой права и области действия ключа.
	 *
	 * @return array{0: ?array, 1: int}
	 */
	private function load(int $id, string $scope): array
	{
		if (!$this->require($scope))
		{
			return [null, 403];
		}

		$row = TemplateRepository::fetchRaw($id);
		if (!$row)
		{
			Http::error('NOT_FOUND', "шаблона {$id} нет");

			return [null, 404];
		}

		if (!$this->auth->allowsTemplate($id, (string)$row['DOCUMENT_TYPE']))
		{
			// Отдаём 404, а не 403: существование шаблона за пределами
			// области ключа — тоже информация.
			Http::error('NOT_FOUND', "шаблона {$id} нет");

			return [null, 404];
		}

		return [$row, 200];
	}
}
