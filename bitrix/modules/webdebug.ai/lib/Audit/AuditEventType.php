<?php

declare(strict_types=1);

namespace WD\AI\Audit;

/**
 * Security audit event types.
 */
enum AuditEventType: string
{
	case CommandCompleted = 'command.completed';
	case CommandDenied = 'command.denied';
	case CommandFailed = 'command.failed';
	case CommandRequested = 'command.requested';

	/**
	 * Event types that finish one command attempt.
	 *
	 * @return list<string>
	 */
	public static function finalValues(): array
	{
		return [
			self::CommandCompleted->value,
			self::CommandDenied->value,
			self::CommandFailed->value,
		];
	}
}
