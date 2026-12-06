<?php

declare(strict_types=1);

namespace WD\AI\Chat;

use Throwable;

use WD\AI\Audit\ExecutionContext;
use WD\AI\Command\ConfirmationPreviewInterface;
use WD\AI\Command\Registry as CommandRegistry;
use WD\AI\Command\Ai\Skill;
use WD\AI\Conversation\Conversation;
use WD\AI\Conversation\PendingAction;
use WD\AI\Conversation\Store;
use WD\AI\Conversation\Task;
use WD\AI\Localization\Loc;
use WD\AI\Protocol\Action;
use WD\AI\Security\Exception\AccessDeniedException;
use WD\AI\Security\Gateway;
use WD\AI\Setting\OptionRegistry;
use WD\AI\Setting\Options;

/**
 * Executes tool calls of one step and resolves confirmation rules.
 */
final class ToolExecutor
{
	public function __construct(
		private readonly Store $store,
		private readonly Gateway $gateway,
		private readonly CommandRegistry $commands,
		private readonly Options $options,
	) {
	}

	/**
	 * Execute tool calls of a task step until one requires confirmation.
	 *
	 * Calls before the confirmation point are executed immediately. The
	 * confirmation queue keeps the remaining calls of the step so they are not
	 * lost while the user decides.
	 *
	 * @param list<Action> $actions
	 * @return ToolOutcome
	 */
	public function executeTaskActions(
		Conversation $conversation,
		Task $task,
		int $userId,
		array $actions,
		string $mode,
	): ToolOutcome {
		$toolResults = [];
		$count = count($actions);

		for ($index = 0; $index < $count; $index++) {
			$action = $actions[$index];

			if ($action->type !== Action::TYPE_TOOL_CALL) {
				continue;
			}

			if ($this->requiresConfirmation($conversation, $task, $action)) {
				return $this->buildOutcome(
					$actions,
					$toolResults,
					$this->createPendingAction(
						$action,
						$mode,
						$this->collectToolCallIds($actions, $index + 1)
					)
				);
			}

			$toolResults[] = $this->executeTool(
				$conversation->id,
				$task->id,
				$userId,
				$action,
				$mode
			);
		}

		return $this->buildOutcome($actions, $toolResults);
	}

	/**
	 * Check whether a tool call must be confirmed by the user.
	 *
	 * @return bool
	 */
	private function requiresConfirmation(
		Conversation $conversation,
		Task $task,
		Action $action,
	): bool {
		$command = $this->commands->get($action->command);

		/*
		 * An unknown command must reach the executor and be reported to
		 * the model instead of asking the user to confirm it.
		 */
		if ($command === null) {
			return false;
		}

		return ConfirmationPolicy::requiresConfirmation(
			$this->resolveConfirmPolicy($conversation),
			$command->isMutating(),
			$action->command,
			array_values(array_filter($task->approvals, 'is_string')),
			array_values(array_filter($conversation->approvals, 'is_string'))
		);
	}

	/**
	 * @param list<string> $queue
	 * @return PendingAction
	 */
	private function createPendingAction(Action $action, string $mode, array $queue): PendingAction
	{
		$command = $this->commands->get($action->command);

		return new PendingAction(
			$action->command,
			$action->arguments,
			$action->comment,
			$mode,
			$command instanceof ConfirmationPreviewInterface
				? $command->getConfirmationPreview($action->arguments)
				: null,
			$command === null ? '' : $command->getTitle(),
			$action->toolCallId,
			$queue
		);
	}

	/**
	 * Collect IDs of tool calls starting from the given action index.
	 *
	 * @param list<Action> $actions
	 * @return list<string>
	 */
	private function collectToolCallIds(array $actions, int $offset): array
	{
		$ids = [];

		for ($index = $offset, $count = count($actions); $index < $count; $index++) {
			$action = $actions[$index];

			if ($action->type === Action::TYPE_TOOL_CALL && $action->toolCallId !== '') {
				$ids[] = $action->toolCallId;
			}
		}

		return $ids;
	}

	/**
	 * Build the normalized outcome of the step.
	 *
	 * @param list<Action> $actions
	 * @param list<array<string, mixed>> $toolResults
	 * @return ToolOutcome
	 */
	private function buildOutcome(
		array $actions,
		array $toolResults,
		?PendingAction $pending = null,
	): ToolOutcome {
		$hasToolCall = false;
		$hasPlan = false;
		$hasQuestion = false;
		$hasMessage = false;
		$finalText = null;
		$errorText = null;
		$plan = null;

		foreach ($actions as $action) {
			$hasToolCall = $action->type === Action::TYPE_TOOL_CALL || $hasToolCall;
			$finalText = $action->type === Action::TYPE_FINAL ? $action->text : $finalText;
			$errorText = $action->type === Action::TYPE_ERROR ? $action->text : $errorText;
			$hasMessage = $action->type === Action::TYPE_MESSAGE || $hasMessage;
			$hasPlan = $action->type === Action::TYPE_PLAN || $hasPlan;
			$hasQuestion = $action->type === Action::TYPE_QUESTION || $hasQuestion;
			$plan = $action->type === Action::TYPE_PLAN ? $action->steps : $plan;
		}

		return new ToolOutcome(
			$toolResults,
			$hasToolCall,
			$hasPlan,
			$hasQuestion,
			$hasMessage,
			$finalText,
			$errorText,
			$plan,
			$pending
		);
	}

