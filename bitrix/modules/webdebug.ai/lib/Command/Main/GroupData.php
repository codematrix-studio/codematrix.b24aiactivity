<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CGroup as BxGroup;

use WD\AI\Command\RowSchema;

/**
 * Safe group fields and read helpers.
 */
final class GroupData
{
	/**
	 * Safe group fields and their normalization types.
	 *
	 * @var array<string, string>
	 */
	public const FIELDS = [
		'ID' => 'int',
		'TIMESTAMP_X' => 'datetime',
		'ACTIVE' => 'bool',
		'C_SORT' => 'int',
		'ANONYMOUS' => 'bool',
		'IS_SYSTEM' => 'bool',
		'NAME' => 'string',
		'DESCRIPTION' => 'string',
		'SECURITY_POLICY' => 'string',
		'STRING_ID' => 'string',
	];

	private function __construct()
	{
	}

	/**
	 * Get a group by ID.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get(int $groupId): ?array
	{
		if ($groupId <= 0) {
			return null;
		}

		$result = BxGroup::GetByID($groupId);
		$row = $result->Fetch();

		return is_array($row) ? self::normalize($row) : null;
	}

	/**
	 * Normalize a group row.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	public static function normalize(array $row): array
	{
		$source = RowSchema::normalize($row, self::FIELDS);

		return $source;
	}

	/**
	 * Check the group is protected from changes.
	 *
	 * @param array<string, mixed> $group
	 * @return bool
	 */
	public static function isProtected(array $group): bool
	{
		$id = (int)($group['ID'] ?? 0);
		$isSystem = ($group['IS_SYSTEM'] ?? false) === true;

		return $id <= 2 || $isSystem;
	}
}
