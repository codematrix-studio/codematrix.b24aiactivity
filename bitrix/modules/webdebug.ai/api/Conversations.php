<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use InvalidArgumentException;
use RuntimeException;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Bitrix\Site;
use WD\AI\Bitrix\User;
use WD\AI\Command\AbstractCommand;
use WD\AI\Conversation\Conversation;

/**
 * Chat conversations and the agent loop.
 */
final class Conversations extends RouteGroup
{
	private const MODES = [AbstractCommand::MODE_ACTION, AbstractCommand::MODE_PLAN];

	/**
	 * Create a conversation.
	 * @return Response
	 */
	#[Route('POST', '/conversations', summary: 'Create a conversation')]
	public function createConversation(): Response
	{
		$payload = is_array($this->data) ? $this->data : [];
		$mode = is_string($payload['mode'] ?? null) ? $payload['mode'] : '';

		if (!in_array($mode, self::MODES, true)) {
			return $this->router->respond400('Parameter `mode` must be `plan` or `action`');
		}

		$instanceId = is_string($payload['instance_id'] ?? null) ? $payload['instance_id'] : '';
		$siteId = is_string($payload['site_id'] ?? null) ? trim($payload['site_id']) : '';

		if ($siteId !== '' && Site::getById($siteId) === null) {
			return $this->router->respond400('Parameter `site_id` is invalid');
		}

		$conversation = $this->container->store()->create(
			User::getId() ?? 0,
			$mode,
			$instanceId,
			$siteId
		);

		return $this->router->respond200($conversation->toArray());
	}

