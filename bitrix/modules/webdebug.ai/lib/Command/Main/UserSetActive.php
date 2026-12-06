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

#[MutatingCommand(id: 'main:user.set-active')]
final class UserSetActive extends AbstractCommand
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
				'id' => [
					'description' => $this->loc('PARAM_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'active' => [
					'description' => $this->loc('PARAM_ACTIVE'),
					'type' => 'boolean',
				],
			],
			'required' => ['id', 'active'],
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
			$this->loc('HINT_ONLY_ACTIVE'),
			$this->loc('HINT_NO_DELETE'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['id' => 1, 'active' => false];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::canEditUsers()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$userId = (int)($params['id'] ?? 0);
		$active = ($params['active'] ?? true) === true;

		if ($userId <= 0 || UserData::get($userId) === null) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $userId]));
		}

		if (!$active && $userId === UserHelper::getId()) {
			throw new CommandException($this->loc('ERROR_SELF'));
		}

		$user = new BxUser();

		if (!$user->Update($userId, ['ACTIVE' => $active ? 'Y' : 'N'])) {
			throw new CommandException($this->loc('ERROR_UPDATE'));
		}

		$updated = UserData::get($userId);

		return ['user' => $updated];
	}
}
