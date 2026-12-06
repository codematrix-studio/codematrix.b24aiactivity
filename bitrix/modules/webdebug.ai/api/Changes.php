<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use Throwable;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Audit\ExecutionContext;
use WD\AI\Bitrix\User;
use WD\AI\Change\ChangeQuery;
use WD\AI\Command\AbstractCommand;

/**
 * Change history for administrators.
 */
final class Changes extends RouteGroup
{
	/**
	 * Get a page of changes.
	 * @return Response
	 */
	#[Route('GET', '/changes', summary: 'Get change history')]
	public function getChanges(): Response
	{
		$denied = $this->checkAdmin();

		if ($denied !== null) {
			return $denied;
		}

		$filters = array_filter(
			array_intersect_key($this->get, array_flip([
				'command_id',
				'conversation_id',
				'date_from',
				'date_to',
				'revertible',
				'source',
				'status',
				'task_id',
				'user_id',
			])),
			'is_scalar'
		);
		$page = max(1, (int)($this->get['page'] ?? 1));
		$limit = (int)($this->get['limit'] ?? 50);
		$result = (new ChangeQuery())->getList($filters, $page, $limit);

		return $this->router->respond200([
			'items' => $result['items'],
			'nav' => [
				'limit' => $result['limit'],
				'page' => $result['page'],
				'total' => $result['total'],
			],
		]);
	}

	/**
	 * Get one change with its file revisions.
	 * @return Response
	 */
	#[Route('GET', '/changes/{id:int}', summary: 'Get change details')]
	public function getChange(): Response
	{
		$denied = $this->checkAdmin();

		if ($denied !== null) {
			return $denied;
		}

		$result = (new ChangeQuery())->getChange((int)($this->macros['id'] ?? 0));

		if ($result === null) {
			return $this->router->respond404('Change not found');
		}

		return $this->router->respond200($result);
	}

	/**
	 * Revert a file change.
	 * @return Response
	 */
	#[Route('POST', '/changes/{id:int}/revert', summary: 'Revert a file change')]
	public function revertChange(): Response
	{
		$denied = $this->checkAdmin();

		if ($denied !== null) {
			return $denied;
		}

		$userId = User::getId() ?? 0;

		if ($userId <= 0) {
			return $this->router->respond401('User is not authorized');
		}

		try {
			$result = $this->container->gateway()->execute(
				ExecutionContext::api($userId),
				'file:restore',
				['change_id' => (int)($this->macros['id'] ?? 0)],
				AbstractCommand::MODE_ACTION
			);
		} catch (Throwable $error) {
			return $this->router->respond400($error->getMessage());
		}

		return $this->router->respond200($result);
	}

	/**
	 * @return Response|null
	 */
	private function checkAdmin(): ?Response
	{
		if (User::isAdmin()) {
			return null;
		}

		return $this->router->respond403('Change history is available for administrators only');
	}
}
