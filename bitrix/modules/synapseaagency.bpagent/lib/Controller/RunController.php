<?php

namespace Synapsea\BpAgent\Controller;

use Bitrix\Main\Application;
use Synapsea\BpAgent\Auth;
use Synapsea\BpAgent\Codec;
use Synapsea\BpAgent\Db;
use Synapsea\BpAgent\Http;
use Synapsea\BpAgent\Input;
use Synapsea\BpAgent\Model\AuditTable;
use Synapsea\BpAgent\TemplateRepository;

/**
 * Запуск процессов и состояние запущенных.
 *
 * Нужно затем, что проверить правку маршрута иначе нельзя: валидатор
 * поймает битую ссылку, но не скажет, что согласующий выбран неверно или
 * условие ветвления считает не то. Это видно только на живом прогоне.
 *
 * Прогон делает человек — это записано в порядке работы скилла. Здесь
 * лишь возможность запустить процесс на конкретной сущности и посмотреть,
 * куда он дошёл.
 */
class RunController
{
	public function __construct(private readonly Auth $auth)
	{}

	/**
	 * Запустить процесс.
	 *
	 * Право отдельное: запуск на боевой сделке порождает задачи живым людям,
	 * рассылает письма и меняет данные. От правки шаблона это отличается тем,
	 * что откатить нельзя — письмо уже ушло.
	 */
	public function start(array $body): int
	{
		if (!$this->auth->has(Auth::SCOPE_RUN))
		{
			Http::error('SCOPE_DENIED', 'запуск процессов требует права runs:start');

			return 403;
		}

		$templateId = (int)($body['template_id'] ?? 0);
		$documentId = $body['document_id'] ?? null;

		if ($templateId <= 0 || !$documentId)
		{
			Http::error('BAD_REQUEST', 'нужны template_id и document_id');

			return 400;
		}

		$row = TemplateRepository::fetchRaw($templateId);
		if (!$row)
		{
			Http::error('NOT_FOUND', "шаблона {$templateId} нет");

			return 404;
		}

		if (!$this->auth->allowsTemplate($templateId, (string)$row['DOCUMENT_TYPE']))
		{
			Http::error('NOT_FOUND', "шаблона {$templateId} нет");

			return 404;
		}

		// document_id принимаем и тройкой, и числом.
		//
		// Тройке нельзя доверять целиком: модуль и сущность в ней задаёт
		// клиент, а шаблон привязан к своим. Ключ, ограниченный одним типом
		// документа, мог бы подставить чужую тройку и запустить процесс в
		// контексте документа другого модуля — вместе со всеми блоками кода
		// этого шаблона. Поэтому первые два элемента сверяем с шаблоном и
		// принимаем от клиента только идентификатор документа.
		//
		// Третий элемент не всегда голый идентификатор. В CRM он склеен с
		// типом: DYNAMIC_1046_12345, DEAL_77. У инфоблоков и списков это
		// просто число. Ошибка при путанице приходит невнятная —
		// «Аргумент documentId не определен», хотя ID передан.
		if (is_array($documentId))
		{
			$parsed = array_values($documentId);

			if (count($parsed) !== 3)
			{
				Http::error('BAD_REQUEST', 'document_id должен быть тройкой [модуль, сущность, id] или числом');

				return 400;
			}

			if ((string)$parsed[0] !== (string)$row['MODULE_ID']
				|| (string)$parsed[1] !== (string)$row['ENTITY'])
			{
				Http::error('BAD_REQUEST', 'document_id не соответствует типу документа шаблона', [
					'expected' => [$row['MODULE_ID'], $row['ENTITY']],
				]);

				return 400;
			}
		}
		else
		{
			$parsed = [
				$row['MODULE_ID'],
				$row['ENTITY'],
				self::composeDocumentId(
					(string)$row['MODULE_ID'],
					(string)$row['DOCUMENT_TYPE'],
					(string)$documentId
				),
			];
		}

		$errors = [];
		if (array_key_exists('parameters', $body) && !is_array($body['parameters']))
		{
			Http::error('BAD_REQUEST', 'parameters должен быть объектом или массивом');
			return 400;
		}
		$parameters = $body['parameters'] ?? [];

		// Проверяем оба способа передать инициатора до вызова движка.
		// Инициатор по умолчанию — владелец ключа, а не браузерная сессия.
		$startedBy = 0;
		try
		{
			if (array_key_exists('started_by', $body))
			{
				$startedBy = Input::positiveId($body['started_by'], 'started_by');
			}
			$targetKey = \CBPDocument::PARAM_TAGRET_USER;
			foreach ($parameters as $key => $value)
			{
				if (strcasecmp((string)$key, $targetKey) !== 0)
				{
					continue;
				}
				if ($key !== $targetKey)
				{
					throw new \InvalidArgumentException('используйте started_by или параметр ' . $targetKey);
				}
				if (is_string($value) && str_starts_with($value, 'user_'))
				{
					$value = substr($value, 5);
				}
				$parameterUser = Input::positiveId($value, $targetKey);
				if ($startedBy !== 0 && $startedBy !== $parameterUser)
				{
					throw new \InvalidArgumentException('started_by и TargetUser указывают разных сотрудников');
				}
				$startedBy = $parameterUser;
			}
		}
		catch (\InvalidArgumentException $e)
		{
			Http::error('BAD_REQUEST', $e->getMessage());
			return 400;
		}

		if ($startedBy === 0)
		{
			$startedBy = $this->auth->ownerId();
		}
		if ($startedBy <= 0 || ($startedBy !== $this->auth->ownerId()
			&& !$this->auth->has(Auth::SCOPE_RUN_AS)))
		{
			AuditTable::write([
				'token_id' => $this->auth->id,
				'method' => 'POST',
				'path' => '/runs',
				'template_id' => $templateId,
				'status' => 403,
				'details' => ['started_by' => $startedBy, 'owner_id' => $this->auth->ownerId()],
			]);
			Http::error('SCOPE_DENIED', 'нужен владелец ключа; запуск от чужого имени требует runs:as_user');
			return 403;
		}

		if ($startedBy > 0)
		{
			$initiator = \Bitrix\Main\UserTable::getRow([
				'select' => ['ID'],
				'filter' => ['=ID' => $startedBy, '=ACTIVE' => 'Y'],
			]);

			if (!$initiator)
			{
				Http::error('BAD_REQUEST', "пользователя {$startedBy} нет или он не активен");

				return 400;
			}

			$parameters[\CBPDocument::PARAM_TAGRET_USER] = 'user_' . $startedBy;
		}

		try
		{
			$runId = \CBPDocument::StartWorkflow(
				$templateId,
				$parsed,
				$parameters,
				$errors
			);
		}
		catch (\Throwable $e)
		{
			// Текст исключения ядра содержит имена классов активити,
			// названия таблиц и SQL. Владельцу ключа это не нужно, а
			// оператору портала доступно в журнале обращений.
			AuditTable::write([
				'token_id' => $this->auth->id,
				'method' => 'POST',
				'path' => '/runs',
				'template_id' => $templateId,
				'status' => 500,
				'details' => ['exception' => get_class($e), 'message' => $e->getMessage()],
			]);

			Http::error('INTERNAL', 'запуск не удался', [
				'exception' => get_class($e),
			]);

			return 500;
		}

		if ($errors)
		{
			Http::error('VALIDATION_FAILED', 'процесс не запустился', [
				'errors' => array_map(
					static fn($e) => ['code' => $e['code'] ?? '', 'message' => $e['message'] ?? ''],
					$errors
				),
			]);

			return 422;
		}

		AuditTable::write([
			'token_id' => $this->auth->id,
			'method' => 'POST',
			'path' => '/runs',
			'template_id' => $templateId,
			'status' => 201,
			'details' => array_filter([
				'run_id' => $runId,
				'document_id' => $parsed,
				'started_by' => $startedBy ?: null,
				'owner_id' => $this->auth->ownerId(),
				'impersonated' => $startedBy !== $this->auth->ownerId(),
			], static fn($v) => $v !== null),
		]);

		Http::json([
			'run_id' => $runId,
			'template_id' => $templateId,
			'document_id' => $parsed,
		], 201);

		return 201;
	}

