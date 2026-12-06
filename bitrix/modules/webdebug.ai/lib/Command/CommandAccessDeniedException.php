<?php

declare(strict_types=1);

namespace WD\AI\Command;

use RuntimeException;

/**
 * Command was refused by a site access check.
 */
final class CommandAccessDeniedException extends RuntimeException
{
}
