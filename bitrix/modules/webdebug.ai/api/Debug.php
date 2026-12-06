<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Audit\DebugStore;
use WD\AI\Audit\ExecutionContext;
use WD\AI\Bitrix\Database as DatabaseHelper;
use WD\AI\Bitrix\User;
use WD\AI\Command\AbstractCommand;

/**
 * Read-only debug data of one conversation for administrators.
 */
final class Debug extends RouteGroup
{
	/**
	 * Get a page of messages of the conversation.
	 * @return Response
	 */
	#[Route('POST', '/debug/conversations/{id:int}/messages', summary: 'Get conversation messages')]
	public function getMessages(): Response
	{
		$denied = $this->checkAdmin();
		if ($denied !== null) {
			return $denied;
		}

		$conversationId = (int)($this->macros['id'] ?? 0);

		if ((new DebugStore())->getConversation($conversationId) === null) {
			return $this->router->respond404('Conversation not found');
		}

		return $this->messagesResponse($conversationId);
	}

	/**
	 * Get a page of messages of all conversations.
	 * @return Response
	 */
	#[Route('POST', '/debug/messages', summary: 'Get messages of all conversations')]
	public function getAllMessages(): Response
	{
		$denied = $this->checkAdmin();

		if ($denied !== null) {
			return $denied;
		}

		$payload = is_array($this->data) ? $this->data : [];
		$conversationId = (int)($payload['conversation_id'] ?? 0);

		return $this->messagesResponse($conversationId > 0 ? $conversationId : null);
	}

	/**
	 * Get a single message with raw content.
	 * @return Response
	 */
	#[Route('GET', '/debug/messages/{id:int}', summary: 'Get a conversation message')]
	public function getMessage(): Response
	{
		$denied = $this->checkAdmin();
		if ($denied !== null) {
			return $denied;
		}

		$message = (new DebugStore())->getMessage((int)($this->macros['id'] ?? 0));

		if ($message === null) {
			return $this->router->respond404('Message not found');
		}

		return $this->router->respond200($message);
	}

	/**
	 * Get the module database tables and revision storage sizes.
	 * @return Response
	 */
	#[Route('GET', '/debug/module', summary: 'Get module storage sizes')]
	public function getModuleStats(): Response
	{
		$denied = $this->checkAdmin();
		if ($denied !== null) {
			return $denied;
		}

		$tablesBytes = 0;
		$tables = [];

		foreach (DatabaseHelper::getTablesSize() as $name => $metrics) {
			if (!str_starts_with((string)$name, 'wd_ai_')) {
				continue;
			}

			$tablesBytes += (int)$metrics['SIZE'];
			$tables[] = [
				'data_mb' => round((int)$metrics['DATA_LENGTH'] / 1_048_576, 2),
				'index_mb' => round((int)$metrics['INDEX_LENGTH'] / 1_048_576, 2),
				'name' => (string)$name,
				'size_mb' => round((int)$metrics['SIZE'] / 1_048_576, 2),
			];
		}

		return $this->router->respond200([
			'revisions_mb' => round($this->container->revisionStorage()->getSize() / 1_048_576, 2),
			'tables' => $tables,
			'tables_mb' => round($tablesBytes / 1_048_576, 2),
		]);
	}

	/**
	 * Get aggregated statistics of a conversation.
	 * @return Response
	 */
	#[Route('GET', '/debug/conversations/{id:int}/stats', summary: 'Get conversation statistics')]
	public function getConversationStats(): Response
	{
		$denied = $this->checkAdmin();
		if ($denied !== null) {
			return $denied;
		}

		$conversation = $this->container->store()->get((int)($this->macros['id'] ?? 0));

		if ($conversation === null) {
			return $this->router->respond404('Conversation not found');
		}

		return $this->router->respond200(
			$this->container->conversationStats()->build($conversation)
		);
	}

