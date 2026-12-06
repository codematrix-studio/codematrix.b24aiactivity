<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CUser as BxUser;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\User as UserHelper;

#[ReadCommand(id: 'main:user.list')]
final class UserList extends AbstractCommand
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
				'active' => [
					'description' => $this->loc('PARAM_ACTIVE'),
					'type' => 'boolean',
				],
				'group_id' => [
					'description' => $this->loc('PARAM_GROUP_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'limit' => [
					'default' => 50,
					'description' => $this->loc('PARAM_LIMIT'),
					'maximum' => 500,
					'minimum' => 1,
					'type' => 'integer',
				],
				'offset' => [
					'default' => 0,
					'description' => $this->loc('PARAM_OFFSET'),
					'minimum' => 0,
					'type' => 'integer',
				],
			],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'properties' => RowSchema::schema(UserData::FIELDS),
						'type' => 'object',
					],
					'type' => 'array',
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
			$this->loc('HINT_GROUP'),
			$this->loc('HINT_PAGING'),
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::canViewUsers()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$limit = max(1, min((int)($params['limit'] ?? 50), 500));
		$offset = max(0, (int)($params['offset'] ?? 0));
		$filter = [];
		$groupId = (int)($params['group_id'] ?? 0);

		if ($groupId > 0) {
			$filter['GROUPS_ID'] = $groupId;
		}

		if (is_bool($params['active'] ?? null)) {
			$filter['ACTIVE'] = $params['active'] ? 'Y' : 'N';
		}

		$items = [];
		$result = BxUser::GetList(
			'ID',
			'ASC',
			$filter,
			[
				'FIELDS' => array_keys(UserData::FIELDS),
				'NAV_PARAMS' => ['nTopCount' => $limit + $offset],
			]
		);

		while ($row = $result->Fetch()) {
			$items[] = UserData::normalize($row);
		}

		return ['items' => array_slice($items, $offset, $limit)];
	}
}
