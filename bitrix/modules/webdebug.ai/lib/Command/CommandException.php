<?php

declare(strict_types=1);

namespace WD\AI\Command;

use RuntimeException;

/**
 * Domain error of a command, reported to the caller as a failed execution.
 */
final class CommandException extends RuntimeException
{
}
