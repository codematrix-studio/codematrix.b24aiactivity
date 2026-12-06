<?php

declare(strict_types=1);

namespace WD\AI\Skill;

use InvalidArgumentException;

/**
 * Built-in skills stored in `skills/<code>/SKILL.md`.
 *
 * Files are versioned with the module and available to every user.
 */
final class FileSource implements SourceInterface
{
	private const CODE_PATTERN = '#^[a-z0-9][a-z0-9-]{0,63}$#';

	/**
	 * @param string|null $directory Absolute skills directory
	 * @param Parser $parser Skill file parser
	 */
	public function __construct(
		private readonly ?string $directory = null,
		private readonly Parser $parser = new Parser(),
	) {
	}

	/**
	 * @return list<Skill>
	 */
	public function getSkills(int $userId = 0): array
	{
		$directory = $this->getDirectory();
		$entries = is_dir($directory) ? scandir($directory) : [];

		if (!is_array($entries)) {
			return [];
		}

		$result = [];

		foreach ($entries as $entry) {
			if ($entry === '.' || $entry === '..') {
				continue;
			}

			$skill = $this->getSkill($entry, $userId);

			if ($skill !== null) {
				$result[] = $skill;
			}
		}

		usort(
			$result,
			static fn(Skill $left, Skill $right): int => [$left->sort, $left->code]
				<=> [$right->sort, $right->code]
		);

		return $result;
	}

	public function getSkill(string $code, int $userId = 0): ?Skill
	{
		// Built-in skills are available to every user; the parameter is part of the source contract.
		unset($userId);

		if (!preg_match(self::CODE_PATTERN, $code)) {
			return null;
		}

		$file = $this->getDirectory() . '/' . $code . '/SKILL.md';

		if (!is_file($file) || !is_readable($file)) {
			return null;
		}

		$raw = file_get_contents($file);

		if (!is_string($raw) || trim($raw) === '') {
			return null;
		}

		try {
			return $this->parser->parse($code, $raw);
		} catch (InvalidArgumentException) {
			return null;
		}
	}

	/**
	 * Get the built-in skills directory.
	 * @return string
	 */
	private function getDirectory(): string
	{
		return $this->directory ?? dirname(__DIR__, 2) . '/skills';
	}
}
