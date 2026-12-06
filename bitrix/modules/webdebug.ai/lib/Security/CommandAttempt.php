<?php

declare(strict_types=1);

namespace WD\AI\Security;

use Throwable;

use WD\AI\Audit\AuditReason;
use WD\AI\Audit\AuditStage;
use WD\AI\Command\AbstractCommand;

/**
 * Result of the command readiness checks.
 */
final class CommandAttempt
{
	/**
	 * @param list<string> $steps Completed check codes
	 */
	public function __construct(
		public readonly ?AbstractCommand $command,
		public readonly array $steps,
		public readonly ?Throwable $error = null,
		public readonly ?AuditStage $stage = null,
		public readonly ?AuditReason $reason = null,
	) {
	}

	/**
	 * Check all readiness checks passed.
	 * @return bool
	 */
	public function isSuccessful(): bool
	{
		return $this->error === null;
	}
}