	/**
	 * Fork a conversation up to the selected user message.
	 * @return Response
	 */
	#[Route('POST', '/conversations/{id:int}/fork', summary: 'Fork a conversation')]
	public function forkConversation(): Response
	{
		$conversation = $this->container->store()->get((int)($this->macros['id'] ?? 0));

		if ($conversation === null) {
			return $this->router->respond404('Conversation not found');
		}

		if (!$this->canAccess($conversation)) {
			return $this->router->respond403('Conversation belongs to another user');
		}

		$payload = is_array($this->data) ? $this->data : [];
		$messageId = (int)($payload['message_id'] ?? 0);

		if ($messageId <= 0) {
			return $this->router->respond400('Parameter `message_id` must be a positive integer');
		}

		try {
			$fork = $this->container->store()->fork($conversation->id, $messageId);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (RuntimeException $error) {
			return $this->router->respond500('Failed to fork the conversation', $error->getMessage());
		}

		$forked = $this->container->store()->get($fork->id);

		if ($forked === null) {
			return $this->router->respond500('Failed to read the forked conversation');
		}

		return $this->router->respond200([
			'conversation' => $forked->toArray(),
			'prompt' => $fork->prompt,
		]);
	}

	/**
	 * Get the current user conversations.
	 * @return Response
	 */
	#[Route('GET', '/conversations', summary: 'Get conversations')]
	public function getConversations(): Response
	{
		$search = is_string($this->get['search'] ?? null) ? trim($this->get['search']) : '';
		$archived = ($this->get['archived'] ?? '') === '1';
		$store = $this->container->store();
		$userId = User::getId() ?? 0;

		$conversations = $search === ''
			? $store->getList($userId, 50, $archived)
			: $store->search($userId, $search, 50, $archived);

		return $this->router->respond200([
			'conversations' => array_map(
				static fn(Conversation $conversation): array => $conversation->toArray(),
				$conversations
			),
		]);
	}

	/**
	 * Get one conversation with messages.
	 * @return Response
	 */
	#[Route('GET', '/conversations/{id:int}', summary: 'Get a conversation')]
	public function getConversation(): Response
	{
		$conversation = $this->container->store()->get((int)($this->macros['id'] ?? 0));

		if ($conversation === null) {
			return $this->router->respond404('Conversation not found');
		}

		if (!$this->canAccess($conversation)) {
			return $this->router->respond403('Conversation belongs to another user');
		}

		$data = $conversation->toArray(true);
		$data['token_usage'] = $this->container->providerLog()->getConversationUsage($conversation->id);
		$data['task'] = $this->container->taskStore()->getActive($conversation->id)?->toArray();

		return $this->router->respond200($data);
	}

	/**
	 * Update conversation title, archive or pin state.
	 * @return Response
	 */
	#[Route('PATCH', '/conversations/{id:int}', summary: 'Update a conversation')]
	public function updateConversation(): Response
	{
		$store = $this->container->store();
		$conversation = $store->get((int)($this->macros['id'] ?? 0));

		if ($conversation === null) {
			return $this->router->respond404('Conversation not found');
		}

		if (!$this->canAccess($conversation)) {
			return $this->router->respond403('Conversation belongs to another user');
		}

		$payload = is_array($this->data) ? $this->data : [];
		$conversationId = $conversation->id;
		$changes = 0;

		if (array_key_exists('title', $payload)) {
			$title = is_string($payload['title']) ? trim($payload['title']) : '';

			if ($title === '') {
				return $this->router->respond400('Parameter `title` must not be empty');
			}

			$store->rename($conversationId, $title);
			$changes++;
		}

		if (array_key_exists('archived', $payload)) {
			if (!is_bool($payload['archived'])) {
				return $this->router->respond400('Parameter `archived` must be a boolean');
			}

			$store->setArchived($conversationId, $payload['archived']);
			$changes++;
		}

		if (array_key_exists('pinned', $payload)) {
			if (!is_bool($payload['pinned'])) {
				return $this->router->respond400('Parameter `pinned` must be a boolean');
			}

			$store->setPinned($conversationId, $payload['pinned']);
			$changes++;
		}

		if ($changes === 0) {
			return $this->router->respond400('No changes provided');
		}

		$updated = $store->get($conversationId);

		if ($updated === null) {
			return $this->router->respond500('Failed to read the updated conversation');
		}

		return $this->router->respond200($updated->toArray());
	}

	/**
	 * Delete a conversation with its messages and tasks.
	 * @return Response
	 */
	#[Route('DELETE', '/conversations/{id:int}', summary: 'Delete a conversation')]
	public function deleteConversation(): Response
	{
		$store = $this->container->store();
		$conversation = $store->get((int)($this->macros['id'] ?? 0));

		if ($conversation === null) {
			return $this->router->respond404('Conversation not found');
		}

		if (!$this->canAccess($conversation)) {
			return $this->router->respond403('Conversation belongs to another user');
		}

		try {
			$store->delete($conversation->id);
		} catch (RuntimeException $error) {
			return $this->router->respond500('Failed to delete the conversation', $error->getMessage());
		}

		return $this->router->respond200(['deleted' => true, 'id' => $conversation->id]);
	}

	/**
	 * Delete all active user conversations except the pinned and archived ones.
	 * @return Response
	 */
	#[Route('DELETE', '/conversations', summary: 'Delete all conversations')]
	public function deleteConversations(): Response
	{
		try {
			$deleted = $this->container->store()->deleteAll(User::getId() ?? 0);
		} catch (RuntimeException $error) {
			return $this->router->respond500('Failed to delete conversations', $error->getMessage());
		}

		return $this->router->respond200(['deleted' => $deleted]);
	}

	/**
	 * Send a user message and perform the first loop step.
	 * @return Response
	 */
	#[Route('POST', '/conversations/{id:int}/message', summary: 'Send a message')]
	public function sendMessage(): Response
	{
		$conversation = $this->container->store()->get((int)($this->macros['id'] ?? 0));

		if ($conversation === null) {
			return $this->router->respond404('Conversation not found');
		}

		if (!$this->canAccess($conversation)) {
			return $this->router->respond403('Conversation belongs to another user');
		}

		$payload = is_array($this->data) ? $this->data : [];
		$mode = is_string($payload['mode'] ?? null) ? $payload['mode'] : '';
		$text = is_string($payload['message'] ?? null) ? trim($payload['message']) : '';
		$images = is_array($payload['images'] ?? null) ? array_values($payload['images']) : [];

		if (!in_array($mode, self::MODES, true)) {
			return $this->router->respond400('Parameter `mode` must be `plan` or `action`');
		}

		if ($text === '' && $images === []) {
			return $this->router->respond400('Parameter `message` must not be empty');
		}

		return $this->runStep(
			fn(): array => $this->container->runner()->start(
				$conversation,
				User::getId() ?? 0,
				$text,
				$mode,
				$images
			)->toArray()
		);
	}

	/**
	 * Continue the running task with one more loop step.
	 * @return Response
	 */
	#[Route('POST', '/conversations/{id:int}/continue', summary: 'Continue the task')]
	public function continueTask(): Response
	{
		$conversation = $this->container->store()->get((int)($this->macros['id'] ?? 0));

		if ($conversation === null) {
			return $this->router->respond404('Conversation not found');
		}

		if (!$this->canAccess($conversation)) {
			return $this->router->respond403('Conversation belongs to another user');
		}

		$payload = is_array($this->data) ? $this->data : [];
		$mode = is_string($payload['mode'] ?? null) ? $payload['mode'] : '';

		if (!in_array($mode, self::MODES, true)) {
			return $this->router->respond400('Parameter `mode` must be `plan` or `action`');
		}

		return $this->runStep(
			fn(): array => $this->container->runner()->continueTask(
				$conversation,
				User::getId() ?? 0,
				$mode
			)->toArray()
		);
	}

	/**
	 * Retry the last failed step.
	 * @return Response
	 */
	#[Route('POST', '/conversations/{id:int}/retry', summary: 'Retry the failed step')]
	public function retryStep(): Response
	{
		$conversation = $this->container->store()->get((int)($this->macros['id'] ?? 0));

		if ($conversation === null) {
			return $this->router->respond404('Conversation not found');
		}

		if (!$this->canAccess($conversation)) {
			return $this->router->respond403('Conversation belongs to another user');
		}

		$payload = is_array($this->data) ? $this->data : [];
		$mode = is_string($payload['mode'] ?? null) ? $payload['mode'] : '';

		if (!in_array($mode, self::MODES, true)) {
			return $this->router->respond400('Parameter `mode` must be `plan` or `action`');
		}

		return $this->runStep(
			fn(): array => $this->container->runner()->retry(
				$conversation,
				User::getId() ?? 0,
				$mode
			)->toArray()
		);
	}

	/**
	 * Approve or reject the pending action.
	 * @return Response
	 */
	#[Route('POST', '/conversations/{id:int}/approve', summary: 'Approve a pending action')]
	public function approveAction(): Response
	{
		$conversation = $this->container->store()->get((int)($this->macros['id'] ?? 0));

		if ($conversation === null) {
			return $this->router->respond404('Conversation not found');
		}

		if (!$this->canAccess($conversation)) {
			return $this->router->respond403('Conversation belongs to another user');
		}

		$payload = is_array($this->data) ? $this->data : [];
		$approve = ($payload['approve'] ?? null) === true;
		$scope = is_string($payload['scope'] ?? null) ? $payload['scope'] : 'once';

		if (!in_array($scope, ['always', 'once', 'task'], true)) {
			return $this->router->respond400('Parameter `scope` must be `once`, `task` or `always`');
		}

		return $this->runStep(
			fn(): array => $this->container->runner()->approve(
				$conversation,
				User::getId() ?? 0,
				$approve,
				$scope
			)->toArray()
		);
	}

	/**
	 * Submit answers to the pending question.
	 * @return Response
	 */
	#[Route('POST', '/conversations/{id:int}/answer', summary: 'Answer a pending question')]
	public function answerQuestion(): Response
	{
		$conversation = $this->container->store()->get((int)($this->macros['id'] ?? 0));

		if ($conversation === null) {
			return $this->router->respond404('Conversation not found');
		}

		if (!$this->canAccess($conversation)) {
			return $this->router->respond403('Conversation belongs to another user');
		}

		$payload = is_array($this->data) ? $this->data : [];
		$answers = is_array($payload['answers'] ?? null)
			? array_values(array_filter($payload['answers'], 'is_array'))
			: [];

		if ($answers === []) {
			return $this->router->respond400('Parameter `answers` must not be empty');
		}

		return $this->runStep(
			fn(): array => $this->container->runner()->answer(
				$conversation,
				$answers
			)->toArray()
		);
	}

	/**
	 * Cancel the active task.
	 * @return Response
	 */
	#[Route('POST', '/conversations/{id:int}/cancel', summary: 'Cancel the active task')]
	public function cancelTask(): Response
	{
		$conversation = $this->container->store()->get((int)($this->macros['id'] ?? 0));

		if ($conversation === null) {
			return $this->router->respond404('Conversation not found');
		}

		if (!$this->canAccess($conversation)) {
			return $this->router->respond403('Conversation belongs to another user');
		}

		return $this->runStep(
			fn(): array => ['task' => $this->container->runner()->cancel($conversation)->toArray()]
		);
	}

	/**
	 * Run one loop step and map exceptions to responses.
	 *
	 * @param callable(): array<string, mixed> $callback
	 * @return Response
	 */
	private function runStep(callable $callback): Response
	{
		try {
			return $this->router->respond200($callback());
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		}
	}

	/**
	 * @return bool
	 */
	private function canAccess(Conversation $conversation): bool
	{
		$userId = User::getId() ?? 0;

		return $conversation->userId === $userId || User::isAdmin();
	}
}
