<?php

declare(strict_types=1);

namespace WD\AI\Command;

/**
 * Provides a command attribute without relying on a class attribute.
 */
interface CommandAttributeProviderInterface
{
	public function getCommandAttribute(): CommandAttribute;
}
