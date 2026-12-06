<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlockElement;
use CIBlockProperty;
use CIBlockPropertyEnum;
use CIBlockResult;
use CIBlockSection;
use CFile;

use WD\AI\Command\CommandException;
use WD\AI\Localization\Loc;

/**
 * Validates and writes element property values with type-aware normalization.
 */
final class PropertyValues
{
	private const DESCRIPTION_TYPES = ['E', 'F', 'N', 'S'];

	private const SUPPORTED_TYPES = ['E', 'F', 'G', 'L', 'N', 'S'];

	private function __construct()
	{
	}

	/**
	 * Resolve and validate a property map before any write.
	 *
	 * @param mixed $properties Map of property code to a value or a list of items.
	 * @throws CommandException
	 * @return array<string, array{code: string, multiple: bool, type: string, values: list<array<string, mixed>>}>
	 */
	public static function prepare(int $iblockId, mixed $properties): array
	{
		if ($properties === null) {
			return [];
		}

		if (!is_array($properties)) {
			throw new CommandException(self::loc('ERROR_PROPERTIES'));
		}

		$result = [];

		foreach ($properties as $code => $value) {
			$code = trim((string)$code);

			if ($code === '') {
				throw new CommandException(self::loc('ERROR_CODE'));
			}

			$property = self::findProperty($iblockId, $code);

			if ($property === null) {
				throw new CommandException(self::loc('ERROR_PROPERTY_NOT_FOUND', ['#CODE#' => $code]));
			}

			$canonicalCode = (string)$property['CODE'];
			$result[$canonicalCode] = [
				'code' => $canonicalCode,
				'multiple' => (string)($property['MULTIPLE'] ?? 'N') === 'Y',
				'type' => strtoupper((string)($property['PROPERTY_TYPE'] ?? '')),
				'values' => self::buildValues($property, self::toItems($value)),
			];
		}

		return $result;
	}

	/**
	 * Write previously prepared property values.
	 *
	 * @param array<string, array<string, mixed>> $prepared
	 * @return void
	 */
	public static function write(int $iblockId, int $elementId, array $prepared): void
	{
		foreach ($prepared as $item) {
			// File values are additive in the Bitrix API: old files are preserved
			// when a new list is passed. Clear them first to replace the whole list.
			if ($item['type'] === 'F' && $item['multiple']) {
				self::clearFileValues($elementId, $iblockId, $item['code']);
			}

			CIBlockElement::SetPropertyValues(
				$elementId,
				$iblockId,
				$item['values'],
				$item['code']
			);
		}
	}

	/**
	 * Read property values after a write.
	 *
	 * @param list<string> $codes
	 * @return array<string, array{code: string, items: list<array<string, mixed>>}>
	 */
	public static function read(int $iblockId, int $elementId, array $codes): array
	{
		$result = [];

		foreach ($codes as $code) {
			$result[$code] = [
				'code' => $code,
				'items' => IblockData::getProperties($iblockId, $elementId, [], [$code]),
			];
		}

		return $result;
	}

	/**
	 * Find a property by its ID.
	 *
	 * @throws CommandException
	 * @return array<string, mixed>
	 */
	public static function findPropertyById(int $iblockId, int $propertyId): array
	{
		$result = CIBlockProperty::GetList(
			['SORT' => 'ASC', 'ID' => 'ASC'],
			['IBLOCK_ID' => $iblockId]
		);

		while ($row = $result->Fetch()) {
			if ((int)($row['ID'] ?? 0) === $propertyId) {
				return $row;
			}
		}

		throw new CommandException(self::loc('ERROR_PROPERTY_ID', ['#ID#' => $propertyId]));
	}

	/**
	 * Find a property by code.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function findProperty(int $iblockId, string $code): ?array
	{
		$result = CIBlockProperty::GetList(
			['SORT' => 'ASC', 'ID' => 'ASC'],
			['IBLOCK_ID' => $iblockId]
		);

		while ($row = $result->Fetch()) {
			if (strtoupper((string)($row['CODE'] ?? '')) === strtoupper($code)) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * Accept both a list of items and a single value.
	 *
	 * @return list<mixed>
	 */
	private static function toItems(mixed $value): array
	{
		if (is_array($value) && array_is_list($value)) {
			return $value;
		}

		return [['value' => $value]];
	}

