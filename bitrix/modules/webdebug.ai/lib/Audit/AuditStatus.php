<?php

declare(strict_types=1);

namespace WD\AI\Audit;

/**
 * Outcome of a command attempt.
 */
enum AuditStatus: string
{
	case Denied = 'denied';
	case Error = 'error';
	case Pending = 'pending';
	case Success = 'success';
}
