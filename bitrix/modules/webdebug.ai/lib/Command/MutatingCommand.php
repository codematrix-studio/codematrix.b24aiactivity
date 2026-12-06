<?php

declare(strict_types=1);

namespace WD\AI\Command;

use Attribute;

/**
 * A command that changes data: creates, updates or deletes.
 *
 * Such commands are allowed only in the action mode.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class MutatingCommand extends CommandAttribute
{
}
