<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api;

use InvalidArgumentException;

/**
 * Public plugin setting definition.
 */
final readonly class PluginSetting
{
	public const TYPE_BOOL = 'bool';

	public const TYPE_ENUM = 'enum';

	public const TYPE_INT = 'int';

	public const TYPE_STRING = 'string';

	private const TYPES = [self::TYPE_BOOL, self::TYPE_ENUM, self::TYPE_INT, self::TYPE_STRING];

	/**
	 * @param list<string> $values Enum values
	 */
	public function __construct(
		public string $key,
		public string $title,
		public string $type = self::TYPE_STRING,
		public mixed $default = null,
		public array $values = [],
		public ?int $min = null,
		public ?int $max = null,
		public string $description = '',
	) {
		if (preg_match('#^[a-z][a-z0-9_]{0,63}$#', $this->key) !== 1) {
			throw new InvalidArgumentException(
				"Plugin setting key `{$this->key}` must contain lowercase letters, digits and underscores."
			);
		}

		if (trim($this->title) === '') {
			throw new InvalidArgumentException("Plugin setting `{$this->key}` must have a title.");
		}

		if (!in_array($this->type, self::TYPES, true)) {
			throw new InvalidArgumentException("Plugin setting `{$this->key}` has an unknown type.");
		}

		if ($this->type === self::TYPE_ENUM && $this->values === []) {
			throw new InvalidArgumentException("Enum setting `{$this->key}` must declare values.");
		}
	}
}
