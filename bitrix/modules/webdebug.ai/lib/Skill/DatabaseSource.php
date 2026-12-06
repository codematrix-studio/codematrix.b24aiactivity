<?php

declare(strict_types=1);

namespace WD\AI\Skill;

/**
 * User-created skills stored in `wd_ai_skill`.
 *
 * A user sees only own skills; built-in skills come from `FileSource`.
 */
final class DatabaseSource implements SourceInterface
{
	/**
	 * @return list<Skill>
	 */
	public function getSkills(int $userId): array
	{
		return $this->getAllForAuthor($userId);
	}

	/**
	 * Get all skills of the author, including inactive ones.
	 *
	 * @return list<Skill>
	 */
	public function getAllForAuthor(int $userId, bool $activeOnly = true): array
	{
		if ($userId <= 0) {
			return [];
		}

		$filter = ['=AUTHOR_ID' => $userId];

		if ($activeOnly) {
			$filter['=IS_ACTIVE'] = 'Y';
		}

		$rows = SkillTable::query()
			->setSelect($this->getSelect())
			->setFilter($filter)
			->setOrder(['SORT' => 'ASC', 'NAME' => 'ASC', 'ID' => 'ASC'])
			->fetchAll();

		return array_values(array_map(
			static fn(array $row): Skill => self::fromRow($row),
			$rows
		));
	}

	/**
	 * @return Skill|null
	 */
	public function getSkill(string $code, int $userId): ?Skill
	{
		if ($userId <= 0 || $code === '') {
			return null;
		}

		$row = SkillTable::query()
			->setSelect($this->getSelect())
			->setFilter([
				'=AUTHOR_ID' => $userId,
				'=CODE' => $code,
				'=IS_ACTIVE' => 'Y',
			])
			->setLimit(1)
			->fetch();

		return is_array($row) ? self::fromRow($row) : null;
	}

	/**
	 * Map a database row to a skill.
	 *
	 * @param array<string, mixed> $row
	 * @return Skill
	 */
	public static function fromRow(array $row): Skill
	{
		return new Skill(
			authorId: (int)($row['AUTHOR_ID'] ?? 0),
			code: (string)($row['CODE'] ?? ''),
			content: (string)($row['CONTENT'] ?? ''),
			description: (string)($row['DESCRIPTION'] ?? ''),
			group: (string)($row['GROUP_CODE'] ?? ''),
			id: (int)($row['ID'] ?? 0),
			isActive: (string)($row['IS_ACTIVE'] ?? 'N') === 'Y',
			isExecutable: (string)($row['IS_EXECUTABLE'] ?? 'N') === 'Y',
			name: (string)($row['NAME'] ?? ''),
			sort: (int)($row['SORT'] ?? 500),
			source: Skill::SOURCE_CUSTOM,
		);
	}

	/**
	 * @return list<string>
	 */
	private function getSelect(): array
	{
		return [
			'ID',
			'AUTHOR_ID',
			'CODE',
			'NAME',
			'DESCRIPTION',
			'GROUP_CODE',
			'CONTENT',
			'IS_ACTIVE',
			'IS_EXECUTABLE',
			'SORT',
			'CREATED_AT',
			'UPDATED_AT',
		];
	}
}
