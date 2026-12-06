<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use InvalidArgumentException;
use RuntimeException;

use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Bitrix\User;
use WD\AI\Skill\Skill;

/**
 * User skills and built-in skills.
 */
final class Skills extends RouteGroup
{
	/**
	 * Get skills available to the current user.
	 * @return Response
	 */
	#[Route('GET', '/skills', summary: 'Get available skills')]
	public function getSkills(): Response
	{
		$userId = $this->getUserId();

		if ($userId === null) {
			return $this->router->respond401('User is not authorized');
		}

		$skills = array_values(array_map(
			static fn(Skill $skill): array => $skill->toArray(),
			$this->container->skillRegistry()->getAll($userId)
		));

		return $this->router->respond200(['skills' => $skills]);
	}

	/**
	 * Get one skill with its content.
	 * @return Response
	 */
	#[Route('GET', '/skills/{code:string}', summary: 'Get one skill')]
	public function getSkill(): Response
	{
		$userId = $this->getUserId();

		if ($userId === null) {
			return $this->router->respond401('User is not authorized');
		}

		$code = (string)($this->macros['code'] ?? '');
		$skill = $this->container->skillRegistry()->get($code, $userId);

		if ($skill === null) {
			return $this->router->respond404('Skill not found');
		}

		return $this->router->respond200(['skill' => $skill->toArray(true)]);
	}

	/**
	 * Create a user skill.
	 * @return Response
	 */
	#[Route('POST', '/skills', summary: 'Create a skill')]
	public function createSkill(): Response
	{
		$userId = $this->getUserId();

		if ($userId === null) {
			return $this->router->respond401('User is not authorized');
		}

		try {
			$skill = $this->container->skillManager()->create($userId, $this->getPayload());
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (RuntimeException $error) {
			return $this->router->respond500('Failed to create the skill', $error->getMessage());
		}

		return $this->router->respond200(['skill' => $skill->toArray(true)]);
	}

	/**
	 * Update a user skill.
	 * @return Response
	 */
	#[Route('PUT', '/skills/{code:string}', summary: 'Update a skill')]
	public function updateSkill(): Response
	{
		$userId = $this->getUserId();

		if ($userId === null) {
			return $this->router->respond401('User is not authorized');
		}

		try {
			$skill = $this->container->skillManager()->update(
				$userId,
				(string)($this->macros['code'] ?? ''),
				$this->getPayload()
			);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (RuntimeException $error) {
			return $this->router->respond500('Failed to update the skill', $error->getMessage());
		}

		return $this->router->respond200(['skill' => $skill->toArray(true)]);
	}

	/**
	 * Delete a user skill.
	 * @return Response
	 */
	#[Route('DELETE', '/skills/{code:string}', summary: 'Delete a skill')]
	public function deleteSkill(): Response
	{
		$userId = $this->getUserId();

		if ($userId === null) {
			return $this->router->respond401('User is not authorized');
		}

		try {
			$this->container->skillManager()->delete($userId, (string)($this->macros['code'] ?? ''));
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (RuntimeException $error) {
			return $this->router->respond500('Failed to delete the skill', $error->getMessage());
		}

		return $this->router->respond200(['deleted' => true]);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function getPayload(): array
	{
		return is_array($this->data) ? $this->data : [];
	}

	/**
	 * @return int|null
	 */
	private function getUserId(): ?int
	{
		$userId = User::getId() ?? 0;

		return $userId > 0 ? $userId : null;
	}
}
