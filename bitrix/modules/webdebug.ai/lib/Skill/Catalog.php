<?php

declare(strict_types=1);

namespace WD\AI\Skill;

use WD\AI\Localization\Loc;

/**
 * Builds the skill section of the system prompt.
 *
 * Only short metadata is included; full skill bodies are loaded on demand by
 * the model through the `ai:skill` command.
 */
final class Catalog
{
	private const MAX_NAME_LENGTH = 120;

	private const MAX_DESCRIPTION_LENGTH = 500;

	/**
	 * @param Registry $registry Skill registry
	 */
	public function __construct(
		private readonly Registry $registry,
	) {
	}

	/**
	 * Build the skill catalog.
	 *
	 * @param int $userId Current user
	 * @return string Empty string when no skills are available
	 */
	public function build(int $userId): string
	{
		$skills = $this->registry->getAll($userId);

		if ($skills === []) {
			return '';
		}

		$lines = [
			Loc::getMessage('HEADING', class: static::class),
			Loc::getMessage('INTRO', class: static::class),
			Loc::getMessage('CODE_STYLE', class: static::class),
			Loc::getMessage('CODES', class: static::class),
			Loc::getMessage('MULTIPLE', class: static::class),
			Loc::getMessage('LOADING', class: static::class),
			Loc::getMessage('NOT_RELOAD', class: static::class),
			Loc::getMessage('NOT_COMMAND', class: static::class),
			Loc::getMessage('AFTER_LOAD', class: static::class),
			Loc::getMessage('SECURITY', class: static::class),
			'',
			Loc::getMessage('AVAILABLE', class: static::class),
		];

		foreach ($skills as $skill) {
			$lines[] = '- `' . $skill->code . '` — ' . $this->formatSkill($skill);
		}

		return implode("\n", $lines);
	}

	/**
	 * Format one skill line.
	 * @return string
	 */
	private function formatSkill(Skill $skill): string
	{
		$name = $this->compact($skill->name, self::MAX_NAME_LENGTH);
		$description = $this->compact($skill->description, self::MAX_DESCRIPTION_LENGTH);

		if ($description === '') {
			return $name;
		}

		return $name . ': ' . $description;
	}

	private function compact(string $value, int $limit): string
	{
		$value = preg_replace('/\s+/u', ' ', trim($value)) ?? $value;

		return mb_strlen($value) > $limit ? mb_substr($value, 0, $limit) . '…' : $value;
	}
}
