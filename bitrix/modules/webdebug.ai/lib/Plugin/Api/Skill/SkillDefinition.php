<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api\Skill;

use InvalidArgumentException;

/**
 * Public skill definition contributed by a plugin.
 */
final readonly class SkillDefinition
{
	private const CODE_PATTERN = '#^[a-z0-9][a-z0-9-]{0,63}$#';

	public function __construct(
		public string $code,
		public string $name,
		public string $description,
		public string $content,
		public string $group = '',
		public bool $executable = false,
		public int $sort = 500,
	) {
		if (preg_match(self::CODE_PATTERN, $this->code) !== 1) {
			throw new InvalidArgumentException("Skill code `{$this->code}` is invalid.");
		}

		if (trim($this->name) === '') {
			throw new InvalidArgumentException("Skill `{$this->code}` must have a name.");
		}

		if (trim($this->description) === '') {
			throw new InvalidArgumentException("Skill `{$this->code}` must have a description.");
		}

		if (trim($this->content) === '') {
			throw new InvalidArgumentException("Skill `{$this->code}` must have content.");
		}
	}
}
