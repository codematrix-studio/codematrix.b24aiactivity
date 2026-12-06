<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CUser as BxUser;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\User as UserHelper;

#[MutatingCommand(id: 'main:user.groups.set')]
final class UserGroupsSet extends AbstractCommand
{
	public function getTitle(): string
	{
		return $this->loc('TITLE');
	}

	public function getDescription(): string
	{
		return $this->loc('DESCRIPTION');
	}

	public function getParameters(): array
	{
		return [
			'additionalProperties' => false,
			'properties' => [
				'user_id' => [
					'description' => $this->loc('PARAM_USER_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'group' => [
					'description' => $this->loc('PARAM_GROUP_IDS'),
					'items' => ['minimum' => 1, 'type' => 'integer'],
					'type' => 'array',
				],
			],
			'required' => ['user_id', 'group'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'user' => [
					'properties' => [
						...RowSchema::schema(UserData::FIELDS),
						'GROUPS' => [
							'items' => ['type' => 'integer'],
							'type' => 'array',
						],
					],
					'type' => 'object',
				],
			],
			'type' => 'object',
		];
	}

	/**
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [
			$this->loc('HINT_REPLACE'),
			$this->loc('HINT_REGISTERED'),
			$this->loc('HINT_ADMIN'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['user_id' => 15, 'group' => [2, 5]];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::canEditUsers() || !UserHelper::canEditGroups()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$userId = (int)($params['user_id'] ?? 0);

		if (UserData::get($userId) === null) {
			throw new CommandException($this->loc('ERROR_USER', ['#ID#' => $userId]));
		}

		$groupIds = is_array($params['group'] ?? null) ? array_values($params['group']) : [];

		if ($groupIds === []) {
			throw new CommandException($this->loc('ERROR_GROUPS_REQUIRED'));
		}

		$validated = [];

		foreach ($groupIds as $groupId) {
			$groupId = (int)$groupId;

			if (GroupData::get($groupId) === null) {
				throw new CommandException($this->loc('ERROR_GROUP', ['#ID#' => $groupId]));
			}

			$validated[] = $groupId;
		}

		$validated = array_values(array_unique($validated));

		if (in_array(1, $validated, true) && !UserHelper::isAdmin()) {
			throw new CommandException($this->loc('ERROR_ADMIN_GROUP'));
		}

		if (
			$userId === UserHelper::getId()
			&& UserHelper::isAdmin()
			&& !in_array(1, $validated, true)
		) {
			throw new CommandException($this->loc('ERROR_SELF_ADMIN'));
		}

		BxUser::SetUserGroup($userId, $validated);

		return ['user' => UserData::get($userId)];
	}
}
