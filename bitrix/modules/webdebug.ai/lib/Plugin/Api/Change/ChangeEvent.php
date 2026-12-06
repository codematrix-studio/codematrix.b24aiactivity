<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api\Change;

/**
 * Read-only change journal event.
 */
final readonly class ChangeEvent
{
	/**
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $result
	 */
	public function __construct(
		public int $id,
		public string $correlationId,
		public string $commandId,
		public string $status,
		public string $source,
		public int $userId,
		public string $siteId,
		public int $conversationId,
		public int $taskId,
		public string $toolCallId,
		public ?string $createdAt,
		public ?string $finishedAt,
		public ?string $error,
		public string $storageError,
		public bool $revertible,
		public array $request = [],
		public array $result = [],
	) {
	}
}
