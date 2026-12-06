<?php

declare(strict_types=1);

namespace WD\AI\Audit;

/**
 * Reason why a command attempt was refused or failed.
 */
enum AuditReason: string
{
	case AccessDenied = 'access_denied';
	case CommandError = 'command_error';
	case Disabled = 'disabled';
	case InvalidMode = 'invalid_mode';
	case InvalidParams = 'invalid_params';
	case NotRegistered = 'not_registered';
	case PlanMode = 'plan_mode';
}
