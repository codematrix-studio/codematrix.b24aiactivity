<?php

declare(strict_types=1);

namespace WD\AI\Chat;

use WD\AI\Command\AbstractCommand;
use WD\AI\Conversation\TaskStore;
use WD\AI\Protocol\Action;

/**
 * Resolves the task status after a completed step.
 */
final class StepStatus
{
	/**
	 * Check whether the step actions start a task.
	 *
	 * Simple replies stay outside the task list. A task is created for tool
	 * calls, mode switch requests and for a plan that starts executing
	 * immediately in action mode.
	 *
	 * @param list<Action> $actions
	 * @return bool
	 */
	public static function requiresTask(string $mode, array $actions): bool
	{
		$hasToolCall = false;
		$hasPlan = false;
		$hasQuestion = false;
		$hasFinal = false;
		$hasError = false;
		$hasSwitchMode = false;

		foreach ($actions as $action) {
			$hasToolCall = $action->type === Action::TYPE_TOOL_CALL || $hasToolCall;
			$hasPlan = $action->type === Action::TYPE_PLAN || $hasPlan;
			$hasQuestion = $action->type === Action::TYPE_QUESTION || $hasQuestion;
			$hasFinal = $action->type === Action::TYPE_FINAL || $hasFinal;
			$hasError = $action->type === Action::TYPE_ERROR || $hasError;
			$hasSwitchMode = $action->type === Action::TYPE_SWITCH_MODE || $hasSwitchMode;
		}

		if ($hasToolCall || $hasSwitchMode) {
			return true;
		}

		return $mode === AbstractCommand::MODE_ACTION
			&& $hasPlan
			&& !$hasQuestion
			&& !$hasFinal
			&& !$hasError;
	}

	/**
	 * Resolve the status of a task after executing its actions.
	 * @return string
	 */
	public static function resolve(string $mode, ToolOutcome $outcome, bool $isNewTask = false): string
	{
		$autoStart = $isNewTask
			&& $mode === AbstractCommand::MODE_ACTION
			&& $outcome->hasPlan
			&& !$outcome->hasQuestion
			&& !$outcome->hasToolCall
			&& $outcome->finalText === null
			&& $outcome->errorText === null;

		if ($autoStart) {
			return TaskStore::STATUS_RUNNING;
		}

		if ($outcome->hasToolCall) {
			return TaskStore::STATUS_RUNNING;
		}

		if ($outcome->errorText !== null) {
			return TaskStore::STATUS_FAILED;
		}

		if ($outcome->finalText !== null) {
			return TaskStore::STATUS_COMPLETED;
		}

		if ($outcome->hasMessage && !$outcome->hasPlan && !$outcome->hasQuestion) {
			return TaskStore::STATUS_COMPLETED;
		}

		return TaskStore::STATUS_WAITING;
	}
}
