<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api\Skill;

/**
 * Public source of plugin skills.
 */
interface SkillSourceInterface
{
	/**
	 * Get skills available to the user.
	 *
	 * @return list<SkillDefinition>
	 */
	public function getSkills(int $userId): array;

	/**
	 * Get one skill available to the user.
	 *
	 * @return SkillDefinition|null
	 */
	public function getSkill(string $code, int $userId): ?SkillDefinition;
}