	/**
	 * Execute skill loading calls and reject other tool calls of the step.
	 *
	 * Skill content must be visible to the model before any other command is
	 * executed. A step with `ai:skill` is therefore dedicated to loading.
	 *
	 * @param list<Action> $actions
	 * @return list<array<string, mixed>>|null Null when the step has no skill load
	 */
	public function executeSkillLoads(
		int $conversationId,
		int $taskId,
		int $userId,
		array $actions,
		string $mode,
	): ?array {
		$hasSkillLoad = false;

		foreach ($actions as $action) {
			if ($action->type === Action::TYPE_TOOL_CALL && $action->command === Skill::ID) {
				$hasSkillLoad = true;
				break;
			}
		}

		if (!$hasSkillLoad) {
			return null;
		}

		$results = [];

		foreach ($actions as $action) {
			if ($action->type !== Action::TYPE_TOOL_CALL) {
				continue;
			}

			if ($action->command === Skill::ID) {
				$results[] = $this->executeTool(
					$conversationId,
					$taskId,
					$userId,
					$action,
					$mode
				);
				continue;
			}

			$payload = [
				'command' => $action->command,
				'command_title' => $this->getCommandTitle($action->command),
				'error' => (string)Loc::getMessage('SKILL_REQUIRED', class: Runner::class),
				'ok' => false,
			];

			$this->store->addMessage(
				$conversationId,
				Store::ROLE_TOOL,
				Action::TYPE_TOOL_RESULT,
				$payload,
				$action->toolCallId
			);

			$results[] = $payload + ['call_id' => $action->toolCallId];
		}

		return $results;
	}

	/**
	 * Execute all tool calls and collect the step outcome.
	 *
	 * @param list<Action> $actions
	 * @return ToolOutcome
	 */
	public function executeActions(
		int $conversationId,
		int $taskId,
		int $userId,
		array $actions,
		string $mode,
	): ToolOutcome {
		$toolResults = [];

		foreach ($actions as $action) {
			if ($action->type === Action::TYPE_TOOL_CALL) {
				$toolResults[] = $this->executeTool(
					$conversationId,
					$taskId,
					$userId,
					$action,
					$mode
				);
			}
		}

		return $this->buildOutcome($actions, $toolResults);
	}

	/**
	 * Execute a command through the Gateway and normalize the outcome.
	 *
	 * @param array<mixed> $arguments
	 * @return array<string, mixed>
	 */
	public function executeCommand(
		ExecutionContext $context,
		string $command,
		array $arguments,
		string $mode,
	): array {
		$commandTitle = $this->getCommandTitle($command);

		if ($this->commands->get($command) === null) {
			return [
				'command' => $command,
				'command_title' => '',
				'error' => (string)Loc::getMessage(
					'UNKNOWN_COMMAND',
					['#COMMAND#' => $command === '' ? '—' : $command],
					class: self::class
				),
				'ok' => false,
				'protocol_error' => true,
			];
		}

		try {
			$result = $this->gateway->execute($context, $command, $arguments, $mode);

			return [
				'command' => $command,
				'command_title' => $commandTitle,
				'ok' => true,
				'result' => $result,
			];
		} catch (AccessDeniedException $error) {
			$definition = $this->commands->get($command);
			$planMode = $definition->isMutating()
				&& $mode !== \WD\AI\Command\AbstractCommand::MODE_ACTION;

			return [
				'command' => $command,
				'command_title' => $commandTitle,
				'error' => $planMode
					? (string)Loc::getMessage('PLAN_MODE_DENIED', class: self::class)
					: $error->getMessage(),
				'error_code' => $planMode ? 'plan_mode' : 'access_denied',
				'mode_required' => $planMode,
				'ok' => false,
			];
		} catch (Throwable $error) {
			return [
				'command' => $command,
				'command_title' => $commandTitle,
				'error' => $error->getMessage(),
				'ok' => false,
			];
		}
	}

	/**
	 * Check the action calls a command that is not registered.
	 * @return bool
	 */
	public function isUnknownCall(Action $action): bool
	{
		return $action->type === Action::TYPE_TOOL_CALL
			&& $this->commands->get($action->command) === null;
	}

	/**
	 * Get the human-readable title of a command.
	 * @return string
	 */
	public function getCommandTitle(string $commandId): string
	{
		$command = $this->commands->get($commandId);

		return $command === null ? '' : $command->getTitle();
	}

	/**
	 * Execute one tool call through the Gateway.
	 *
	 * @return array<string, mixed>
	 */
	private function executeTool(
		int $conversationId,
		int $taskId,
		int $userId,
		Action $action,
		string $mode,
	): array {
		$payload = $this->executeCommand(
			ExecutionContext::chat($userId, $conversationId, $taskId, $action->toolCallId),
			$action->command,
			$action->arguments,
			$mode
		);

		$this->store->addMessage(
			$conversationId,
			Store::ROLE_TOOL,
			Action::TYPE_TOOL_RESULT,
			$payload,
			$action->toolCallId
		);

		return $payload + ['call_id' => $action->toolCallId];
	}

	/**
	 * Resolve the confirmation policy of the conversation.
	 * @return string
	 */
	private function resolveConfirmPolicy(Conversation $conversation): string
	{
		if ($conversation->confirm !== '') {
			return ConfirmationPolicy::normalize($conversation->confirm);
		}

		$system = $this->options->getGlobal(OptionRegistry::SYSTEM_CONFIRM);
		$policy = is_string($system) ? $system : ConfirmationPolicy::WRITES;

		return ConfirmationPolicy::normalize($policy);
	}
}
