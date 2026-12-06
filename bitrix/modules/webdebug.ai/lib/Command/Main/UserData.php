<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CUser as BxUser;

use WD\AI\Command\RowSchema;

/**
 * Shared user fields and read helpers.
 */
final class UserData
{
	/**
	 * Safe user fields and their normalization types.
	 *
	 * @var array<string, string>
	 */
	public const FIELDS = [
		'ID' => 'int',
		'LOGIN' => 'string',
		'NAME' => 'string',
		'LAST_NAME' => 'string',
		'SECOND_NAME' => 'string',
		'EMAIL' => 'string',
		'ACTIVE' => 'bool',
		'LAST_LOGIN' => 'datetime',
		'DATE_REGISTER' => 'datetime',
		'TIMESTAMP_X' => 'datetime',
		'TITLE' => 'string',
		'PERSONAL_GENDER' => 'string',
		'PERSONAL_PROFESSION' => 'string',
		'PERSONAL_WWW' => 'string',
		'PERSONAL_PHONE' => 'string',
		'PERSONAL_MOBILE' => 'string',
		'WORK_COMPANY' => 'string',
		'WORK_DEPARTMENT' => 'string',
		'WORK_POSITION' => 'string',
		'WORK_PHONE' => 'string',
		'LID' => 'string',
		'LANGUAGE_ID' => 'string',
		'TIME_ZONE' => 'string',
		'XML_ID' => 'string',
		'EXTERNAL_AUTH_ID' => 'string',
	];

	private function __construct()
	{
	}

	/**
	 * Get a user by ID with the safe fields and group IDs.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get(int $userId): ?array
	{
		$result = BxUser::GetByID($userId);
		$row = $result->Fetch();

		if (!is_array($row)) {
			return null;
		}

		$user = self::normalize($row);
		$user['GROUPS'] = array_map('intval', BxUser::GetUserGroup($userId));

		return $user;
	}

	/**
	 * Normalize a user row, keeping only the safe fields.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	public static function normalize(array $row): array
	{
		$source = RowSchema::normalize($row, self::FIELDS);
		$user = [];

		foreach (self::FIELDS as $name => $type) {
			$user[$name] = $source[$name] ?? null;
		}

		return $user;
	}
}
