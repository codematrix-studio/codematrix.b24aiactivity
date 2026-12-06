<?php




namespace Despi\Aiconnector\Orm\Crud;

use Bitrix\Main\Type\Date;
use Bitrix\Main\Type\DateTime;

final class QuerySanitizer
{
	
	private const DATE_FORMATS = [
		'd.m.Y H:i:s',
		'd.m.Y H:i',
		'd.m.Y',
		'Y-m-d H:i:s',
		'Y-m-d\TH:i:sP',
		'Y-m-d\TH:i:sO',
		'Y-m-d\TH:i:s',
		'Y-m-d',
	];

	





	public static function select(TableConfig $config, array $select): array
	{
		if ($select === [] || in_array('*', $select, true)) {
			return $config->listFields;
		}
		$clean = array_values(array_intersect($select, $config->listFields));
		return $clean === [] ? $config->listFields : $clean;
	}

	






	public static function filter(TableConfig $config, array $filter): array
	{
		$clean = [];
		foreach ($filter as $key => $value) {
			$column = (string)preg_replace('/^[=!<>@%?*+]+/', '', (string)$key);
			$type = $config->fieldTypes[$column] ?? null;
			if ($type === null || !in_array($column, $config->filterFields, true)) {
				continue;
			}
			$clean[$key] = self::castFilterValue($type, $value);
		}
		return $clean;
	}

	





	public static function order(TableConfig $config, array $order): array
	{
		$clean = [];
		foreach ($order as $column => $direction) {
			if (!in_array($column, $config->orderFields, true)) {
				continue;
			}
			$direction = strtoupper((string)$direction);
			$clean[(string)$column] = $direction === 'DESC' ? 'DESC' : 'ASC';
		}
		return $clean === [] ? ['ID' => 'DESC'] : $clean;
	}

	private static function castFilterValue(string $type, mixed $value): mixed
	{
		if (is_array($value)) {
			return array_map(static fn (mixed $item): mixed => self::castFilterValue($type, $item), array_values($value));
		}
		return match ($type) {
			'int' => is_numeric($value) ? (int)$value : $value,
			'float' => is_numeric($value) ? (float)$value : $value,
			'bool' => is_bool($value) ? ($value ? 'Y' : 'N') : $value,
			'datetime', 'date' => self::parseDateTime($value),
			default => is_scalar($value) ? (string)$value : $value,
		};
	}

	


	private static function parseDateTime(mixed $value): mixed
	{
		if ($value instanceof Date || !is_string($value) || $value === '') {
			return $value;
		}
		foreach (self::DATE_FORMATS as $format) {
			try {
				return new DateTime($value, $format);
			} catch (\Throwable) {
				
			}
		}
		try {
			return DateTime::createFromUserTime($value);
		} catch (\Throwable) {
			return $value;
		}
	}
}
