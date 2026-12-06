<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CDBResult;
use CIBlockElement;
use CIBlockResult;
use CIBlockSection;

use Bitrix\Iblock\InheritedProperty\BaseTemplate as BxBaseTemplate;
use Bitrix\Iblock\InheritedProperty\ElementTemplates as BxElementTemplates;
use Bitrix\Iblock\InheritedProperty\SectionTemplates as BxSectionTemplates;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\RowSchema;

/**
 * Shared iblock field definitions and read helpers.
 */
final class IblockData
{
	/**
	 * Columns of `b_iblock_element` and their normalization types.
	 *
	 * @var array<string, string>
	 */
	public const ELEMENT_FIELDS = [
		'ID' => 'int',
		'TIMESTAMP_X' => 'datetime',
		'MODIFIED_BY' => 'int',
		'DATE_CREATE' => 'datetime',
		'CREATED_BY' => 'int',
		'IBLOCK_ID' => 'int',
		'IBLOCK_SECTION_ID' => 'int',
		'ACTIVE' => 'bool',
		'ACTIVE_FROM' => 'datetime',
		'ACTIVE_TO' => 'datetime',
		'SORT' => 'int',
		'NAME' => 'string',
		'PREVIEW_PICTURE' => 'int',
		'PREVIEW_TEXT' => 'string',
		'PREVIEW_TEXT_TYPE' => 'string',
		'DETAIL_PICTURE' => 'int',
		'DETAIL_TEXT' => 'string',
		'DETAIL_TEXT_TYPE' => 'string',
		'SEARCHABLE_CONTENT' => 'string',
		'WF_STATUS_ID' => 'int',
		'WF_PARENT_ELEMENT_ID' => 'int',
		'WF_NEW' => 'bool',
		'WF_LOCKED_BY' => 'int',
		'WF_DATE_LOCK' => 'datetime',
		'WF_COMMENTS' => 'string',
		'IN_SECTIONS' => 'bool',
		'XML_ID' => 'string',
		'CODE' => 'string',
		'TAGS' => 'string',
		'TMP_ID' => 'string',
		'WF_LAST_HISTORY_ID' => 'int',
		'SHOW_COUNTER' => 'int',
		'SHOW_COUNTER_START' => 'datetime',
	];

	/**
	 * Columns of `b_iblock_section` and their normalization types.
	 *
	 * @var array<string, string>
	 */
	public const SECTION_FIELDS = [
		'ID' => 'int',
		'TIMESTAMP_X' => 'datetime',
		'MODIFIED_BY' => 'int',
		'DATE_CREATE' => 'datetime',
		'CREATED_BY' => 'int',
		'IBLOCK_ID' => 'int',
		'IBLOCK_SECTION_ID' => 'int',
		'ACTIVE' => 'bool',
		'GLOBAL_ACTIVE' => 'bool',
		'SORT' => 'int',
		'NAME' => 'string',
		'PICTURE' => 'int',
		'LEFT_MARGIN' => 'int',
		'RIGHT_MARGIN' => 'int',
		'DEPTH_LEVEL' => 'int',
		'DESCRIPTION' => 'string',
		'DESCRIPTION_TYPE' => 'string',
		'SEARCHABLE_CONTENT' => 'string',
		'CODE' => 'string',
		'XML_ID' => 'string',
		'TMP_ID' => 'string',
		'DETAIL_PICTURE' => 'int',
	];

	/**
	 * Property fields returned by `CIBlockElement::GetProperty()`.
	 *
	 * @var array<string, string>
	 */
	public const PROPERTY_FIELDS = [
		'ID' => 'int',
		'TIMESTAMP_X' => 'datetime',
		'IBLOCK_ID' => 'int',
		'NAME' => 'string',
		'ACTIVE' => 'bool',
		'SORT' => 'int',
		'CODE' => 'string',
		'DEFAULT_VALUE' => 'string',
		'PROPERTY_TYPE' => 'string',
		'ROW_COUNT' => 'int',
		'COL_COUNT' => 'int',
		'LIST_TYPE' => 'string',
		'MULTIPLE' => 'bool',
		'XML_ID' => 'string',
		'FILE_TYPE' => 'string',
		'MULTIPLE_CNT' => 'int',
		'TMP_ID' => 'string',
		'LINK_IBLOCK_ID' => 'int',
		'WITH_DESCRIPTION' => 'bool',
		'SEARCHABLE' => 'bool',
		'FILTRABLE' => 'bool',
		'IS_REQUIRED' => 'bool',
		'VERSION' => 'int',
		'USER_TYPE' => 'string',
		'USER_TYPE_SETTINGS' => 'array',
		'HINT' => 'string',
		'PROPERTY_VALUE_ID' => 'int',
		'VALUE' => 'string',
		'DESCRIPTION' => 'string',
		'VALUE_ENUM' => 'int',
		'VALUE_XML_ID' => 'string',
		'VALUE_SORT' => 'int',
		'VALUE_NUM' => 'float',
	];

