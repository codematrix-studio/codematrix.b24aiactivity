<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use WD\AI\Command\CommandException;

/**
 * Normalizes section user fields (UF_*).
 */
final class SectionProperties
{
	private function __construct()
	{
	}

	/**
	 * @throws CommandException
	 * @return array<string, mixed>
	 */
	public static function normalize(mixed $properties): array
	{
		if ($properties === null) {
			return [];
		}

		if (!is_array($properties)) {
			throw new CommandException('Section properties must be an object');
		}

		$result = [];

		foreach ($properties as $name => $value) {
			$name = strtoupper(trim((string)$name));

			if (preg_match('/^UF_[A-Z0-9_]+$/', $name) !== 1) {
				throw new CommandException('Section property name must start with UF_');
			}

			$result[$name] = $value;
		}

		return $result;
	}
}
