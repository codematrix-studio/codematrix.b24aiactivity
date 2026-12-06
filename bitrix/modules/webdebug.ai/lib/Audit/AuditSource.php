<?php

declare(strict_types=1);

namespace WD\AI\Audit;

/**
 * Entry point that initiated a command or provider request.
 */
enum AuditSource: string
{
	case Api = 'api';
	case Chat = 'chat';
	case Cli = 'cli';
	case Debug = 'debug';
}