	/**
	 * Get the tool definitions sent to the provider in the selected mode.
	 * @return Response
	 */
	#[Route('GET', '/debug/tools', summary: 'Get provider tool definitions')]
	public function getTools(): Response
	{
		$denied = $this->checkAdmin();
		if ($denied !== null) {
			return $denied;
		}

		$mode = (string)($this->get['mode'] ?? AbstractCommand::MODE_PLAN);

		if (!in_array($mode, [AbstractCommand::MODE_PLAN, AbstractCommand::MODE_ACTION], true)) {
			return $this->router->respond400('Parameter `mode` must be `plan` or `action`');
		}

		$userId = User::getId() ?? 0;
		$enabledIds = $this->container->commandPermissions()->getEnabledIds($userId);
		$tools = $this->container->toolMapper()->getTools($mode, $enabledIds);

		return $this->router->respond200([
			'count' => count($tools),
			'mode' => $mode,
			'tools' => $tools,
		]);
	}

	/**
	 * Build the system prompt and provider context of the conversation.
	 * @return Response
	 */
	#[Route('GET', '/debug/conversations/{id:int}/prompt', summary: 'Get the conversation prompt')]
	public function getPrompt(): Response
	{
		$denied = $this->checkAdmin();
		if ($denied !== null) {
			return $denied;
		}

		$conversation = (new DebugStore())->getConversation((int)($this->macros['id'] ?? 0));

		if ($conversation === null) {
			return $this->router->respond404('Conversation not found');
		}

		$model = $this->container->store()->get((int)($conversation['ID'] ?? 0));

		if ($model === null) {
			return $this->router->respond404('Conversation not found');
		}

		return $this->router->respond200([
			'conversation' => $conversation,
			...$this->container->promptPreview()->build($model),
		]);
	}

	/**
	 * Run a command with the given arguments and return the debug report.
	 * @return Response
	 */
	#[Route('POST', '/debug/commands/{id:string}/run', summary: 'Run a command for debugging')]
	public function runCommand(): Response
	{
		$denied = $this->checkAdmin();
		if ($denied !== null) {
			return $denied;
		}

		$payload = is_array($this->data) ? $this->data : [];
		$params = is_array($payload['params'] ?? null) ? $payload['params'] : [];
		$mode = is_string($payload['mode'] ?? null) ? $payload['mode'] : '';
		$dryRun = (bool)($payload['dry_run'] ?? false);

		if ($mode === '') {
			return $this->router->respond400('Parameter `mode` is required');
		}

		$report = $this->container->gateway()->debug(
			ExecutionContext::debug(User::getId() ?? 0),
			(string)($this->macros['id'] ?? ''),
			$params,
			$mode,
			$dryRun,
		);

		return $this->router->respond200($report);
	}

	/**
	 * Build a paginated messages response.
	 *
	 * @return Response
	 */
	private function messagesResponse(?int $conversationId): Response
	{
		$params = $this->getListParams();
		$result = (new DebugStore())->getMessages(
			$conversationId,
			$params['page'],
			$params['limit'],
			$params['search'],
			$params['sort_field'],
			$params['order'],
			$params['role'],
			$params['type'],
		);

		return $this->router->respond200([
			'items' => $result['items'],
			'nav' => [
				'limit' => $params['limit'],
				'page' => $params['page'],
				'total' => $result['total'],
			],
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

		return $this->router->respond403('Debug panel is available for administrators only');
	}

	/**
	 * @return array{
	 *     page: int,
	 *     limit: int,
	 *     role: string,
	 *     search: string,
	 *     sort_field: string,
	 *     order: string,
	 *     type: string
	 * }
	 */
	private function getListParams(): array
	{
		$payload = is_array($this->data) ? $this->data : [];
		$sort = is_array($payload['sort'] ?? null) ? $payload['sort'] : [];

		return [
			'limit' => (int)($payload['limit'] ?? 10),
			'order' => is_string($sort['order'] ?? null) ? $sort['order'] : 'DESC',
			'page' => max(1, (int)($payload['page'] ?? 1)),
			'role' => is_string($payload['role'] ?? null) ? $payload['role'] : '',
			'search' => is_string($payload['search'] ?? null) ? $payload['search'] : '',
			'sort_field' => is_string($sort['field'] ?? null) ? $sort['field'] : 'ID',
			'type' => is_string($payload['type'] ?? null) ? $payload['type'] : '',
		];
	}
}