	/**
	 * Build the value list accepted by SetPropertyValues().
	 *
	 * @param array<string, mixed> $property
	 * @param list<mixed> $values
	 * @throws CommandException
	 * @return list<array<string, mixed>>
	 */
	private static function buildValues(array $property, array $values): array
	{
		$multiple = (string)($property['MULTIPLE'] ?? 'N') === 'Y';

		if (!$multiple && count($values) > 1) {
			throw new CommandException(self::loc('ERROR_SINGLE'));
		}

		$result = [];

		foreach ($values as $item) {
			[$value, $description] = self::splitItem($item);

			if ($description !== '' && !self::supportsDescription($property)) {
				throw new CommandException(self::loc('ERROR_DESCRIPTION'));
			}

			$entry = ['VALUE' => self::normalizeValue($property, $value)];

			if ($description !== '') {
				$entry['DESCRIPTION'] = $description;
			}

			$result[] = $entry;
		}

		return $result;
	}

	/**
	 * Split a value item into the value and its description.
	 *
	 * @return array{0: mixed, 1: string}
	 */
	private static function splitItem(mixed $item): array
	{
		if (!is_array($item) || !array_key_exists('value', $item)) {
			return [$item, ''];
		}

		return [$item['value'], trim((string)($item['description'] ?? ''))];
	}

	/**
	 * @param array<string, mixed> $property
	 */
	private static function supportsDescription(array $property): bool
	{
		$type = strtoupper((string)($property['PROPERTY_TYPE'] ?? ''));

		return (string)($property['WITH_DESCRIPTION'] ?? 'N') === 'Y'
			&& in_array($type, self::DESCRIPTION_TYPES, true);
	}

	/**
	 * Normalize one value according to the property type.
	 *
	 * @param array<string, mixed> $property
	 * @throws CommandException
	 * @return mixed
	 */
	private static function normalizeValue(array $property, mixed $value): mixed
	{
		$type = strtoupper((string)($property['PROPERTY_TYPE'] ?? ''));

		if (!in_array($type, self::SUPPORTED_TYPES, true)) {
			throw new CommandException(self::loc('ERROR_TYPE', [
				'#TYPE#' => $type,
			]));
		}

		return match ($type) {
			'E' => self::normalizeElement($property, $value),
			'F' => self::normalizeFile($value),
			'G' => self::normalizeSection($property, $value),
			'L' => self::normalizeList($property, $value),
			'N' => self::normalizeNumber($value),
			'S' => self::normalizeString($property, $value),
		};
	}

	/**
	 * @param array<string, mixed> $property
	 * @throws CommandException
	 * @return array<string, string>|string
	 */
	private static function normalizeString(array $property, mixed $value): array|string
	{
		$userType = strtolower((string)($property['USER_TYPE'] ?? ''));

		if ($userType === 'html') {
			return self::normalizeHtml($value);
		}

		if ($userType === 'money') {
			return self::normalizeMoney($value);
		}

		if (!is_scalar($value)) {
			throw new CommandException(self::loc('ERROR_STRING'));
		}

		return (string)$value;
	}

	/**
	 * @throws CommandException
	 * @return array{TEXT: string, TYPE: string}
	 */
	private static function normalizeHtml(mixed $value): array
	{
		if (!is_array($value)) {
			throw new CommandException(self::loc('ERROR_HTML'));
		}

		$text = $value['TEXT'] ?? null;
		$type = strtolower(trim((string)($value['TYPE'] ?? '')));

		if (!is_scalar($text) || !in_array($type, ['html', 'text'], true)) {
			throw new CommandException(self::loc('ERROR_HTML'));
		}

		return [
			'TEXT' => (string)$text,
			'TYPE' => $type,
		];
	}

	/**
	 * @throws CommandException
	 */
	private static function normalizeMoney(mixed $value): string
	{
		if (!is_array($value)) {
			throw new CommandException(self::loc('ERROR_MONEY'));
		}

		$amount = $value['AMOUNT'] ?? null;
		$currency = strtoupper(trim((string)($value['CURRENCY'] ?? '')));

		if (
			(!is_int($amount) && !is_float($amount) && !is_numeric($amount))
			|| preg_match('#^[A-Z]{3}$#', $currency) !== 1
		) {
			throw new CommandException(self::loc('ERROR_MONEY'));
		}

		return (string)$amount . '|' . $currency;
	}

