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

#[MutatingCommand(id: 'main:group.add')]
final class GroupAdd extends AbstractCommand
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
					'default' => true,
					'description' => $this->loc('PARAM_ACTIVE'),
					'type' => 'boolean',
				],
				'sort' => [
					'default' => 500,
					'description' => $this->loc('PARAM_SORT'),
					'minimum' => 0,
					'type' => 'integer',
				],
				'string_id' => [
					'description' => $this->loc('PARAM_STRING_ID'),
					'type' => 'string',
				],
			],
			'required' => ['name'],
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
			$this->loc('HINT_NAME'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['name' => $this->loc('EXAMPLE_NAME'), 'description' => $this->loc('EXAMPLE_DESCRIPTION')];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::canEditGroups()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$name = trim((string)($params['name'] ?? ''));

		if ($name === '') {
			throw new CommandException($this->loc('ERROR_NAME'));
		}

		$fields = [
			'ACTIVE' => ($params['active'] ?? true) === true ? 'Y' : 'N',
			'C_SORT' => max(0, (int)($params['sort'] ?? 500)),
			'DESCRIPTION' => (string)($params['description'] ?? ''),
			'NAME' => $name,
		];

		$stringId = trim((string)($params['string_id'] ?? ''));

		if ($stringId !== '') {
			$fields['STRING_ID'] = $stringId;
		}

		$group = new BxGroup();
		$groupId = $group->Add($fields);

		if (!is_int($groupId) || $groupId <= 0) {
			$error = trim((string)$group->LAST_ERROR);
			throw new CommandException($error !== '' ? $error : $this->loc('ERROR_ADD'));
		}

		$created = GroupData::get($groupId);

		if ($created === null) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return ['group' => $created];
	}
}