	/**
	 * SEO template codes of an iblock element.
	 *
	 * @var list<string>
	 */
	public const ELEMENT_IPROPERTY_CODES = [
		'ELEMENT_PAGE_TITLE',
		'ELEMENT_META_TITLE',
		'ELEMENT_META_KEYWORDS',
		'ELEMENT_META_DESCRIPTION',
		'ELEMENT_PREVIEW_PICTURE_FILE_ALT',
		'ELEMENT_PREVIEW_PICTURE_FILE_TITLE',
		'ELEMENT_PREVIEW_PICTURE_FILE_NAME',
		'ELEMENT_DETAIL_PICTURE_FILE_ALT',
		'ELEMENT_DETAIL_PICTURE_FILE_TITLE',
		'ELEMENT_DETAIL_PICTURE_FILE_NAME',
	];

	/**
	 * SEO template codes of an iblock section.
	 *
	 * @var list<string>
	 */
	public const SECTION_IPROPERTY_CODES = [
		'SECTION_PAGE_TITLE',
		'SECTION_META_TITLE',
		'SECTION_META_KEYWORDS',
		'SECTION_META_DESCRIPTION',
		'SECTION_PICTURE_FILE_ALT',
		'SECTION_PICTURE_FILE_TITLE',
		'SECTION_PICTURE_FILE_NAME',
		'SECTION_DETAIL_PICTURE_FILE_ALT',
		'SECTION_DETAIL_PICTURE_FILE_TITLE',
		'SECTION_DETAIL_PICTURE_FILE_NAME',
	];

	/**
	 * Property fields excluded from the response.
	 *
	 * @var list<string>
	 */
	private const PROPERTY_EXCLUDE = [
		'TIMESTAMP_X',
		'IBLOCK_ID',
		'SORT',
		'DEFAULT_VALUE',
		'ROW_COUNT',
		'COL_COUNT',
		'LIST_TYPE',
		'FILE_TYPE',
		'MULTIPLE_CNT',
		'TMP_ID',
		'WITH_DESCRIPTION',
		'SEARCHABLE',
		'FILTRABLE',
		'VERSION',
		'USER_TYPE_SETTINGS',
	];

	private function __construct()
	{
	}

	/**
	 * Get full element fields with a read permission check.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function getElement(int $elementId): ?array
	{
		$result = CIBlockElement::GetList(
			[],
			[
				'CHECK_PERMISSIONS' => 'Y',
				'ID' => $elementId,
			],
			false,
			false,
			array_keys(self::ELEMENT_FIELDS)
		);

		if (!($result instanceof CIBlockResult)) {
			return null;
		}

		$row = $result->Fetch();

		return is_array($row) ? RowSchema::normalize($row, self::ELEMENT_FIELDS) : null;
	}

	/**
	 * Get full section fields.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function getSection(int $iblockId, int $sectionId): ?array
	{
		$result = CIBlockSection::GetList(
			[],
			[
				'CHECK_PERMISSIONS' => 'Y',
				'IBLOCK_ID' => $iblockId,
				'ID' => $sectionId,
			],
			false,
			array_keys(self::SECTION_FIELDS),
			false
		);

		$row = $result->Fetch();

		return is_array($row) ? RowSchema::normalize($row, self::SECTION_FIELDS) : null;
	}

	/**
	 * Get a section by ID without a known iblock.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function getSectionById(int $sectionId): ?array
	{
		$result = CIBlockSection::GetList(
			[],
			[
				'CHECK_PERMISSIONS' => 'Y',
				'ID' => $sectionId,
			],
			false,
			array_keys(self::SECTION_FIELDS),
			false
		);

		$row = $result->Fetch();

		return is_array($row) ? RowSchema::normalize($row, self::SECTION_FIELDS) : null;
	}

	/**
	 * Get full element sections with their paths.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function getSections(int $iblockId, int $elementId): array
	{
		$sections = [];
		$result = CIBlockElement::GetElementGroups(
			$elementId,
			true,
			array_keys(self::SECTION_FIELDS)
		);

		if (!($result instanceof CDBResult)) {
			return [];
		}

		while ($row = $result->Fetch()) {
			$sectionId = (int)($row['ID'] ?? 0);

			if ($sectionId <= 0 || !IblockAccess::canReadSection($iblockId, $sectionId)) {
				continue;
			}

			$section = RowSchema::normalize($row, self::SECTION_FIELDS);
			$section['path'] = self::getSectionPath($iblockId, $sectionId);
			$sections[] = $section;
		}

		return $sections;
	}

	/**
	 * Get the section path from the root to the section.
	 *
	 * @return list<array{ID: int, NAME: string}>
	 */
	public static function getSectionPath(int $iblockId, int $sectionId): array
	{
		$path = [];
		$result = CIBlockSection::GetNavChain($iblockId, $sectionId, ['ID', 'NAME']);

		if (!($result instanceof CDBResult)) {
			return [];
		}

		while ($row = $result->Fetch()) {
			$path[] = [
				'ID' => (int)($row['ID'] ?? 0),
				'NAME' => (string)($row['NAME'] ?? ''),
			];
		}

		array_pop($path);

		return $path;
	}

