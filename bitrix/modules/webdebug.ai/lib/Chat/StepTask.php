<?php

declare(strict_types=1);

namespace WD\AI\Chat;

/**
 * Task state returned after an agent loop step.
 */
final class StepTask
{
	public function __construct(
		public readonly int $id,
		public readonly string $status,
		public readonly int $step,
	) {
	}

	/**
	 * Convert the state to the API format.
	 * @return array{id: int, status: string, step: int}
	 */
	public function toArray(): array
	{
		return [
			'id' => $this->id,
			'status' => $this->status,
			'step' => $this->step,
		];
	}
}