	/**
	 * Собрать идентификатор документа из типа и числа.
	 *
	 * Соглашение разное у модулей:
	 *   crm     — DYNAMIC_1046_12345, DEAL_77, LEAD_12
	 *   прочие  — просто число
	 *
	 * Если пришло значение, уже похожее на склеенное, оставляем как есть:
	 * пользователь мог передать полный идентификатор осознанно.
	 */
	private static function composeDocumentId(string $module, string $documentType, string $value): string
	{
		if (!ctype_digit($value))
		{
			return $value;
		}

		if ($module === 'crm' && $documentType !== '')
		{
			return $documentType . '_' . $value;
		}

		return $value;
	}

	/**
	 * Состояние запущенного процесса.
	 *
	 * Колонка WORKFLOW у экземпляра хранит граф объектов активити, и
	 * развернуть его снаружи нельзя — unserialize без загруженных классов
	 * даёт __PHP_Incomplete_Class. Поэтому состояние собирается из того,
	 * что лежит в разбираемом виде: наличие экземпляра, запись в таблице
	 * состояний и открытые задачи.
	 *
	 * Про STATE важно понимать вот что. У машины состояний это настоящее
	 * состояние процесса. У последовательного процесса — служебная метка,
	 * которая остаётся «InProgress» и после завершения. Отдавать её как
	 * состояние выполнения нельзя: получится ответ, где процесс
	 * одновременно и закончен, и выполняется. Поэтому у последовательных
	 * шаблонов метка помечается как незначащая.
	 */
	public function show(string $runId): int
	{
		if (!$this->auth->has(Auth::SCOPE_RUN) && !$this->auth->has(Auth::SCOPE_READ))
		{
			Http::error('SCOPE_DENIED', 'нужно право runs:start или templates:read');

			return 403;
		}

		$helper = Application::getConnection()->getSqlHelper();
		$escaped = $helper->forSql($runId);

		$instance = Db::row(
			"SELECT ID, WORKFLOW_TEMPLATE_ID, DOCUMENT_ID, STATUS, STARTED, STARTED_BY, MODIFIED
			 FROM b_bp_workflow_instance WHERE ID = '{$escaped}'"
		);

		$state = Db::row(
			"SELECT WORKFLOW_TEMPLATE_ID, DOCUMENT_ID, STATE, STATE_TITLE, MODIFIED
			 FROM b_bp_workflow_state WHERE ID = '{$escaped}'"
		);

		if (!$instance && !$state)
		{
			Http::error('NOT_FOUND', "процесса {$runId} нет ни среди запущенных, ни среди завершённых");

			return 404;
		}

		$templateId = (int)(
			$instance['WORKFLOW_TEMPLATE_ID'] ?? $state['WORKFLOW_TEMPLATE_ID'] ?? 0
		);

		// Область действия ключа проверяется всегда, и отсутствие шаблона её
		// не отменяет. Завершённые процессы переживают удалённый шаблон, у
		// части записей в b_bp_workflow_state вообще нет WORKFLOW_TEMPLATE_ID,
		// и раньше в обоих случаях ответ отдавался любому ключу: документ,
		// инициатор, состояние и имена задач чужого процесса.
		if ($templateId <= 0)
		{
			Http::error('NOT_FOUND', "процесса {$runId} нет");

			return 404;
		}

		$row = TemplateRepository::fetchRaw($templateId);

		if (!$row || !$this->auth->allowsTemplate($templateId, (string)$row['DOCUMENT_TYPE']))
		{
			Http::error('NOT_FOUND', "процесса {$runId} нет");

			return 404;
		}

		// Метка состояния значит что-то только у машины состояний.
		$tree = Codec::decodeColumn($row['TEMPLATE'] ?? null);
		$isStateMachine = is_array($tree)
			&& ($tree[0]['Type'] ?? '') === 'StateMachineWorkflowActivity';

		$payload = [
			'run_id' => $runId,
			'finished' => !$instance,
			'template_id' => $templateId,
			'document_id' => $instance['DOCUMENT_ID'] ?? $state['DOCUMENT_ID'] ?? null,
			'tasks' => $this->tasks($runId),
		];

		if ($instance)
		{
			$payload['status'] = (int)$instance['STATUS'];
			$payload['started_by'] = (int)$instance['STARTED_BY'];
		}

		if ($isStateMachine)
		{
			$payload['state'] = $state['STATE'] ?? null;
			$payload['state_title'] = $state['STATE_TITLE'] ?? null;
		}
		else
		{
			$payload['state'] = null;
			$payload['state_note'] = 'последовательный процесс: состояний нет, '
				. 'служебная метка в таблице состояний ничего не значит';
		}

		Http::json($payload);

		return 200;
	}

	/**
	 * Задачи процесса. По ним видно, где он стоит.
	 */
	private function tasks(string $runId): array
	{
		$escaped = Application::getConnection()->getSqlHelper()->forSql($runId);

		$rows = Db::rows(
			"SELECT ID, ACTIVITY, ACTIVITY_NAME, NAME, STATUS, MODIFIED, OVERDUE_DATE
			 FROM b_bp_task WHERE WORKFLOW_ID = '{$escaped}' ORDER BY ID"
		);

		$out = [];
		foreach ($rows as $task)
		{
			$out[] = [
				'id' => (int)$task['ID'],
				'activity' => $task['ACTIVITY'],
				'activity_name' => $task['ACTIVITY_NAME'],
				'name' => $task['NAME'],
				'status' => (int)$task['STATUS'],
				'completed' => (int)$task['STATUS'] !== 0,
			];
		}

		return $out;
	}
}
