<?php

declare(strict_types=1);

namespace WD\AI\Change;

/**
 * Physical scope of a file revision.
 */
enum RevisionScope: string
{
	case Shared = 'shared';
	case Site = 'site';
}
