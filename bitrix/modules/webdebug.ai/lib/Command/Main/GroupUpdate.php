<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CGroup as BxGroup;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\User as UserHelper;

#[MutatingCommand(id: 'main:group.update')]
final class GroupUpdate extends AbstractCommand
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
				'name' => [
					'description' => $this->loc('PARAM_NAME'),
					'minLength' => 1,
					'type' => 'string',
				],
				'description' => [
					'description' => $this->loc('PARAM_DESCRIPTION'),
					'type' => 'string',
				],
				'active' => [
					'description' => $this->loc('PARAM_ACTIVE'),
					'type' => 'boolean',
				],
				'sort' => [
					'description' => $this->loc('PARAM_SORT'),
					'minimum' => 0,
					'type' => 'integer',
				],
				'string_id' => [
					'description' => $this->loc('PARAM_STRING_ID'),
					'type' => 'string',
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
				'group' => [
					'properties' => RowSchema::schema(GroupData::FIELDS),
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
			$this->loc('HINT_FIELDS'),
			$this->loc('HINT_PROTECTED'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['group_id' => 5, 'name' => $this->loc('EXAMPLE_NAME'), 'active' => true];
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

		$fields = [];

		if (array_key_exists('name', $params)) {
			$name = trim((string)$params['name']);

			if ($name === '') {
				throw new CommandException($this->loc('ERROR_NAME'));
			}

			$fields['NAME'] = $name;
		}

		if (array_key_exists('description', $params)) {
			$fields['DESCRIPTION'] = (string)$params['description'];
		}

		if (array_key_exists('active', $params)) {
			$fields['ACTIVE'] = $params['active'] === true ? 'Y' : 'N';
		}

		if (array_key_exists('sort', $params)) {
			$fields['C_SORT'] = max(0, (int)$params['sort']);
		}

		if (array_key_exists('string_id', $params)) {
			$fields['STRING_ID'] = trim((string)$params['string_id']);
		}

		if ($fields === []) {
			throw new CommandException($this->loc('ERROR_EMPTY'));
		}

		$entity = new BxGroup();

		if (!$entity->Update($groupId, $fields)) {
			$error = trim((string)$entity->LAST_ERROR);
			throw new CommandException($error !== '' ? $error : $this->loc('ERROR_UPDATE'));
		}

		$updated = GroupData::get($groupId);

		if ($updated === null) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return ['group' => $updated];
	}
}
