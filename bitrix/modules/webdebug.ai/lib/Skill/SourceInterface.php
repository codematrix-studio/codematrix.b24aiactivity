<?php

declare(strict_types=1);

namespace WD\AI\Skill;

/**
 * Source of skills.
 *
 * Sources are merged by the registry. A custom source must return only skills
 * available to the given user.
 */
interface SourceInterface
{
	/**
	 * Get skills available to the user.
	 *
	 * @return list<Skill>
	 */
	public function getSkills(int $userId): array;

	/**
	 * Get one skill available to the user.
	 *
	 * @return Skill|null
	 */
	public function getSkill(string $code, int $userId): ?Skill;
}
