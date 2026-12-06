<?php

declare(strict_types=1);

namespace WD\AI\Command\Sale;

use Bitrix\Main\ORM\Entity as BxEntity;
use Bitrix\Main\Type\Date as BxDate;
use Bitrix\Main\Type\DateTime as BxDateTime;

/**
 * Shared sale row normalization.
 */
final class SaleData
{
	private function __construct()
	{
	}

	/**
	 * Normalize a row by the ORM entity field types.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	public static function normalize(array $row, BxEntity $entity): array
	{
		$result = [];

		foreach ($row as $name => $value) {
			$type = $entity->hasField($name)
				? ($entity->getField($name)->getDataType() ?? 'string')
				: 'string';
			$result[$name] = self::normalizeValue($value, $type);
		}

		return $result;
	}

	/**
	 * @return mixed
	 */
	private static function normalizeValue(mixed $value, string $type): mixed
	{
		if ($value === null) {
			return null;
		}

		if ($value instanceof BxDateTime) {
			return $value->format('Y-m-d H:i:s');
		}

		if ($value instanceof BxDate) {
			return $value->format('Y-m-d');
		}

		return match ($type) {
			'boolean' => $value === true || $value === 1 || $value === 'Y' || $value === '1',
			'decimal', 'float' => (float)$value,
			'integer' => (int)$value,
			'date', 'datetime' => (string)$value,
			'string', 'text', 'enum' => (string)$value,
			default => $value,
		};
	}
}
