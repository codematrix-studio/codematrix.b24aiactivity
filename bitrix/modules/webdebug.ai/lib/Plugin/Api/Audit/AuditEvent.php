<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api\Audit;

/**
 * Read-only security audit event.
 */
final readonly class AuditEvent
{
	/**
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $result
	 */
	public function __construct(
		public int $id,
		public string $correlationId,
		public string $event,
		public string $status,
		public string $source,
		public int $userId,
		public int $conversationId,
		public int $taskId,
		public string $toolCallId,
		public string $commandId,
		public string $mode,
		public string $stage,
		public string $reason,
		public ?string $error,
		public int $durationMs,
		public ?string $createdAt,
		public array $request = [],
		public array $result = [],
	) {
	}
}
