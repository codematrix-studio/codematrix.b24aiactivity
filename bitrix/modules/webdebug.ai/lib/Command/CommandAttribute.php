<?php

declare(strict_types=1);

namespace WD\AI\Command;

use InvalidArgumentException;
use ReflectionAttribute;
use ReflectionClass;

/**
 * Base attribute declaring a registered command.
 *
 * Commands are either read-only (`ReadCommand`) or data-changing
 * (`MutatingCommand`); the identifier has the `group:action` form. The catalog
 * order is derived from the identifier.
 */
abstract class CommandAttribute
{
	public readonly string $group;

	/**
	 * @throws InvalidArgumentException
	 */
	public function __construct(
		public readonly string $id,
	) {
		$parts = explode(':', $id, 2);

		if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
			throw new InvalidArgumentException(
				'Command: id must have the `group:action` form, for example `iblock:iblock.list`.'
			);
		}

		$this->group = $parts[0];
	}

	/**
	 * Read the command attribute of a command object.
	 *
	 * @throws InvalidArgumentException
	 * @return self
	 */
	public static function of(object $command): self
	{
		if ($command instanceof CommandAttributeProviderInterface) {
			return $command->getCommandAttribute();
		}

		$attributes = (new ReflectionClass($command))->getAttributes(
			self::class,
			ReflectionAttribute::IS_INSTANCEOF
		);

		if (count($attributes) !== 1) {
			$class = $command::class;
			throw new InvalidArgumentException(
				"Command class `{$class}` must have exactly one command attribute."
			);
		}

		/** @var self $attribute */
		$attribute = $attributes[0]->newInstance();

		return $attribute;
	}
}
