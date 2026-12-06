<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CFile;

use WD\AI\Command\CommandException;
use WD\AI\Localization\Loc;

/**
 * Normalizes element fields shared by the create and edit commands.
 */
final class ElementFields
{
	/**
	 * Parameter names to Bitrix fields.
	 *
	 * @var array<string, string>
	 */
	private const FIELD_MAP = [
		'active' => 'ACTIVE',
		'active_from' => 'ACTIVE_FROM',
		'active_to' => 'ACTIVE_TO',
		'code' => 'CODE',
		'detail_picture' => 'DETAIL_PICTURE',
		'detail_text' => 'DETAIL_TEXT',
		'detail_text_type' => 'DETAIL_TEXT_TYPE',
		'name' => 'NAME',
		'preview_picture' => 'PREVIEW_PICTURE',
		'preview_text' => 'PREVIEW_TEXT',
		'preview_text_type' => 'PREVIEW_TEXT_TYPE',
		'sort' => 'SORT',
		'tags' => 'TAGS',
		'xml_id' => 'XML_ID',
	];

	private function __construct()
	{
	}

	/**
	 * Normalize element fields.
	 *
	 * @param array<string, mixed> $fields
	 * @throws CommandException
	 * @return array<string, mixed>
	 */
	public static function normalize(array $fields, bool $isCreate = false): array
	{
		$result = [];

		foreach (self::FIELD_MAP as $name => $bitrixName) {
			if (!array_key_exists($name, $fields)) {
				continue;
			}

			$result[$bitrixName] = self::normalizeField($name, $fields[$name], $isCreate);
		}

		if (array_key_exists('PREVIEW_TEXT', $result) && !array_key_exists('PREVIEW_TEXT_TYPE', $result)) {
			$result['PREVIEW_TEXT_TYPE'] = 'text';
		}

		if (array_key_exists('DETAIL_TEXT', $result) && !array_key_exists('DETAIL_TEXT_TYPE', $result)) {
			$result['DETAIL_TEXT_TYPE'] = 'text';
		}

		return $result;
	}

	/**
	 * Normalize a list of section IDs.
	 *
	 * @throws CommandException
	 * @return list<int>
	 */
	public static function normalizeIds(mixed $value): array
	{
		if ($value === null) {
			return [];
		}

		if (!is_array($value)) {
			throw new CommandException(self::loc('ERROR_SECTION_IDS'));
		}

		$result = [];

		foreach ($value as $item) {
			if (!is_int($item) && !is_numeric($item)) {
				throw new CommandException(self::loc('ERROR_SECTION_IDS'));
			}

			$id = (int)$item;

			if ($id <= 0) {
				throw new CommandException(self::loc('ERROR_SECTION_IDS'));
			}

			$result[$id] = $id;
		}

		return array_values($result);
	}

	/**
	 * @throws CommandException
	 * @return mixed
	 */
	private static function normalizeField(string $name, mixed $value, bool $isCreate): mixed
	{
		switch ($name) {
			case 'active':
				if (!is_bool($value)) {
					throw self::error($name);
				}

				return $value ? 'Y' : 'N';

			case 'active_from':
			case 'active_to':
				if ($value === null || $value === '') {
					return false;
				}

				if (!is_string($value)) {
					throw self::error($name);
				}

				return $value;

			case 'code':
			case 'name':
				if (!is_string($value)) {
					throw self::error($name);
				}

				$value = trim($value);

				if ($name === 'name' && $value === '') {
					throw self::error($name);
				}

				return $value;

			case 'detail_picture':
			case 'preview_picture':
				if (!is_int($value) && !is_numeric($value)) {
					throw self::error($name);
				}

				$fileId = (int)$value;

				if ($fileId === 0) {
					return $isCreate ? 0 : ['del' => 'Y'];
				}

				if ($fileId < 0 || !is_array(CFile::GetFileArray($fileId))) {
					throw new CommandException(self::loc('ERROR_FILE'));
				}

				return $fileId;

			case 'detail_text':
			case 'preview_text':
				if (!is_scalar($value)) {
					throw self::error($name);
				}

				return (string)$value;

			case 'detail_text_type':
			case 'preview_text_type':
				$type = strtolower(trim((string)$value));

				if (!in_array($type, ['html', 'text'], true)) {
					throw self::error($name);
				}

				return $type;

			case 'sort':
				if (!is_int($value) && !is_numeric($value)) {
					throw self::error($name);
				}

				$number = (int)$value;

				if ($number < 0) {
					throw self::error($name);
				}

				return $number;

			default:
				if (!is_scalar($value)) {
					throw self::error($name);
				}

				return (string)$value;
		}
	}

	private static function error(string $field): CommandException
	{
		return new CommandException(self::loc('ERROR_FIELD', ['#FIELD#' => $field]));
	}

	/**
	 * @param array<string, string>|null $replace
	 */
	private static function loc(string $key, ?array $replace = null): string
	{
		return (string)Loc::getMessage($key, $replace, class: self::class);
	}
}
