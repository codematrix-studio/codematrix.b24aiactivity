<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CGroup as BxGroup;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Bitrix\User as UserHelper;

#[MutatingCommand(id: 'main:group.delete')]
final class GroupDelete extends AbstractCommand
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
				'group_id' => [
					'description' => $this->loc('PARAM_GROUP_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['group_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'deleted' => ['type' => 'boolean'],
				'group_id' => ['type' => 'integer'],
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
			$this->loc('HINT_DELETE'),
			$this->loc('HINT_PROTECTED'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['group_id' => 5];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::canEditGroups()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$groupId = (int)($params['group_id'] ?? 0);
		$group = GroupData::get($groupId);

		if ($group === null) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $groupId]));
		}

		if (GroupData::isProtected($group)) {
			throw new CommandException($this->loc('ERROR_PROTECTED'));
		}

		if (!BxGroup::Delete($groupId)) {
			throw new CommandException($this->loc('ERROR_DELETE'));
		}

		return [
			'deleted' => true,
			'group_id' => $groupId,
		];
	}
}
