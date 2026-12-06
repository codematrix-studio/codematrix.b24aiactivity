<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Audit\AuditQuery;
use WD\AI\Bitrix\User;

/**
 * Security audit for administrators.
 */
final class Audit extends RouteGroup
{
	/**
	 * Get command attempts.
	 * @return Response
	 */
	#[Route('GET', '/audit', summary: 'Get audit events')]
	public function getAudit(): Response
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
				'reason',
				'search',
				'source',
				'status',
				'task_id',
				'user_id',
			])),
			'is_scalar'
		);
		$page = max(1, (int)($this->get['page'] ?? 1));
		$limit = (int)($this->get['limit'] ?? 50);
		$result = (new AuditQuery())->getList($filters, $page, $limit);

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
	 * Get one command attempt with all events.
	 * @return Response
	 */
	#[Route('GET', '/audit/{correlation:string}', summary: 'Get audit attempt')]
	public function getAttempt(): Response
	{
		$denied = $this->checkAdmin();

		if ($denied !== null) {
			return $denied;
		}

		$correlationId = (string)($this->macros['correlation'] ?? '');
		$events = (new AuditQuery())->getAttempt($correlationId);

		if ($events === []) {
			return $this->router->respond404('Audit attempt not found');
		}

		return $this->router->respond200([
			'events' => $events,
		]);
	}

	/**
	 * @return Response|null
	 */
	private function checkAdmin(): ?Response
	{
		if (User::isAdmin()) {
			return null;
		}

		return $this->router->respond403('Audit is available for administrators only');
	}
}
