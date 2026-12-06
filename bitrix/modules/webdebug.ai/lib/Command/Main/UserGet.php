<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\User as UserHelper;

#[ReadCommand(id: 'main:user.get')]
final class UserGet extends AbstractCommand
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
			],
			'required' => ['id'],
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

	protected function doExecute(array $params): array
	{
		if (!UserHelper::canViewUsers()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$userId = (int)($params['id'] ?? 0);
		$user = $userId > 0 ? UserData::get($userId) : null;

		if ($user === null) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $userId]));
		}

		return ['user' => $user];
	}
}
