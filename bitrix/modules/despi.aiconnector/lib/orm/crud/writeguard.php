<?php




namespace Despi\Aiconnector\Orm\Crud;

use Bitrix\Main\Type\DateTime;

final class WriteGuard
{
	




	public static function prepare(TableConfig $config, array $fields, string $action): array
	{
		$fields = array_intersect_key($fields, array_flip($config->writableFields()));

		$now = null;
		foreach ($config->fields as $field) {
			if (!self::autoFills($field['type'], $field['autoFillStrategy'] ?? null, $action)) {
				continue;
			}
			$now ??= new DateTime();
			$fields[$field['id']] = $now;
		}
		return $fields;
	}

	private static function autoFills(string $type, ?string $strategy, string $action): bool
	{
		if ($type !== 'datetime' && $type !== 'date') {
			return false;
		}
		return match ($action) {
			'add' => $strategy === 'on-add' || $strategy === 'always',
			'update' => $strategy === 'on-update' || $strategy === 'always',
			default => false,
		};
	}
}
