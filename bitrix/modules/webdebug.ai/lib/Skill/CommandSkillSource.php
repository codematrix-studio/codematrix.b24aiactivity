<?php

declare(strict_types=1);

namespace WD\AI\Skill;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\PromptCatalog;
use WD\AI\Command\Registry as CommandRegistry;
use WD\AI\Localization\Loc;

/**
 * Generated skill with the full command catalog.
 *
 * The system prompt contains only command IDs and titles. Full descriptions,
 * parameters, hints and examples are loaded from this skill on demand.
 */
final class CommandSkillSource implements SourceInterface
{
	public const CODE = 'commands';

	private readonly PromptCatalog $catalog;

	/**
	 * @param CommandRegistry|null $commands
	 * @param PromptCatalog|null $catalog
	 */
	public function __construct(
		?CommandRegistry $commands = null,
		?PromptCatalog $catalog = null,
	) {
		$this->catalog = $catalog ?? new PromptCatalog($commands ?? new CommandRegistry());
	}

	/**
	 * @return list<Skill>
	 */
	public function getSkills(int $userId = 0): array
	{
		unset($userId);

		return [$this->metadata('')];
	}

	/**
	 * @return Skill|null
	 */
	public function getSkill(string $code, int $userId = 0): ?Skill
	{
		unset($userId);

		if ($code !== self::CODE) {
			return null;
		}

		$content = trim((string)Loc::getMessage('NOTE', class: self::class))
			. "\n\n"
			. $this->catalog->buildGroupList();

		return $this->metadata($content);
	}

	/**
	 * @param string $content
	 * @return Skill
	 */
	private function metadata(string $content): Skill
	{
		return new Skill(
			code: self::CODE,
			name: (string)Loc::getMessage('NAME', class: self::class),
			description: (string)Loc::getMessage('DESCRIPTION', class: self::class),
			content: $content,
			group: (string)Loc::getMessage('GROUP', class: self::class),
			sort: 10,
		);
	}
}
