<?php

declare(strict_types=1);

namespace WD\AI\Command;

use Bitrix\Main\Type\Date as BxDate;
use Bitrix\Main\Type\DateTime as BxDateTime;

/**
 * Normalizes database rows and builds JSON Schema properties by field types.
 */
final class RowSchema
{
	private function __construct()
	{
	}

	/**
	 * Normalize a database row by the column types.
	 *
	 * @param array<string, mixed> $row
	 * @param array<string, string> $fields
	 * @return array<string, mixed>
	 */
	public static function normalize(array $row, array $fields): array
	{
		$result = [];

		foreach ($row as $name => $value) {
			if ($value === null) {
				$result[$name] = null;
				continue;
			}

			if ($value instanceof BxDateTime) {
				$result[$name] = $value->format('Y-m-d H:i:s');
				continue;
			}

			if ($value instanceof BxDate) {
				$result[$name] = $value->format('Y-m-d');
				continue;
			}

			$result[$name] = match ($fields[$name] ?? 'string') {
				'array' => $value,
				'bool' => (string)$value === 'Y',
				'float' => (float)$value,
				'int' => (int)$value,
				default => (string)$value,
			};
		}

		return $result;
	}

	/**
	 * Build JSON Schema properties from the field types.
	 *
	 * @param array<string, string> $fields
	 * @return array<string, array<string, string>>
	 */
	public static function schema(array $fields): array
	{
		$schema = [];

		foreach ($fields as $name => $type) {
			$schema[$name] = [
				'type' => match ($type) {
					'array' => 'array',
					'bool' => 'boolean',
					'float' => 'number',
					'int' => 'integer',
					default => 'string',
				},
			];
		}

		return $schema;
	}
}
