<?php

declare(strict_types=1);

namespace WD\AI\Skill;

use Throwable;

use WD\AI\Plugin\Api\Skill\SkillDefinition;
use WD\AI\Plugin\Api\Skill\SkillSourceInterface;
use WD\AI\Plugin\PluginRegistry;

/**
 * Merged skill registry.
 *
 * Built-in file skills and user database skills are collected from sources.
 * The first source wins when two sources return the same code.
 */
final class Registry
{
	/** @var list<SourceInterface> */
	private readonly array $sources;

	/**
	 * @param list<SourceInterface>|null $sources
	 */
	public function __construct(
		?array $sources = null,
		private readonly ?PluginRegistry $plugins = null,
	) {
		$this->sources = $sources ?? [
			new FileSource(),
			new CommandSkillSource(),
			new DatabaseSource(),
		];
	}

	/**
	 * Get all skills available to the user, keyed by code.
	 *
	 * @return array<string, Skill>
	 */
	public function getAll(int $userId): array
	{
		$result = [];

		foreach ($this->sources as $source) {
			foreach ($source->getSkills($userId) as $skill) {
				$result[$skill->code] ??= $skill;
			}
		}

		if ($this->plugins !== null) {
			foreach ($this->plugins->getSkills() as $definition) {
				$result[$definition->code] ??= $this->toSkill($definition);
			}

			foreach ($this->plugins->getSkillSources() as $source) {
				$this->mergeSource($result, $source, $userId);
			}
		}

		uasort(
			$result,
			static fn(Skill $left, Skill $right): int => [$left->sort, $left->code]
				<=> [$right->sort, $right->code]
		);

		return $result;
	}

	/**
	 * Get one skill available to the user.
	 *
	 * @return Skill|null
	 */
	public function get(string $code, int $userId): ?Skill
	{
		foreach ($this->sources as $source) {
			$skill = $source->getSkill($code, $userId);

			if ($skill !== null) {
				return $skill;
			}
		}

		if ($this->plugins === null) {
			return null;
		}

		foreach ($this->plugins->getSkills() as $definition) {
			if ($definition->code === $code) {
				return $this->toSkill($definition);
			}
		}

		foreach ($this->plugins->getSkillSources() as $source) {
			try {
				$definition = $source->getSkill($code, $userId);
			} catch (Throwable $error) {
				$this->logError($error);
				continue;
			}

			if ($definition !== null) {
				return $this->toSkill($definition);
			}
		}

		return null;
	}

	/**
	 * @param array<string, Skill> $result
	 */
	private function mergeSource(array &$result, SkillSourceInterface $source, int $userId): void
	{
		try {
			$skills = $source->getSkills($userId);
		} catch (Throwable $error) {
			$this->logError($error);
			return;
		}

		foreach ($skills as $definition) {
			$result[$definition->code] ??= $this->toSkill($definition);
		}
	}

	private function toSkill(SkillDefinition $definition): Skill
	{
		return new Skill(
			code: $definition->code,
			name: $definition->name,
			description: $definition->description,
			content: $definition->content,
			group: $definition->group,
			mode: '',
			sort: $definition->sort,
			isExecutable: $definition->executable,
			source: Skill::SOURCE_PLUGIN,
		);
	}

	private function logError(Throwable $error): void
	{
		if (function_exists('AddMessage2Log')) {
			\AddMessage2Log($error->getMessage(), 'webdebug.ai.plugins');
		}
	}
}
