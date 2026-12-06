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

#[MutatingCommand(id: 'main:user.add')]
final class UserAdd extends AbstractCommand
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
				'login' => [
					'description' => $this->loc('PARAM_LOGIN'),
					'minLength' => 1,
					'type' => 'string',
				],
				'password' => [
					'description' => $this->loc('PARAM_PASSWORD'),
					'minLength' => 1,
					'type' => 'string',
				],
				'email' => [
					'description' => $this->loc('PARAM_EMAIL'),
					'minLength' => 1,
					'type' => 'string',
				],
				'name' => [
					'description' => $this->loc('PARAM_NAME'),
					'type' => 'string',
				],
				'last_name' => [
					'description' => $this->loc('PARAM_LAST_NAME'),
					'type' => 'string',
				],
				'active' => [
					'default' => true,
					'description' => $this->loc('PARAM_ACTIVE'),
					'type' => 'boolean',
				],
				'groups' => [
					'description' => $this->loc('PARAM_GROUPS'),
					'items' => ['minimum' => 1, 'type' => 'integer'],
					'type' => 'array',
				],
			],
			'required' => ['login', 'password', 'email'],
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
			$this->loc('HINT_LOGIN'),
			$this->loc('HINT_GROUPS'),
			$this->loc('HINT_ADMIN'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'login' => 'ivanov',
			'password' => 'strong-password',
			'email' => 'ivanov@example.ru',
			'name' => $this->loc('EXAMPLE_NAME'),
			'last_name' => $this->loc('EXAMPLE_LAST_NAME'),
			'groups' => [2],
		];
	}

	/**
	 * Never write the password to the audit log.
	 *
	 * @param array<mixed> $params
	 * @return array<mixed>
	 */
	public function getAuditParams(array $params): array
	{
		unset($params['password']);

		return $params;
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::canEditUsers()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$login = trim((string)($params['login'] ?? ''));
		$password = (string)($params['password'] ?? '');
		$email = trim((string)($params['email'] ?? ''));

		if ($login === '' || $password === '' || $email === '') {
			throw new CommandException($this->loc('ERROR_REQUIRED'));
		}

		if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			throw new CommandException($this->loc('ERROR_EMAIL'));
		}

		$groups = $this->groups(is_array($params['groups'] ?? null) ? array_values($params['groups']) : []);

		$fields = [
			'ACTIVE' => ($params['active'] ?? true) === true ? 'Y' : 'N',
			'CONFIRM_PASSWORD' => $password,
			'EMAIL' => $email,
			'LOGIN' => $login,
			'PASSWORD' => $password,
		];

		$name = trim((string)($params['name'] ?? ''));

		if ($name !== '') {
			$fields['NAME'] = $name;
		}

		$lastName = trim((string)($params['last_name'] ?? ''));

		if ($lastName !== '') {
			$fields['LAST_NAME'] = $lastName;
		}

		if ($groups !== []) {
			$fields['GROUP_ID'] = $groups;
		}

		$user = new BxUser();
		$userId = $user->Add($fields);

		if (!is_int($userId) || $userId <= 0) {
			$error = trim((string)$user->LAST_ERROR);
			throw new CommandException($error !== '' ? $error : $this->loc('ERROR_ADD'));
		}

		$created = UserData::get($userId);

		if ($created === null) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return ['user' => $created];
	}

	/**
	 * Validate group IDs.
	 *
	 * @param list<mixed> $groups
	 * @throws CommandException
	 * @return list<int>
	 */
	private function groups(array $groups): array
	{
		$result = [];

		foreach ($groups as $groupId) {
			$groupId = (int)$groupId;

			if (GroupData::get($groupId) === null) {
				throw new CommandException($this->loc('ERROR_GROUP', ['#ID#' => $groupId]));
			}

			if ($groupId === 1 && !UserHelper::isAdmin()) {
				throw new CommandException($this->loc('ERROR_ADMIN_GROUP'));
			}

			$result[] = $groupId;
		}

		$result = array_values(array_unique($result));

		if ($result !== [] && !UserHelper::canEditGroups()) {
			throw new CommandException($this->loc('ERROR_GROUPS_ACCESS'));
		}

		return $result;
	}
}
