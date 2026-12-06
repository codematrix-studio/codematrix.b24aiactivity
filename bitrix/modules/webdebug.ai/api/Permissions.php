<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use InvalidArgumentException;
use RuntimeException;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Command\AbstractCommand;
use WD\AI\Bitrix\Access;
use WD\AI\Bitrix\User;

/**
 * Per-user command permissions.
 */
final class Permissions extends RouteGroup
{
	/**
	 * Get available commands grouped by identifier group.
	 * @return Response
	 */
	#[Route('GET', '/permissions/commands', summary: 'Get command permissions')]
	public function getPermissions(): Response
	{
		$userId = User::getId() ?? 0;
		$mode = $this->resolveMode($this->get['mode'] ?? null);

		return $this->router->respond200([
			'groups' => $this->container->commandPermissions()->getGroups($userId, $mode),
		]);
	}

	/**
	 * Enable or disable one command or all commands.
	 * @return Response
	 */
	#[Route('PUT', '/permissions/commands', summary: 'Update command permissions')]
	public function updatePermissions(): Response
	{
		if (!Access::canWrite()) {
			return $this->router->respond403('Only administrators can change command permissions');
		}

		$payload = is_array($this->data) ? $this->data : [];
		$enabled = $payload['enabled'] ?? null;
		$commandId = is_string($payload['command_id'] ?? null) ? trim($payload['command_id']) : '';
		$groupId = is_string($payload['group_id'] ?? null) ? trim($payload['group_id']) : '';
		$mode = $this->resolveMode($payload['mode'] ?? null);

		if (!is_bool($enabled)) {
			return $this->router->respond400('Parameter `enabled` must be a boolean');
		}

		$permissions = $this->container->commandPermissions();
		$userId = User::getId() ?? 0;

		try {
			if ($commandId !== '') {
				$permissions->setEnabled($userId, $commandId, $enabled);
			} elseif ($groupId !== '') {
				$permissions->setGroup($userId, $groupId, $enabled);
			} else {
				$permissions->setAll($userId, $enabled);
			}
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (RuntimeException $error) {
			return $this->router->respond500('Failed to update command permissions', $error->getMessage());
		}

		return $this->router->respond200([
			'groups' => $permissions->getGroups($userId, $mode),
		]);
	}

	private function resolveMode(mixed $value): string
	{
		return $value === AbstractCommand::MODE_PLAN
			? AbstractCommand::MODE_PLAN
			: AbstractCommand::MODE_ACTION;
	}
}
