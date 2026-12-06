<?php

declare(strict_types=1);

namespace WD\AI\Bitrix;

use CUser as BxUserOld;
use Bitrix\Main\UserGroupTable as BxUserGroup;
use Bitrix\Main\UserTable as BxUser;

class User
{
	/**
	 * Check a Bitrix user is an administrator.
	 *
	 * @param int|null $userId User ID; null means the current user
	 * @return bool
	 */
	public static function isAdmin(?int $userId = null): bool
	{
		/** @var ?BxUserOld */
		global $USER;

		if ($userId === null) {
			return $USER instanceof BxUserOld && $USER->isAdmin();
		}

		if ($userId <= 0) {
			return false;
		}

		if ($USER instanceof BxUserOld && (int)$USER->getId() === $userId) {
			return $USER->isAdmin();
		}

		$group = BxUserGroup::query()
			->setSelect(['GROUP_ID'])
			->setFilter([
				'=USER_ID' => $userId,
				'=GROUP_ID' => 1,
			])
			->setLimit(1)
			->fetch();

		return is_array($group);
	}

	/**
	 * Check the current user can view all users.
	 * @return bool
	 */
	public static function canViewUsers(): bool
	{
		return self::canDoOperation('view_all_users')
			|| self::canDoOperation('edit_all_users');
	}

	/**
	 * Check the current user can edit all users.
	 * @return bool
	 */
	public static function canEditUsers(): bool
	{
		return self::canDoOperation('edit_all_users');
	}

	/**
	 * Check the current user can view other settings.
	 * @return bool
	 */
	public static function canViewOtherSettings(): bool
	{
		return self::canDoOperation('view_other_settings')
			|| self::canDoOperation('edit_other_settings');
	}

	/**
	 * Check the current user can edit site templates.
	 * @return bool
	 */
	public static function canEditSiteTemplates(): bool
	{
		return self::canDoOperation('edit_other_settings')
			|| self::canDoOperation('lpa_template_edit');
	}

	/**
	 * Check the current user can manage caches.
	 * @return bool
	 */
	public static function canManageCache(): bool
	{
		return self::canDoOperation('cache_control');
	}

	/**
	 * Check the current user can view user groups.
	 * @return bool
	 */
	public static function canViewGroups(): bool
	{
		return self::canDoOperation('view_groups');
	}

	/**
	 * Check the current user can change user groups.
	 * @return bool
	 */
	public static function canEditGroups(): bool
	{
		return self::canDoOperation('edit_groups');
	}

	/**
	 * Check a Bitrix operation for the current user.
	 * @return bool
	 */
	private static function canDoOperation(string $operation): bool
	{
		/** @var ?BxUserOld */
		global $USER;

		return $USER instanceof BxUserOld && $USER->CanDoOperation($operation);
	}

	/**
	 * Get current user ID or null
	 * @return ?int
	 */
	public static function getId(): ?int
	{
		/** @var ?BxUserOld */
		global $USER;

		if (!($USER instanceof BxUserOld)) {
			return null;
		}

		return (int)$USER->getId();
	}

	/**
	 * Format user(s) by ID(s)
	 * @param int|int[] $userIds single ID or array of IDs
	 * @param string $pattern
	 * @return string|array<int, string>|null returns null if single user not found, or array keyed by IDs
	 */
	public static function formatName(
		int|array $userIds,
		string $pattern = '[#ID#] #NAME# #LAST_NAME# (#LOGIN#)'
	): string|array|null {
		$ids = is_array($userIds) ? $userIds : [$userIds];

		if (empty($ids)) {
			return is_array($userIds) ? [] : null;
		}

		$query = [
			'filter' => ['ID' => $ids],
			'select' => ['ID', 'LOGIN', 'NAME', 'LAST_NAME', 'EMAIL'],
		];
		$users = BxUser::getList($query)->fetchAll();

		$result = [];
		foreach ($users as $user) {
			$replace = [];
			foreach ($user as $field => $value) {
				$replace["#{$field}#"] = $value;
			}

			$name = str_replace(array_keys($replace), array_values($replace), $pattern);
			$name = preg_replace('#\s{2,}#', ' ', $name) ?? $name;

			$result[$user['ID']] = $name;
		}

		if (is_array($userIds)) {
			return $result;
		}

		// single user
		return $result[$userIds] ?? null;
	}
}
