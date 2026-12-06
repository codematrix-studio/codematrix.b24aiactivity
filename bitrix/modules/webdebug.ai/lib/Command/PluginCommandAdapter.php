<?php

declare(strict_types=1);

namespace WD\AI\Command;

use InvalidArgumentException;

use WD\AI\Plugin\Api\Command\PluginCommandInterface;

/**
 * Adapts a plugin command to the internal command pipeline.
 */
final class PluginCommandAdapter extends AbstractCommand implements CommandAttributeProviderInterface
{
	private readonly CommandAttribute $attribute;

	public function __construct(
		private readonly PluginCommandInterface $command,
	) {
		$id = trim($this->command->getId());

		if ($id === '') {
			throw new InvalidArgumentException('Plugin command must have an ID.');
		}

		$this->attribute = $this->command->isMutating()
			? new MutatingCommand($id)
			: new ReadCommand($id);
	}

	public function getCommandAttribute(): CommandAttribute
	{
		return $this->attribute;
	}

	public function getTitle(): string
	{
		return $this->command->getTitle();
	}

	public function getDescription(): string
	{
		return $this->command->getDescription();
	}

	public function getParameters(): array
	{
		return $this->command->getParameters();
	}

	public function getResult(): array
	{
		return $this->command->getResult();
	}

	public function getHints(): array
	{
		return $this->command->getHints();
	}

	public function getExample(): ?array
	{
		return $this->command->getExample();
	}

	protected function doExecute(array $params): array
	{
		return $this->command->execute($params);
	}
}
