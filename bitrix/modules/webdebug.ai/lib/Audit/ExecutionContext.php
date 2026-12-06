<?php

declare(strict_types=1);

namespace WD\AI\Audit;

/**
 * Immutable context of one executed operation.
 */
final class ExecutionContext
{
	public function __construct(
		public readonly AuditSource $source,
		public readonly int $userId,
		public readonly int $conversationId = 0,
		public readonly int $taskId = 0,
		public readonly string $toolCallId = '',
	) {
	}

	public static function api(int $userId): self
	{
		return new self(AuditSource::Api, $userId);
	}

	public static function chat(
		int $userId,
		int $conversationId,
		int $taskId,
		string $toolCallId = '',
	): self {
		return new self(AuditSource::Chat, $userId, $conversationId, $taskId, $toolCallId);
	}

	public static function cli(int $userId): self
	{
		return new self(AuditSource::Cli, $userId);
	}

	public static function debug(int $userId): self
	{
		return new self(AuditSource::Debug, $userId);
	}
}
