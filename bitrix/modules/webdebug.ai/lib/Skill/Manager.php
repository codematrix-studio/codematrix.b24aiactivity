<?php

declare(strict_types=1);

namespace WD\AI\Skill;

use InvalidArgumentException;
use RuntimeException;

use Bitrix\Main\Type\DateTime as BxDateTime;

/**
 * Creates, updates and deletes user skills.
 *
 * Built-in skills are read-only. A user can manage only own skills.
 */
final class Manager
{
	private const CODE_PATTERN = '#^[a-z0-9][a-z0-9-]{0,63}$#';

	private const MAX_CODE_LENGTH = 64;

	private const MAX_CONTENT_LENGTH = 100_000;

	private const MAX_DESCRIPTION_LENGTH = 2_000;

	private const MAX_GROUP_LENGTH = 64;

	private const MAX_NAME_LENGTH = 255;

	private const MAX_SORT = 10_000;

	/**
	 * Create a user skill.
	 *
	 * @param array<string, mixed> $data
	 * @throws InvalidArgumentException
	 * @throws RuntimeException
	 * @return Skill
	 */
	public function create(int $userId, array $data): Skill
	{
		if ($userId <= 0) {
			throw new InvalidArgumentException('User is not authorized.');
		}

		$fields = $this->normalize($data);
		$code = (string)$fields['CODE'];

		if ((new FileSource())->getSkill($code, $userId) !== null) {
			throw new InvalidArgumentException("Skill code `{$code}` is reserved by a built-in skill.");
		}

		if ($this->findSkills($code, $userId) !== []) {
			throw new InvalidArgumentException("Skill code `{$code}` already exists.");
		}

		$now = new BxDateTime();
		$result = SkillTable::add([
			'AUTHOR_ID' => $userId,
			'CODE' => $code,
			'CONTENT' => $fields['CONTENT'],
			'CREATED_AT' => $now,
			'UPDATED_AT' => $now,
			'DESCRIPTION' => $fields['DESCRIPTION'],
			'GROUP_CODE' => $fields['GROUP_CODE'],
			'IS_ACTIVE' => $fields['IS_ACTIVE'],
			'IS_EXECUTABLE' => $fields['IS_EXECUTABLE'],
			'NAME' => $fields['NAME'],
			'SORT' => $fields['SORT'],
		]);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to create a skill: ' . implode('; ', $result->getErrorMessages())
			);
		}

		return new Skill(
			authorId: $userId,
			code: $code,
			content: (string)$fields['CONTENT'],
			description: (string)$fields['DESCRIPTION'],
			group: (string)$fields['GROUP_CODE'],
			id: (int)$result->getId(),
			isActive: (string)$fields['IS_ACTIVE'] === 'Y',
			isExecutable: (string)$fields['IS_EXECUTABLE'] === 'Y',
			name: (string)$fields['NAME'],
			sort: (int)$fields['SORT'],
			source: Skill::SOURCE_CUSTOM,
		);
	}

	/**
	 * Update a user skill.
	 *
	 * @param array<string, mixed> $data
	 * @throws InvalidArgumentException
	 * @throws RuntimeException
	 * @return Skill
	 */
	public function update(int $userId, string $code, array $data): Skill
	{
		if ($userId <= 0) {
			throw new InvalidArgumentException('User is not authorized.');
		}

		$existing = $this->findSkill($userId, $this->normalizeCode($code));

		if ($existing === null) {
			throw new InvalidArgumentException("Skill `{$code}` is not found.");
		}

		$newCode = $this->normalizeCode((string)($data['code'] ?? $existing->code));

		if ($newCode !== $existing->code) {
			if ((new FileSource())->getSkill($newCode, $userId) !== null) {
				throw new InvalidArgumentException(
					"Skill code `{$newCode}` is reserved by a built-in skill."
				);
			}

			foreach ($this->findSkills($newCode, $userId) as $skill) {
				if ($skill->id !== $existing->id) {
					throw new InvalidArgumentException("Skill code `{$newCode}` already exists.");
				}
			}
		}

		$fields = $this->normalize([
			'code' => $newCode,
			'content' => $data['content'] ?? $existing->content,
			'description' => $data['description'] ?? $existing->description,
			'group' => $data['group'] ?? $existing->group,
			'is_active' => $data['is_active'] ?? $existing->isActive,
			'is_executable' => $data['is_executable'] ?? $existing->isExecutable,
			'name' => $data['name'] ?? $existing->name,
			'sort' => $data['sort'] ?? $existing->sort,
		]);

		$result = SkillTable::update($existing->id, [
			'CODE' => $fields['CODE'],
			'CONTENT' => $fields['CONTENT'],
			'UPDATED_AT' => new BxDateTime(),
			'DESCRIPTION' => $fields['DESCRIPTION'],
			'GROUP_CODE' => $fields['GROUP_CODE'],
			'IS_ACTIVE' => $fields['IS_ACTIVE'],
			'IS_EXECUTABLE' => $fields['IS_EXECUTABLE'],
			'NAME' => $fields['NAME'],
			'SORT' => $fields['SORT'],
		]);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to update the skill: ' . implode('; ', $result->getErrorMessages())
			);
		}

		return new Skill(
			authorId: $userId,
			code: (string)$fields['CODE'],
			content: (string)$fields['CONTENT'],
			description: (string)$fields['DESCRIPTION'],
			group: (string)$fields['GROUP_CODE'],
			id: $existing->id,
			isActive: (string)$fields['IS_ACTIVE'] === 'Y',
			isExecutable: (string)$fields['IS_EXECUTABLE'] === 'Y',
			name: (string)$fields['NAME'],
			sort: (int)$fields['SORT'],
			source: Skill::SOURCE_CUSTOM,
		);
	}

	/**
	 * Delete a user skill.
	 *
	 * @throws InvalidArgumentException
	 * @throws RuntimeException
	 * @return void
	 */
	public function delete(int $userId, string $code): void
	{
		if ($userId <= 0) {
			throw new InvalidArgumentException('User is not authorized.');
		}

		$code = $this->normalizeCode($code);
		$existing = $this->findSkill($userId, $code);

		if ($existing === null) {
			throw new InvalidArgumentException("Skill `{$code}` is not found.");
		}

		$result = SkillTable::delete($existing->id);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to delete the skill: ' . implode('; ', $result->getErrorMessages())
			);
		}
	}

	/**
	 * Find one skill of the user, including inactive skills.
	 *
	 * @return Skill|null
	 */
	private function findSkill(int $userId, string $code): ?Skill
	{
		foreach ((new DatabaseSource())->getAllForAuthor($userId, false) as $skill) {
			if ($skill->code === $code) {
				return $skill;
			}
		}

		return null;
	}

	/**
	 * Find all skills of the user by code.
	 *
	 * @return list<Skill>
	 */
	private function findSkills(string $code, int $userId): array
	{
		$skill = $this->findSkill($userId, $code);

		return $skill === null ? [] : [$skill];
	}

	/**
	 * Normalize and validate skill fields.
	 *
	 * @param array<string, mixed> $data
	 * @throws InvalidArgumentException
	 * @return array<string, mixed>
	 */
	private function normalize(array $data): array
	{
		$code = $this->normalizeCode((string)($data['code'] ?? ''));
		$name = trim((string)($data['name'] ?? ''));
		$description = trim((string)($data['description'] ?? ''));
		$content = trim((string)($data['content'] ?? ''));
		$group = trim((string)($data['group'] ?? ''));

		if ($name === '') {
			throw new InvalidArgumentException('Skill name must not be empty.');
		}

		if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
			throw new InvalidArgumentException(
				'Skill name must not exceed ' . self::MAX_NAME_LENGTH . ' characters.'
			);
		}

		if ($description === '') {
			throw new InvalidArgumentException('Skill description must not be empty.');
		}

		if (mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
			throw new InvalidArgumentException(
				'Skill description must not exceed ' . self::MAX_DESCRIPTION_LENGTH . ' characters.'
			);
		}

		if ($content === '') {
			throw new InvalidArgumentException('Skill content must not be empty.');
		}

		if (mb_strlen($group) > self::MAX_GROUP_LENGTH) {
			throw new InvalidArgumentException(
				'Skill group must not exceed ' . self::MAX_GROUP_LENGTH . ' characters.'
			);
		}

		if (mb_strlen($content) > self::MAX_CONTENT_LENGTH) {
			throw new InvalidArgumentException(
				'Skill content must not exceed ' . self::MAX_CONTENT_LENGTH . ' characters.'
			);
		}

		$sort = (int)($data['sort'] ?? 500);

		return [
			'CODE' => $code,
			'CONTENT' => $content,
			'DESCRIPTION' => $description,
			'GROUP_CODE' => $group,
			'IS_ACTIVE' => (bool)($data['is_active'] ?? true) ? 'Y' : 'N',
			'IS_EXECUTABLE' => (bool)($data['is_executable'] ?? false) ? 'Y' : 'N',
			'NAME' => $name,
			'SORT' => max(0, min($sort, self::MAX_SORT)),
		];
	}

	/**
	 * @throws InvalidArgumentException
	 * @return string
	 */
	private function normalizeCode(string $code): string
	{
		$code = strtolower(trim($code));

		if ($code === '' || mb_strlen($code) > self::MAX_CODE_LENGTH) {
			throw new InvalidArgumentException('Skill code must not be empty or too long.');
		}

		if (preg_match(self::CODE_PATTERN, $code) !== 1) {
			throw new InvalidArgumentException(
				'Skill code may contain only lowercase letters, digits and dashes.'
			);
		}

		return $code;
	}
}
