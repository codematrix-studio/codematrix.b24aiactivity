<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use InvalidArgumentException;
use Throwable;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Audit\ExecutionContext;
use WD\AI\Bitrix\User;
use WD\AI\Security\Exception\AccessDeniedException;
use WD\AI\Security\Exception\CommandNotFoundException;

/**
 * Registered commands catalog.
 */
final class Commands extends RouteGroup
{
	/**
	 * Get all registered commands with their JSON schemas.
	 * @return Response
	 */
	#[Route('GET', '/commands', summary: 'Get the command catalog')]
	public function getCommands(): Response
	{
		$registry = $this->container->commandRegistry();

		return $this->router->respond200([
			'groups' => $registry->getGroups(),
			'commands' => $registry->getCatalog(),
		]);
	}

	/**
	 * Get one command.
	 * @return Response
	 */
	#[Route('GET', '/commands/{id:string}', summary: 'Get one command')]
	public function getCommand(): Response
	{
		$registry = $this->container->commandRegistry();
		$command = $registry->get((string)($this->macros['id'] ?? ''));

		if ($command === null) {
			return $this->router->respond404('Command not found');
		}

		return $this->router->respond200($registry->describe($command));
	}

	/**
	 * Execute a command through the Security Gateway.
	 * @return Response
	 */
	#[Route('POST', '/commands/{id:string}/execute', summary: 'Execute a command')]
	public function executeCommand(): Response
	{
		$commandId = (string)($this->macros['id'] ?? '');
		$payload = is_array($this->data) ? $this->data : [];
		$params = is_array($payload['params'] ?? null) ? $payload['params'] : [];
		$mode = is_string($payload['mode'] ?? null) ? $payload['mode'] : '';

		if ($mode === '') {
			return $this->router->respond400('Parameter `mode` is required');
		}

		try {
			$result = $this->container->gateway()->execute(
				ExecutionContext::api(User::getId() ?? 0),
				$commandId,
				$params,
				$mode
			);
		} catch (CommandNotFoundException $error) {
			return $this->router->respond404($error->getMessage());
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (AccessDeniedException $error) {
			return $this->router->respond403($error->getMessage());
		} catch (Throwable $error) {
			return $this->router->respond500('Command execution failed', $error->getMessage());
		}

		return $this->router->respond200([
			'command' => $commandId,
			'result' => $result,
		]);
	}
}
