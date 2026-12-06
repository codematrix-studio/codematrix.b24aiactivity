<?php




namespace Despi\Aiconnector\Orm\Crud;

use Bitrix\Main\Type\Date;

final class RowSerializer
{
	



	public static function rows(TableConfig $config, array $rows): array
	{
		return array_map(static fn (array $row): array => self::row($config, $row), $rows);
	}

	



	public static function row(TableConfig $config, array $row): array
	{
		$out = [];
		foreach ($row as $column => $value) {
			$type = $config->fieldTypes[(string)$column] ?? null;
			if ($type !== null) {
				$out[(string)$column] = self::castValue($type, $value);
			}
		}
		return $out;
	}

	private static function castValue(string $type, mixed $value): mixed
	{
		if ($value === null) {
			return null;
		}
		return match ($type) {
			'int' => is_numeric($value) ? (int)$value : $value,
			'float' => is_numeric($value) ? (float)$value : $value,
			'datetime', 'date' => $value instanceof Date ? $value->format('c') : $value,
			default => $value,
		};
	}
}
