<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlock;
use CIBlockElement;
use CIBlockResult;
use CIBlockSection;
use CUtil;

/**
 * Builds a code for a new element or section from the iblock field settings.
 */
final class IblockCode
{
	private function __construct()
	{
	}

	/**
	 * Prepare a code according to the iblock field settings.
	 *
	 * A code is generated from the name when the field is required or unique.
	 * When the field must be unique, a numeric suffix is appended to a duplicate.
	 */
	public static function prepare(
		int $iblockId,
		string $field,
		string $name,
		string $code,
		bool $isSection,
		int $excludeId = 0,
	): string {
		$settings = CIBlock::GetFields($iblockId)[$field] ?? [];
		$required = (string)($settings['IS_REQUIRED'] ?? 'N') === 'Y';
		$defaults = is_array($settings['DEFAULT_VALUE'] ?? null)
			? $settings['DEFAULT_VALUE']
			: [];
		$unique = (string)($defaults['UNIQUE'] ?? 'N') === 'Y';

		if ($code === '' && ($required || $unique)) {
			$code = self::generate($name, $defaults, $isSection);
		}

		if ($code !== '' && $unique) {
			$code = self::makeUnique($iblockId, $code, $isSection, $excludeId);
		}

		return $code;
	}

	/**
	 * Generate a code from the name using the field transliteration settings.
	 *
	 * @param array<string, mixed> $settings
	 */
	private static function generate(string $name, array $settings, bool $isSection): string
	{
		$code = (string)CUtil::translit($name, LANGUAGE_ID, [
			'change_case' => self::getChangeCase($settings),
			'delete_repeat_replace' => (string)($settings['TRANS_EAT'] ?? 'Y') === 'Y',
			'max_len' => (int)($settings['TRANS_LEN'] ?? 100),
			'replace_other' => (string)($settings['TRANS_OTHER'] ?? '_'),
			'replace_space' => (string)($settings['TRANS_SPACE'] ?? '_'),
		]);

		if ($code !== '') {
			return $code;
		}

		return $isSection ? 'section' : 'element';
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return string|false
	 */
	private static function getChangeCase(array $settings): string|false
	{
		$case = (string)($settings['TRANS_CASE'] ?? 'L');

		return in_array($case, ['L', 'U'], true) ? $case : false;
	}

	/**
	 * Append an index until the code is unique inside the iblock.
	 */
	private static function makeUnique(int $iblockId, string $code, bool $isSection, int $excludeId): string
	{
		$candidate = $code;
		$index = 1;

		while (self::exists($iblockId, $candidate, $isSection, $excludeId)) {
			$candidate = $code . '_' . $index;
			$index++;
		}

		return $candidate;
	}

	/**
	 * Check whether the code is already used in the iblock.
	 */
	private static function exists(int $iblockId, string $code, bool $isSection, int $excludeId): bool
	{
		$filter = [
			'CODE' => $code,
			'IBLOCK_ID' => $iblockId,
		];

		if ($excludeId > 0) {
			$filter['!ID'] = $excludeId;
		}

		if ($isSection) {
			$result = CIBlockSection::GetList(
				[],
				$filter,
				false,
				['ID'],
				['nTopCount' => 1]
			);
		} else {
			$result = CIBlockElement::GetList(
				[],
				$filter,
				false,
				['nTopCount' => 1],
				['ID']
			);
		}

		return $result instanceof CIBlockResult && is_array($result->Fetch());
	}
}
