<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api\Ui;

use InvalidArgumentException;

/**
 * Public declarative UI slot.
 */
final readonly class UiSlot
{
	private const ID_PATTERN = '#^[a-z0-9][a-z0-9._-]{0,63}$#';

	/**
	 * @param bool $admin Available to administrators only
	 */
	public function __construct(
		public string $id,
		public string $title,
		public string $content,
		public bool $admin = false,
		public int $priority = 500,
	) {
		if (preg_match(self::ID_PATTERN, $this->id) !== 1) {
			throw new InvalidArgumentException("UI slot ID `{$this->id}` is invalid.");
		}

		if (trim($this->title) === '') {
			throw new InvalidArgumentException("UI slot `{$this->id}` must have a title.");
		}

		if (trim($this->content) === '') {
			throw new InvalidArgumentException("UI slot `{$this->id}` must have content.");
		}
	}
}
