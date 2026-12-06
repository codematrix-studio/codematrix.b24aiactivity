<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api\Command;

/**
 * Convenience base class for plugin commands.
 */
abstract class AbstractPluginCommand implements PluginCommandInterface
{
	public function isMutating(): bool
	{
		return false;
	}

	/**
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [];
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getExample(): ?array
	{
		return null;
	}
}
