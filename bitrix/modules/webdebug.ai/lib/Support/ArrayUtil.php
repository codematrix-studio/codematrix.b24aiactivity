<?php

declare(strict_types=1);

namespace WD\AI\Support;

class ArrayUtil
{
	/**
	 * Base array fields normalization
	 * @param array<string,mixed> $data Input array
	 * @param string[] $fieldsToInt Array of int field keys
	 * @param string[] $fieldsToFloat Array of float field keys
	 * @param string[] $fieldsToBool Array of bool field keys (Y/N)
	 * @return array<string,mixed>
	 */
	public static function normalize(
		array $data,
		array $fieldsToInt = [],
		array $fieldsToFloat = [],
		array $fieldsToBool = [],
	): array {
		$result = $data;

		// Integer
		$fieldsToInt = [
			'ID',
			'IBLOCK_ID',
			'SORT',
			'CREATED_BY',
			'MODIFIED_BY',
			'USER_ID',
			...$fieldsToInt
		];
		foreach ($fieldsToInt as $field) {
			if (array_key_exists($field, $result)) {
				$result[$field] = (int)$result[$field];
			}
		}

		// Float
		foreach ($fieldsToFloat as $field) {
			if (array_key_exists($field, $result)) {
				$result[$field] = (float)$result[$field];
			}
		}

		// Boolean
		$fieldsToBool = [
			'ACTIVE',
			...$fieldsToBool
		];
		foreach ($fieldsToBool as $field) {
			if (array_key_exists($field, $result)) {
				$result[$field] = $result[$field] === 'Y';
			}
		}

		return $result;
	}
}
