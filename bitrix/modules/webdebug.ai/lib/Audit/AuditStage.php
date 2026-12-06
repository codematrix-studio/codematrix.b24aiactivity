<?php

declare(strict_types=1);

namespace WD\AI\Audit;

/**
 * Gateway stage where a command attempt was decided.
 */
enum AuditStage: string
{
	case Execute = 'execute';
	case Mode = 'mode';
	case Params = 'params';
	case Permission = 'permission';
	case Registry = 'registry';
	case Start = 'start';
	case Write = 'write';
}
