<?php

declare(strict_types=1);

namespace WD\AI\Skill;

use InvalidArgumentException;

/**
 * Parses a `SKILL.md` file with a small YAML-like front matter.
 *
 * `name` is the skill code and must match the directory. `title` is the display
 * name, `group` is the display group. Only scalar values are supported.
 * Unknown keys are ignored. The body is the Markdown after the closing `---`
 * line.
 */
final class Parser
{
	private const CODE_PATTERN = '#^[a-z0-9][a-z0-9-]{0,63}$#';

	private const DELIMITER = '---';

	/**
	 * Parse a skill file.
	 *
	 * @throws InvalidArgumentException
	 * @return Skill
	 */
	public function parse(string $code, string $raw): Skill
	{
		$raw = str_replace(["\r\n", "\r"], "\n", $raw);
		$meta = [];
		$content = trim($raw);

		if (str_starts_with($raw, self::DELIMITER . "\n")) {
			$end = strpos($raw, "\n" . self::DELIMITER . "\n", strlen(self::DELIMITER) + 1);

			if ($end !== false) {
				$frontMatter = substr($raw, strlen(self::DELIMITER) + 1, $end - strlen(self::DELIMITER) - 1);
				$meta = $this->parseFrontMatter($frontMatter);
				$content = trim(substr($raw, $end + strlen(self::DELIMITER) + 2));
			}
		}

		if ($content === '') {
			throw new InvalidArgumentException("Skill `{$code}` has no content.");
		}

		$skillCode = $this->stringValue($meta['name'] ?? '');

		if ($skillCode === '') {
			$skillCode = $code;
		}

		if (preg_match(self::CODE_PATTERN, $skillCode) !== 1 || $skillCode !== $code) {
			throw new InvalidArgumentException(
				"Skill `{$code}` must have a valid `name` equal to its directory code."
			);
		}

		$name = $this->stringValue($meta['title'] ?? '');

		if ($name === '') {
			$name = $skillCode;
		}

		$group = $this->stringValue($meta['group'] ?? null);

		return new Skill(
			code: $skillCode,
			name: $name,
			description: $this->stringValue($meta['description'] ?? null),
			content: $content,
			group: $group,
			isExecutable: $this->boolValue($meta['executable'] ?? null),
			mode: $this->stringValue($meta['mode'] ?? null),
			sort: $this->intValue($meta['sort'] ?? null, 500),
		);
	}

	/**
	 * @return array<string, string>
	 */
	private function parseFrontMatter(string $frontMatter): array
	{
		$result = [];

		foreach (explode("\n", $frontMatter) as $line) {
			$line = trim($line);

			if ($line === '' || str_starts_with($line, '#')) {
				continue;
			}

			$separator = strpos($line, ':');

			if ($separator === false) {
				continue;
			}

			$key = trim(substr($line, 0, $separator));
			$value = trim(substr($line, $separator + 1));

			if ($key !== '') {
				$result[$key] = $this->unquote($value);
			}
		}

		return $result;
	}

	private function unquote(string $value): string
	{
		if ($value === '') {
			return '';
		}

		$first = $value[0];
		$last = $value[strlen($value) - 1];

		if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
			return substr($value, 1, -1);
		}

		return $value;
	}

	private function stringValue(mixed $value): string
	{
		return is_string($value) ? trim($value) : '';
	}

	private function intValue(mixed $value, int $default): int
	{
		if (!is_string($value) || !ctype_digit($value)) {
			return $default;
		}

		return max(1, (int)$value);
	}

	private function boolValue(mixed $value): bool
	{
		if (!is_string($value)) {
			return false;
		}

		return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'y', 'on'], true);
	}
}
