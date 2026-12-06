<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Conversation\Task;
use WD\AI\Conversation\TaskStore;
use WD\AI\Bitrix\User;

/**
 * User tasks and their execution history.
 */
final class Tasks extends RouteGroup
{
	private const STATUSES = [
		TaskStore::STATUS_CANCELLED,
		TaskStore::STATUS_COMPLETED,
		TaskStore::STATUS_FAILED,
		TaskStore::STATUS_PAUSED,
		TaskStore::STATUS_RUNNING,
		TaskStore::STATUS_WAITING,
		TaskStore::STATUS_WAITING_CONFIRMATION,
		TaskStore::STATUS_WAITING_QUESTION,
	];

	/**
	 * Get the current user tasks.
	 * @return Response
	 */
	#[Route('GET', '/tasks', summary: 'Get tasks')]
	public function getTasks(): Response
	{
		$status = is_string($this->get['status'] ?? null) ? trim($this->get['status']) : '';
		$conversationId = (int)($this->get['conversation_id'] ?? 0);
		$limit = (int)($this->get['limit'] ?? 50);

		if ($status !== '' && !in_array($status, self::STATUSES, true)) {
			return $this->router->respond400('Unknown task status');
		}

		$tasks = $this->container->taskStore()->getList(
			User::getId() ?? 0,
			$status !== '' ? $status : null,
			$conversationId,
			$limit
		);

		return $this->router->respond200([
			'tasks' => array_map(static fn(Task $task): array => $task->toArray(), $tasks),
		]);
	}
}
