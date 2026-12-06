<?php

declare(strict_types=1);

namespace WD\AI\Chat;

use WD\AI\Conversation\PendingAction;
use WD\AI\Conversation\PendingQuestion;
use WD\AI\Conversation\Store;
use WD\AI\Conversation\Task;
use WD\AI\Conversation\TaskStore;
use WD\AI\Support\Json;
use WD\AI\Localization\Loc;
use WD\AI\Protocol\Action;

/**
 * Applies the task state and builds the step result.
 */
final class StepFinalizer
{
	public function __construct(
		private readonly Store $store,
		private readonly TaskStore $tasks,
	) {
	}

	/**
	 * Finish a step that executed tool calls or produced a final answer.
	 *
	 * @param list<Action> $actions
	 * @param array{input: int, output: int, total: int} $usage
	 * @return StepResult
	 */
	public function complete(
		Task $task,
		array $actions,
		ToolOutcome $outcome,
		int $step,
		string $mode,
		array $usage,
		bool $isNewTask = false,
	): StepResult {
		$status = StepStatus::resolve($mode, $outcome, $isNewTask);
		$fields = [
			'STATUS' => $status,
			'STEP_COUNT' => $step,
		];

		if ($outcome->finalText !== null) {
			$fields['RESULT'] = $outcome->finalText;
		}

		if ($outcome->plan !== null) {
			$fields['PLAN'] = Json::encode($outcome->plan);
		}

		$this->tasks->update($task->id, $fields);

		return new StepResult(
			$actions,
			$status === TaskStore::STATUS_RUNNING,
			new StepTask($task->id, $status, $step),
			toolResults: $outcome->toolResults,
			usage: $usage
		);
	}

	/**
	 * Finish a step dedicated to skill loading.
	 *
	 * @param list<Action> $actions
	 * @param list<array<string, mixed>> $toolResults
	 * @param array{input: int, output: int, total: int} $usage
	 * @return StepResult
	 */
	public function running(
		Task $task,
		array $actions,
		array $toolResults,
		int $step,
		array $usage,
	): StepResult {
		$this->tasks->update($task->id, [
			'STATUS' => TaskStore::STATUS_RUNNING,
			'STEP_COUNT' => $step,
		]);

		return new StepResult(
			$actions,
			true,
			new StepTask($task->id, TaskStore::STATUS_RUNNING, $step),
			toolResults: $toolResults,
			usage: $usage
		);
	}

	/**
	 * Finish a step that requires a mode switch.
	 *
	 * @param list<Action> $actions
	 * @param array{message: string, mode: string} $modeRequest
	 * @param array{input: int, output: int, total: int} $usage
	 * @return StepResult
	 */
	public function waiting(
		Task $task,
		array $actions,
		array $modeRequest,
		int $step,
		array $usage,
	): StepResult {
		$this->tasks->update($task->id, [
			'STATUS' => TaskStore::STATUS_WAITING,
			'STEP_COUNT' => $step,
		]);

		return new StepResult(
			$actions,
			false,
			new StepTask($task->id, TaskStore::STATUS_WAITING, $step),
			modeRequest: $modeRequest,
			usage: $usage
		);
	}

	/**
	 * Finish a step that waits for confirmation.
	 *
	 * @param list<Action> $actions
	 * @param array{input: int, output: int, total: int} $usage
	 * @param list<array<string, mixed>> $toolResults
	 * @return StepResult
	 */
	public function pending(
		Task $task,
		array $actions,
		PendingAction $pending,
		int $step,
		array $usage,
		array $toolResults = [],
	): StepResult {
		$this->tasks->update($task->id, [
			'PENDING_ACTION' => Json::encode($pending->toStorageArray()),
			'STATUS' => TaskStore::STATUS_WAITING_CONFIRMATION,
			'STEP_COUNT' => $step,
		]);

		return new StepResult(
			$actions,
			false,
			new StepTask($task->id, TaskStore::STATUS_WAITING_CONFIRMATION, $step),
			pending: $pending,
			toolResults: $toolResults,
			usage: $usage
		);
	}

	/**
	 * Finish a step that waits for a question answer.
	 *
	 * @param list<Action> $actions
	 * @param array{input: int, output: int, total: int} $usage
	 * @return StepResult
	 */
	public function question(
		Task $task,
		array $actions,
		PendingQuestion $question,
		int $step,
		array $usage,
	): StepResult {
		$this->tasks->update($task->id, [
			'PENDING_ACTION' => '',
			'PENDING_QUESTION' => Json::encode($question->toArray()),
			'STATUS' => TaskStore::STATUS_WAITING_QUESTION,
			'STEP_COUNT' => $step,
		]);

		return new StepResult(
			$actions,
			false,
			new StepTask($task->id, TaskStore::STATUS_WAITING_QUESTION, $step),
			pendingQuestion: $question,
			usage: $usage
		);
	}

	/**
	 * Pause the task at the step limit and offer to continue.
	 * @return StepResult
	 */
	public function paused(Task $task, int $maxIterations, int $step): StepResult
	{
		$text = (string)Loc::getMessage(
			'STEP_LIMIT',
			['#LIMIT#' => $maxIterations],
			class: Runner::class
		);

		$this->store->addMessage(
			$task->conversationId,
			Store::ROLE_ASSISTANT,
			Action::TYPE_MESSAGE,
			['text' => $text]
		);

		$this->tasks->update($task->id, [
			'STATUS' => TaskStore::STATUS_PAUSED,
			'STEP_COUNT' => $step,
		]);

		return new StepResult(
			[new Action(Action::TYPE_MESSAGE, $text)],
			false,
			new StepTask($task->id, TaskStore::STATUS_PAUSED, $step)
		);
	}

	/**
	 * Build a step result for a reply that does not start a task.
	 *
	 * @param list<Action> $actions
	 * @param array{message: string, mode: string}|null $modeRequest
	 * @param array{input: int, output: int, total: int} $usage
	 * @return StepResult
	 */
	public function withoutTask(
		array $actions,
		ToolOutcome $outcome,
		int $step,
		string $mode,
		array $usage,
		?array $modeRequest = null,
	): StepResult {
		return new StepResult(
			$actions,
			false,
			new StepTask(0, StepStatus::resolve($mode, $outcome), $step),
			modeRequest: $modeRequest,
			toolResults: $outcome->toolResults,
			usage: $usage
		);
	}

	/**
	 * Mark the task as failed and store the reason.
	 * @return StepResult
	 */
	public function failed(
		?Task $task,
		int $conversationId,
		string $error,
		?int $step = null,
	): StepResult {
		$this->store->addMessage(
			$conversationId,
			Store::ROLE_ASSISTANT,
			Action::TYPE_ERROR,
			['text' => $error]
		);

		if ($task === null) {
			return new StepResult(
				[new Action(Action::TYPE_ERROR, $error)],
				false,
				new StepTask(0, TaskStore::STATUS_FAILED, $step ?? 0)
			);
		}

		$fields = [
			'RESULT' => $error,
			'STATUS' => TaskStore::STATUS_FAILED,
		];

		if ($step !== null) {
			$fields['STEP_COUNT'] = $step;
		}

		$this->tasks->update($task->id, $fields);

		return new StepResult(
			[new Action(Action::TYPE_ERROR, $error)],
			false,
			new StepTask($task->id, TaskStore::STATUS_FAILED, $step ?? $task->stepCount)
		);
	}
}
