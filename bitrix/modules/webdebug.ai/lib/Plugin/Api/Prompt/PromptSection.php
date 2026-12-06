<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api\Prompt;

use InvalidArgumentException;

/**
 * Public section added to the system prompt by a plugin.
 */
final readonly class PromptSection
{
	private const ID_PATTERN = '#^[a-z0-9][a-z0-9._-]{0,63}$#';

	/**
	 * @param list<string> $modes Empty means all modes
	 */
	public function __construct(
		public string $id,
		public string $title,
		public string $content,
		public int $priority = 500,
		public array $modes = [],
	) {
		if (preg_match(self::ID_PATTERN, $this->id) !== 1) {
			throw new InvalidArgumentException("Prompt section ID `{$this->id}` is invalid.");
		}

		if (trim($this->title) === '') {
			throw new InvalidArgumentException("Prompt section `{$this->id}` must have a title.");
		}

		if (trim($this->content) === '') {
			throw new InvalidArgumentException("Prompt section `{$this->id}` must have content.");
		}

		foreach ($this->modes as $mode) {
			if (!in_array($mode, ['action', 'plan'], true)) {
				throw new InvalidArgumentException(
					"Prompt section `{$this->id}` has an unknown mode `{$mode}`."
				);
			}
		}
	}
}