	/**
	 * Get full element property rows filtered by property IDs or codes.
	 *
	 * @param list<int> $ids
	 * @param list<string> $codes
	 * @return list<array<string, mixed>>
	 */
	public static function getProperties(
		int $iblockId,
		int $elementId,
		array $ids = [],
		array $codes = [],
	): array {
		$codes = array_map('strtoupper', $codes);
		$properties = [];
		$result = CIBlockElement::GetProperty(
			$iblockId,
			$elementId,
			['sort' => 'asc'],
			[]
		);

		while ($row = $result->Fetch()) {
			$property = RowSchema::normalize($row, self::PROPERTY_FIELDS);

			foreach (self::PROPERTY_EXCLUDE as $name) {
				unset($property[$name]);
			}

			$property = array_filter(
				$property,
				static fn(mixed $value): bool => $value !== null
			);

			foreach (['HINT', 'DESCRIPTION'] as $name) {
				if (($property[$name] ?? null) === '') {
					unset($property[$name]);
				}
			}

			if (in_array($property['LINK_IBLOCK_ID'] ?? null, [0, ''], true)) {
				unset($property['LINK_IBLOCK_ID']);
			}

			if (!self::matchesProperty($property, $ids, $codes)) {
				continue;
			}

			$properties[] = $property;
		}

		return $properties;
	}

	/**
	 * Get effective SEO templates of an element, including inherited ones.
	 *
	 * @return list<array{CODE: string, INHERITED: bool, TEMPLATE: string}>
	 */
	public static function getIpropertyTemplates(int $iblockId, int $elementId): array
	{
		return self::readIpropertyTemplates(
			new BxElementTemplates($iblockId, $elementId)
		);
	}

	/**
	 * Get effective SEO templates of a section, including inherited ones.
	 *
	 * @return list<array{CODE: string, INHERITED: bool, TEMPLATE: string}>
	 */
	public static function getSectionIpropertyTemplates(int $iblockId, int $sectionId): array
	{
		return self::readIpropertyTemplates(
			new BxSectionTemplates($iblockId, $sectionId)
		);
	}

	/**
	 * @return list<array{CODE: string, INHERITED: bool, TEMPLATE: string}>
	 */
	private static function readIpropertyTemplates(BxBaseTemplate $entity): array
	{
		$templates = [];

		foreach ($entity->findTemplates() as $code => $row) {
			$template = trim((string)($row['TEMPLATE'] ?? ''));

			if ($template === '') {
				continue;
			}

			$templates[] = [
				'CODE' => (string)$code,
				'INHERITED' => (string)($row['INHERITED'] ?? 'N') === 'Y',
				'TEMPLATE' => $template,
			];
		}

		return $templates;
	}

	/**
	 * Get the element iblock ID with a read permission check.
	 *
	 * @return int|null
	 */
	public static function getElementIblockId(int $elementId): ?int
	{
		$result = CIBlockElement::GetList(
			[],
			[
				'CHECK_PERMISSIONS' => 'Y',
				'ID' => $elementId,
			],
			false,
			false,
			['ID', 'IBLOCK_ID']
		);

		if (!($result instanceof CIBlockResult)) {
			return null;
		}

		$row = $result->Fetch();

		if (!is_array($row)) {
			return null;
		}

		$iblockId = (int)($row['IBLOCK_ID'] ?? 0);

		return $iblockId > 0 ? $iblockId : null;
	}

	/**
	 * Check whether a property matches the ID or code filters.
	 *
	 * @param array<string, mixed> $property
	 * @param list<int> $ids
	 * @param list<string> $codes
	 * @return bool
	 */
	private static function matchesProperty(array $property, array $ids, array $codes): bool
	{
		if ($ids === [] && $codes === []) {
			return true;
		}

		$id = (int)($property['ID'] ?? 0);
		$code = strtoupper((string)($property['CODE'] ?? ''));

		return ($ids !== [] && in_array($id, $ids, true))
			|| ($codes !== [] && in_array($code, $codes, true));
	}
}
