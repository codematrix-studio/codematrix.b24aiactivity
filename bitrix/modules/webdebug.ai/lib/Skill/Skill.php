<?php

declare(strict_types=1);

namespace WD\AI\Skill;

/**
 * Immutable skill data.
 *
 * A skill is an instruction for the AI, not an executable capability. It is
 * loaded on demand and never bypasses commands, permissions or confirmations.
 */
final readonly class Skill
{
	public const SOURCE_BUILTIN = 'builtin';

	public const SOURCE_CUSTOM = 'custom';

	public const SOURCE_PLUGIN = 'plugin';

	public function __construct(
		public string $code,
		public string $name,
		public string $description,
		public string $content,
		public string $group = '',
		public string $source = self::SOURCE_BUILTIN,
		public string $mode = '',
		public int $sort = 500,
		public int $authorId = 0,
		public int $id = 0,
		public bool $isActive = true,
		public bool $isExecutable = false,
	) {
	}

	/**
	 * Get the skill as an API payload.
	 *
	 * @param bool $withContent Include the Markdown body
	 * @return array<string, mixed>
	 */
	public function toArray(bool $withContent = false): array
	{
		$result = [
			'author_id' => $this->authorId,
			'code' => $this->code,
			'description' => $this->description,
			'group' => $this->group,
			'id' => $this->id,
			'is_active' => $this->isActive,
			'is_executable' => $this->isExecutable,
			'mode' => $this->mode,
			'name' => $this->name,
			'sort' => $this->sort,
			'source' => $this->source,
		];

		if ($withContent) {
			$result['content'] = $this->content;
		}

		return $result;
	}
}
