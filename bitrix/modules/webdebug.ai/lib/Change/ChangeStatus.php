<?php

declare(strict_types=1);

namespace WD\AI\Change;

/**
 * Lifecycle state of a tracked change.
 */
enum ChangeStatus: string
{
	case Started = 'started';
	case Success = 'success';
	case Failed = 'failed';
}
