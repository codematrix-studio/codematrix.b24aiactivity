<?php

declare(strict_types=1);

namespace WD\AI\Permission;

use InvalidArgumentException;
use RuntimeException;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAttribute;
use WD\AI\Command\Registry;
use WD\AI\Support\Json;

/**
 * Per-user command permissions.
 *
 * The stored list is a denylist: a user without a record can use every
 * registered command, and only disabled commands are written down.
 */
final class CommandPermissions
{
	private const GROUP_MODULES = [
		'catalog' => 'catalog',
		'highloadblock' => 'highloadblock',
		'iblock' => 'iblock',
		'sale' => 'sale',
	];

	public function __construct(
		private readonly Registry $registry,
		private readonly ModuleAvailabilityInterface $modules,
	) {
	}

	/**
	 * Get IDs of commands disabled for the user.
	 * @return list<string>
	 */
	public function getDisabledIds(int $userId): array
	{
		if ($userId <= 0) {
			return [];
		}

		$row = PermissionTable::query()
			->setSelect(['DISABLED'])
			->setFilter(['=USER_ID' => $userId])
			->setLimit(1)
			->fetch();

		if (!is_array($row)) {
			return [];
		}

		$data = Json::tryDecode((string)($row['DISABLED'] ?? ''));

		if (!is_array($data)) {
			return [];
		}

		return array_values(array_filter(
			$data,
			fn(mixed $id): bool => is_string($id) && $this->isMutatingId($id)
		));
	}

	/**
	 * Get IDs of commands enabled for the user.
	 * @return list<string>
	 */
	public function getEnabledIds(int $userId): array
	{
		$disabled = array_flip($this->getDisabledIds($userId));

		return array_values(array_filter(
			array_keys($this->registry->getAll()),
			static fn(string $id): bool => !isset($disabled[$id])
		));
	}

	/**
	 * Check the command is enabled for the user.
	 *
	 * Read-only commands are always enabled.
	 * @return bool
	 */
	public function isEnabled(int $userId, string $commandId): bool
	{
		if (!$this->isMutatingId($commandId)) {
			return $this->registry->get($commandId) !== null;
		}

		return !in_array($commandId, $this->getDisabledIds($userId), true);
	}

	/**
	 * Get commands grouped by their identifier group.
	 *
	 * @param string $mode Execution mode used for static availability reasons
	 * @return list<array{id: string, commands: list<array<string, mixed>>}>
	 */
	public function getGroups(int $userId, string $mode = AbstractCommand::MODE_ACTION): array
	{
		$disabled = array_flip($this->getDisabledIds($userId));
		$groups = [];

		foreach ($this->registry->getAll() as $id => $command) {
			$group = CommandAttribute::of($command)->group;
			$mutating = $command->isMutating();
			$module = self::GROUP_MODULES[$group] ?? '';
			$reason = '';

			if ($module !== '' && !$this->modules->isAvailable($module)) {
				$reason = 'module_unavailable';
			} elseif ($mutating) {
				if (isset($disabled[$id])) {
					$reason = 'disabled';
				} elseif ($mode === AbstractCommand::MODE_PLAN) {
					$reason = 'plan_mode';
				}
			}

			$groups[$group][] = [
				'description' => $command->getDescription(),
				'enabled' => !$mutating || !isset($disabled[$id]),
				'hints' => $command->getHints(),
				'id' => $id,
				'mutating' => $mutating,
				'reason' => $reason,
				'title' => $command->getTitle(),
			];
		}

		ksort($groups);

		$result = [];

		foreach ($groups as $id => $commands) {
			$result[] = [
				'id' => $id,
				'commands' => $commands,
			];
		}

		return $result;
	}

	/**
	 * Enable or disable one command for the user.
	 *
	 * @throws InvalidArgumentException
	 * @throws RuntimeException
	 * @return void
	 */
	public function setEnabled(int $userId, string $commandId, bool $enabled): void
	{
		if ($userId <= 0) {
			throw new InvalidArgumentException('User ID is required to change permissions.');
		}

		$command = $this->registry->get($commandId);

		if ($command === null) {
			throw new InvalidArgumentException("Command `{$commandId}` is not registered.");
		}

		if (!$command->isMutating()) {
			throw new InvalidArgumentException("Command `{$commandId}` is read-only and always enabled.");
		}

		$disabled = $this->getDisabledIds($userId);

		if ($enabled) {
			$disabled = array_values(array_filter(
				$disabled,
				static fn(string $id): bool => $id !== $commandId
			));
		} elseif (!in_array($commandId, $disabled, true)) {
			$disabled[] = $commandId;
		}

		$this->save($userId, $disabled);
	}

	/**
	 * Enable or disable every command of one group for the user.
	 *
	 * @throws InvalidArgumentException
	 * @throws RuntimeException
	 * @return void
	 */
	public function setGroup(int $userId, string $groupId, bool $enabled): void
	{
		if ($userId <= 0) {
			throw new InvalidArgumentException('User ID is required to change permissions.');
		}

		$groupCommands = [];
		$mutatingCommands = [];

		foreach ($this->registry->getAll() as $id => $command) {
			if (CommandAttribute::of($command)->group !== $groupId) {
				continue;
			}

			$groupCommands[] = $id;

			if ($command->isMutating()) {
				$mutatingCommands[] = $id;
			}
		}

		if ($groupCommands === []) {
			throw new InvalidArgumentException("Command group `{$groupId}` is not registered.");
		}

		$disabled = array_values(array_filter(
			$this->getDisabledIds($userId),
			static fn(string $id): bool => !in_array($id, $mutatingCommands, true)
		));

		if (!$enabled) {
			$disabled = array_values(array_unique([...$disabled, ...$mutatingCommands]));
		}

		$this->save($userId, $disabled);
	}

	/**
	 * Enable or disable every registered command for the user.
	 *
	 * @throws InvalidArgumentException
	 * @throws RuntimeException
	 * @return void
	 */
	public function setAll(int $userId, bool $enabled): void
	{
		if ($userId <= 0) {
			throw new InvalidArgumentException('User ID is required to change permissions.');
		}

		$disabled = $enabled
			? []
			: array_keys(array_filter(
				$this->registry->getAll(),
				static fn(AbstractCommand $command): bool => $command->isMutating()
			));

		$this->save($userId, $disabled);
	}

	/**
	 * Check the command changes data.
	 * @return bool
	 */
	private function isMutatingId(string $commandId): bool
	{
		$command = $this->registry->get($commandId);

		return $command !== null && $command->isMutating();
	}

	/**
	 * Store the disabled command list.
	 *
	 * @param list<string> $disabled
	 * @throws RuntimeException
	 * @return void
	 */
	private function save(int $userId, array $disabled): void
	{
		$row = PermissionTable::query()
			->setSelect(['USER_ID'])
			->setFilter(['=USER_ID' => $userId])
			->setLimit(1)
			->fetch();

		if ($disabled === []) {
			if (is_array($row)) {
				PermissionTable::delete($userId);
			}

			return;
		}

		$fields = [
			'DISABLED' => Json::encode(array_values(array_unique($disabled))),
			'UPDATED_AT' => new BxDateTime(),
		];

		$result = is_array($row)
			? PermissionTable::update($userId, $fields)
			: PermissionTable::add([
				...$fields,
				'CREATED_AT' => new BxDateTime(),
				'USER_ID' => $userId,
			]);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to save command permissions: ' . implode('; ', $result->getErrorMessages())
			);
		}
	}
}
