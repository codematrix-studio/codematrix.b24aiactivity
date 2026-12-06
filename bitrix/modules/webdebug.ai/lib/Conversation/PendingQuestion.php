<?php

declare(strict_types=1);

namespace WD\AI\Conversation;

use WD\AI\Support\Json;

/**
 * Question awaiting an answer from the user.
 */
final class PendingQuestion
{
	/**
	 * @param list<array<string, mixed>> $questions
	 */
	public function __construct(
		public readonly string $toolCallId,
		public readonly string $mode,
		public readonly array $questions,
	) {
	}

	/**
	 * Convert the question to the API and storage format.
	 * @return array<string, mixed>
	 */
	public function toArray(): array
	{
		return [
			'mode' => $this->mode,
			'questions' => $this->questions,
			'tool_call_id' => $this->toolCallId,
		];
	}

	/**
	 * Restore a question from the task storage.
	 * @return self|null
	 */
	public static function fromString(string $value): ?self
	{
		if ($value === '') {
			return null;
		}

		$data = Json::tryDecode($value);

		if (!is_array($data)) {
			return null;
		}

		$questions = is_array($data['questions'] ?? null) ? $data['questions'] : [];
		$questions = array_values(array_filter($questions, 'is_array'));

		if ($questions === []) {
			return null;
		}

		return new self(
			is_string($data['tool_call_id'] ?? null) ? $data['tool_call_id'] : '',
			is_string($data['mode'] ?? null) ? $data['mode'] : '',
			$questions
		);
	}
}
