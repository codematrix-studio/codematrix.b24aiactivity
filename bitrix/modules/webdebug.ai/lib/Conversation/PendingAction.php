<?php

declare(strict_types=1);

namespace WD\AI\Conversation;

/**
 * Tool call awaiting user confirmation.
 */
final class PendingAction
{
	/**
	 * @param array<string, mixed> $arguments
	 * @param list<array<string, mixed>>|null $preview
	 * @param list<string> $queue Tool call IDs of the same step awaiting processing
	 */
	public function __construct(
		public readonly string $command,
		public readonly array $arguments,
		public readonly string $comment,
		public readonly string $mode,
		public readonly ?array $preview,
		public readonly string $title,
		public readonly string $toolCallId,
		public readonly array $queue = [],
	) {
	}

	/**
	 * Convert the action to the API format.
	 * @return array<string, mixed>
	 */
	public function toArray(): array
	{
		return [
			'arguments' => $this->arguments,
			'command' => $this->command,
			'comment' => $this->comment,
			'mode' => $this->mode,
			'preview' => $this->preview,
			'title' => $this->title,
			'tool_call_id' => $this->toolCallId,
		];
	}

	/**
	 * Convert the action to the storage format including the internal queue.
	 * @return array<string, mixed>
	 */
	public function toStorageArray(): array
	{
		return $this->toArray() + ['queue' => $this->queue];
	}
}
