<?php

declare(strict_types=1);

namespace WD\AI\Conversation;

use RuntimeException;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Support\Json;

/**
 * Task storage.
 */
final class TaskStore
{
	public const STATUS_COMPLETED = 'completed';

	public const STATUS_CANCELLED = 'cancelled';

	public const STATUS_FAILED = 'failed';

	public const STATUS_PAUSED = 'paused';

	public const STATUS_RUNNING = 'running';

	public const STATUS_WAITING = 'waiting_input';

	public const STATUS_WAITING_CONFIRMATION = 'waiting_confirmation';

	public const STATUS_WAITING_QUESTION = 'waiting_question';

	private const ACTIVE_STATUSES = [
		self::STATUS_PAUSED,
		self::STATUS_RUNNING,
		self::STATUS_WAITING,
		self::STATUS_WAITING_CONFIRMATION,
		self::STATUS_WAITING_QUESTION,
	];

	/**
	 * Create a task.
	 *
	 * @throws RuntimeException
	 * @return Task
	 */
	public function create(int $conversationId, int $userId, string $goal): Task
	{
		$now = new BxDateTime();

		$result = TaskTable::add([
			'CONVERSATION_ID' => $conversationId,
			'CREATED_AT' => $now,
			'UPDATED_AT' => $now,
			'GOAL' => $goal,
			'PLAN' => '',
			'RESULT' => '',
			'STATUS' => self::STATUS_RUNNING,
			'STEP_COUNT' => 0,
			'USER_ID' => $userId,
		]);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to create a task: ' . implode('; ', $result->getErrorMessages())
			);
		}

		$task = $this->get((int)$result->getId());

		if ($task === null) {
			throw new RuntimeException('Failed to read the created task.');
		}

		return $task;
	}

	/**
	 * Get a task by ID.
	 * @return Task|null
	 */
	public function get(int $id): ?Task
	{
		$row = TaskTable::query()
			->setSelect($this->getSelect())
			->setFilter(['=ID' => $id])
			->setLimit(1)
			->fetch();

		return is_array($row) ? $this->format($row) : null;
	}

	/**
	 * Get user tasks, newest first.
	 *
	 * @param string|null $status Filter by status
	 * @param int $conversationId Filter by conversation
	 * @param int $limit Maximum number of tasks
	 * @return list<Task>
	 */
	public function getList(
		int $userId,
		?string $status = null,
		int $conversationId = 0,
		int $limit = 50,
	): array {
		$limit = max(1, min($limit, 200));
		$filter = ['=USER_ID' => $userId];

		if ($status !== null && $status !== '') {
			$filter['=STATUS'] = $status;
		}

		if ($conversationId > 0) {
			$filter['=CONVERSATION_ID'] = $conversationId;
		}

		$rows = TaskTable::query()
			->setSelect($this->getSelect())
			->setFilter($filter)
			->setOrder(['UPDATED_AT' => 'DESC', 'ID' => 'DESC'])
			->setLimit($limit)
			->fetchAll();

		$tasks = array_values(array_map(
			fn(array $row): Task => $this->format($row),
			$rows
		));

		return $this->withConversationTitles($tasks);
	}

	/**
	 * Add conversation titles to tasks.
	 *
	 * @param list<Task> $tasks
	 * @return list<Task>
	 */
	private function withConversationTitles(array $tasks): array
	{
		$ids = array_values(array_unique(array_filter(
			array_map(
				static fn(Task $task): int => $task->conversationId,
				$tasks
			)
		)));

		if ($ids === []) {
			return $tasks;
		}

		$rows = ConversationTable::query()
			->setSelect(['ID', 'TITLE'])
			->setFilter(['@ID' => $ids])
			->fetchAll();
		$titles = [];

		foreach ($rows as $row) {
			$titles[(int)($row['ID'] ?? 0)] = (string)($row['TITLE'] ?? '');
		}

		foreach ($tasks as $index => $task) {
			$tasks[$index] = $task->withConversationTitle(
				$titles[$task->conversationId] ?? ''
			);
		}

		return $tasks;
	}

	/**
	 * Get the active task of a conversation.
	 * @return Task|null
	 */
	public function getActive(int $conversationId): ?Task
	{
		$row = TaskTable::query()
			->setSelect($this->getSelect())
			->setFilter([
				'=CONVERSATION_ID' => $conversationId,
				'@STATUS' => self::ACTIVE_STATUSES,
			])
			->setOrder(['ID' => 'DESC'])
			->setLimit(1)
			->fetch();

		return is_array($row) ? $this->format($row) : null;
	}

	/**
	 * Update task fields.
	 *
	 * @param array<string, mixed> $fields
	 * @throws RuntimeException
	 * @return void
	 */
	public function update(int $id, array $fields): void
	{
		$fields['UPDATED_AT'] = new BxDateTime();

		$result = TaskTable::update($id, $fields);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to update the task: ' . implode('; ', $result->getErrorMessages())
			);
		}
	}

	/**
	 * @return list<string>
	 */
	private function getSelect(): array
	{
		return [
			'ID',
			'CONVERSATION_ID',
			'USER_ID',
			'STATUS',
			'GOAL',
			'PLAN',
			'STEP_COUNT',
			'RESULT',
			'APPROVALS',
			'PENDING_ACTION',
			'PENDING_QUESTION',
			'CREATED_AT',
			'UPDATED_AT',
		];
	}

	/**
	 * @param array<string, mixed> $row
	 * @return Task
	 */
	private function format(array $row): Task
	{
		return new Task(
			(int)($row['ID'] ?? 0),
			(int)($row['CONVERSATION_ID'] ?? 0),
			(int)($row['USER_ID'] ?? 0),
			(string)($row['STATUS'] ?? ''),
			(string)($row['GOAL'] ?? ''),
			$this->decodeList($row['PLAN'] ?? ''),
			(int)($row['STEP_COUNT'] ?? 0),
			(string)($row['RESULT'] ?? ''),
			$this->decodeStrings((string)($row['APPROVALS'] ?? '')),
			$this->decodePending((string)($row['PENDING_ACTION'] ?? '')),
			PendingQuestion::fromString((string)($row['PENDING_QUESTION'] ?? '')),
			$this->formatDate($row['CREATED_AT'] ?? null),
			$this->formatDate($row['UPDATED_AT'] ?? null)
		);
	}

	/**
	 * @return list<string>
	 */
	private function decodeStrings(string $value): array
	{
		if ($value === '') {
			return [];
		}

		$data = Json::decode($value);

		return is_array($data) ? array_values(array_filter($data, 'is_string')) : [];
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function decodeList(mixed $value): array
	{
		if (!is_string($value) || $value === '') {
			return [];
		}

		$data = Json::decode($value);

		return is_array($data) ? array_values(array_filter($data, 'is_array')) : [];
	}

	/**
	 * @return PendingAction|null
	 */
	private function decodePending(string $value): ?PendingAction
	{
		if ($value === '') {
			return null;
		}

		$data = Json::decode($value);

		if (!is_array($data) || !is_string($data['command'] ?? null) || $data['command'] === '') {
			return null;
		}

		$preview = $data['preview'] ?? null;
		$queue = $data['queue'] ?? [];

		return new PendingAction(
			$data['command'],
			is_array($data['arguments'] ?? null) ? $data['arguments'] : [],
			is_string($data['comment'] ?? null) ? $data['comment'] : '',
			is_string($data['mode'] ?? null) ? $data['mode'] : '',
			is_array($preview) ? array_values(array_filter($preview, 'is_array')) : null,
			is_string($data['title'] ?? null) ? $data['title'] : '',
			is_string($data['tool_call_id'] ?? null) ? $data['tool_call_id'] : '',
			is_array($queue) ? array_values(array_filter($queue, 'is_string')) : []
		);
	}

	private function formatDate(mixed $date): ?string
	{
		return $date instanceof BxDateTime ? $date->format('c') : null;
	}
}
