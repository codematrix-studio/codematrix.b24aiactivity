<?php

declare(strict_types=1);

namespace WD\AI\Chat;

use WD\AI\Conversation\PendingAction;
use WD\AI\Conversation\PendingQuestion;
use WD\AI\Protocol\Action;

/**
 * Result of one agent loop step.
 */
final class StepResult
{
	/**
	 * @param list<Action> $actions
	 * @param array{message: string, mode: string}|null $modeRequest
	 * @param list<array<string, mixed>> $toolResults
	 * @param array{input: int, output: int, total: int} $usage
	 */
	public function __construct(
		public readonly array $actions,
		public readonly bool $shouldContinue,
		public readonly StepTask $task,
		public readonly ?array $modeRequest = null,
		public readonly ?PendingAction $pending = null,
		public readonly ?PendingQuestion $pendingQuestion = null,
		public readonly array $toolResults = [],
		public readonly array $usage = ['input' => 0, 'output' => 0, 'total' => 0],
	) {
	}

	/**
	 * Convert the result to the API format.
	 * @return array<string, mixed>
	 */
	public function toArray(): array
	{
		$data = [
			'actions' => array_map(
				static fn(Action $action): array => $action->toArray(),
				$this->actions
			),
			'continue' => $this->shouldContinue,
			'task' => $this->task->toArray(),
			'tool_results' => $this->toolResults,
			'usage' => $this->usage,
		];

		if ($this->modeRequest !== null) {
			$data['mode_request'] = $this->modeRequest;
		}

		if ($this->pending !== null) {
			$data['pending'] = $this->pending->toArray();
		}

		if ($this->pendingQuestion !== null) {
			$data['pending_question'] = $this->pendingQuestion->toArray();
		}

		return $data;
	}
}
