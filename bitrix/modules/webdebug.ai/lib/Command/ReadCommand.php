<?php

declare(strict_types=1);

namespace WD\AI\Command;

use Attribute;

/**
 * A command that only reads data and is allowed in the plan mode.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class ReadCommand extends CommandAttribute
{
}
