<?php

declare(strict_types=1);

namespace WD\AI\Conversation;

/**
 * Conversation task with its execution state.
 */
final class Task
{
	/**
	 * @param list<string> $approvals
	 * @param list<array<string, mixed>> $plan
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $conversationId,
		public readonly int $userId,
		public readonly string $status,
		public readonly string $goal,
		public readonly array $plan,
		public readonly int $stepCount,
		public readonly string $result,
		public readonly array $approvals,
		public readonly ?PendingAction $pending,
		public readonly ?PendingQuestion $pendingQuestion,
		public readonly ?string $createdAt,
		public readonly ?string $updatedAt,
		public readonly string $conversationTitle = '',
	) {
	}

	/**
	 * @return self
	 */
	public function withStatus(string $status): self
	{
		return $this->copy(['status' => $status]);
	}

	/**
	 * @return self
	 */
	public function withStepCount(int $stepCount): self
	{
		return $this->copy(['stepCount' => $stepCount]);
	}

	/**
	 * @param list<string> $approvals
	 * @return self
	 */
	public function withApprovals(array $approvals): self
	{
		return $this->copy(['approvals' => $approvals]);
	}

	/**
	 * @return self
	 */
	public function withConversationTitle(string $title): self
	{
		return $this->copy(['conversationTitle' => $title]);
	}

	/**
	 * Convert the task to the API format.
	 * @return array<string, mixed>
	 */
	public function toArray(): array
	{
		return [
			'approvals' => $this->approvals,
			'conversation_id' => $this->conversationId,
			'conversation_title' => $this->conversationTitle,
			'created_at' => $this->createdAt,
			'updated_at' => $this->updatedAt,
			'goal' => $this->goal,
			'id' => $this->id,
			'pending' => $this->pending?->toArray(),
			'pending_question' => $this->pendingQuestion?->toArray(),
			'plan' => $this->plan,
			'result' => $this->result,
			'status' => $this->status,
			'step_count' => $this->stepCount,
			'user_id' => $this->userId,
		];
	}

	/**
	 * @param array<string, mixed> $changes
	 * @return self
	 */
	private function copy(array $changes): self
	{
		$approvals = $this->approvals;

		if (is_array($changes['approvals'] ?? null)) {
			$approvals = array_values(array_filter($changes['approvals'], 'is_string'));
		}

		return new self(
			$this->id,
			$this->conversationId,
			$this->userId,
			(string)($changes['status'] ?? $this->status),
			$this->goal,
			$this->plan,
			(int)($changes['stepCount'] ?? $this->stepCount),
			$this->result,
			$approvals,
			$this->pending,
			$this->pendingQuestion,
			$this->createdAt,
			$this->updatedAt,
			(string)($changes['conversationTitle'] ?? $this->conversationTitle)
		);
	}
}
