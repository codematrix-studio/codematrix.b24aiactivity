<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CGroup as BxGroup;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\User as UserHelper;

#[ReadCommand(id: 'main:group.list')]
final class GroupList extends AbstractCommand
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
						'properties' => RowSchema::schema(GroupData::FIELDS),
						'type' => 'object',
					],
					'type' => 'array',
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::canViewGroups()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$filter = [];

		if (is_bool($params['active'] ?? null)) {
			$filter['ACTIVE'] = $params['active'] ? 'Y' : 'N';
		}

		$items = [];
		$result = BxGroup::GetList('c_sort', 'asc', $filter);

		while ($row = $result->Fetch()) {
			$items[] = GroupData::normalize($row);
		}

		return ['items' => $items];
	}
}