	/**
	 * @throws CommandException
	 */
	private static function normalizeNumber(mixed $value): string
	{
		if (!is_scalar($value) || !is_numeric($value)) {
			throw new CommandException(self::loc('ERROR_NUMBER'));
		}

		return (string)$value;
	}

	/**
	 * @param array<string, mixed> $property
	 * @throws CommandException
	 */
	private static function normalizeList(array $property, mixed $value): int
	{
		$id = is_scalar($value) ? (int)$value : 0;

		if ($id <= 0) {
			throw new CommandException(self::loc('ERROR_LIST'));
		}

		$enum = CIBlockPropertyEnum::GetList(
			[],
			[
				'ID' => $id,
				'PROPERTY_ID' => (int)($property['ID'] ?? 0),
			]
		)->Fetch();

		if (!is_array($enum)) {
			throw new CommandException(self::loc('ERROR_LIST'));
		}

		return $id;
	}

	/**
	 * @param array<string, mixed> $property
	 * @throws CommandException
	 */
	private static function normalizeElement(array $property, mixed $value): int
	{
		$id = is_scalar($value) ? (int)$value : 0;

		if ($id <= 0) {
			throw new CommandException(self::loc('ERROR_ELEMENT_LINK'));
		}

		$filter = [
			'CHECK_PERMISSIONS' => 'Y',
			'ID' => $id,
		];
		$linkIblockId = (int)($property['LINK_IBLOCK_ID'] ?? 0);

		if ($linkIblockId > 0) {
			$filter['IBLOCK_ID'] = $linkIblockId;
		}

		$result = CIBlockElement::GetList([], $filter, false, false, ['ID']);
		$row = $result instanceof CIBlockResult ? $result->Fetch() : false;

		if (!is_array($row)) {
			throw new CommandException(self::loc('ERROR_ELEMENT_LINK'));
		}

		return $id;
	}

	/**
	 * @param array<string, mixed> $property
	 * @throws CommandException
	 */
	private static function normalizeSection(array $property, mixed $value): int
	{
		$id = is_scalar($value) ? (int)$value : 0;

		if ($id <= 0) {
			throw new CommandException(self::loc('ERROR_SECTION_LINK'));
		}

		$filter = [
			'CHECK_PERMISSIONS' => 'Y',
			'ID' => $id,
		];
		$linkIblockId = (int)($property['LINK_IBLOCK_ID'] ?? 0);

		if ($linkIblockId > 0) {
			$filter['IBLOCK_ID'] = $linkIblockId;
		}

		$row = CIBlockSection::GetList([], $filter, false, ['ID'])->Fetch();

		if (!is_array($row)) {
			throw new CommandException(self::loc('ERROR_SECTION_LINK'));
		}

		return $id;
	}

	/**
	 * @throws CommandException
	 */
	private static function normalizeFile(mixed $value): int
	{
		$id = is_scalar($value) ? (int)$value : 0;

		if ($id <= 0 || !is_array(CFile::GetFileArray($id))) {
			throw new CommandException(self::loc('ERROR_FILE'));
		}

		return $id;
	}

	/**
	 * Clear a multiple file property before writing a new file list.
	 *
	 * @return void
	 */
	private static function clearFileValues(int $elementId, int $iblockId, string $code): void
	{
		$result = CIBlockElement::GetProperty($iblockId, $elementId, [], ['CODE' => $code]);
		$values = [];

		if ($result instanceof CIBlockResult) {
			while ($row = $result->Fetch()) {
				$valueId = (int)($row['PROPERTY_VALUE_ID'] ?? 0);

				if ($valueId > 0) {
					$values[$valueId] = ['VALUE' => ['del' => 'Y']];
				}
			}
		}

		if ($values !== []) {
			CIBlockElement::SetPropertyValues($elementId, $iblockId, $values, $code);
		}
	}

	/**
	 * @param array<string, mixed>|null $replace
	 */
	private static function loc(string $key, ?array $replace = null): string
	{
		return (string)Loc::getMessage($key, $replace, class: self::class);
	}
}
