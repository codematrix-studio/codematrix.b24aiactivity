<?php

namespace Synapsea\BpAgent;

/** Строгий разбор идентификаторов до любых приведений типов. */
final class Input
{
	public static function positiveId($value, string $field = 'id'): int
	{
		if (is_int($value) && $value > 0)
		{
			return $value;
		}
		if (is_string($value) && preg_match('/\A[0-9]+\z/D', $value))
		{
			$digits = ltrim($value, '0');
			$max = (string)PHP_INT_MAX;
			if ($digits !== '' && (strlen($digits) < strlen($max)
				|| (strlen($digits) === strlen($max) && strcmp($digits, $max) <= 0)))
			{
				return (int)$digits;
			}
		}

		throw new \InvalidArgumentException("{$field}: нужно положительное целое число без переполнения");
	}

	/** Только действительно пустое поле означает отсутствие ограничения. */
	public static function idList(string $raw): array
	{
		if (trim($raw) === '')
		{
			return [];
		}

		return array_values(array_unique(array_map(
			static fn($id) => self::positiveId(trim($id), 'template_ids'),
			explode(',', $raw)
		)));
	}

	public static function documentTypes(string $raw): array
	{
		if (trim($raw) === '')
		{
			return [];
		}
		$types = array_map('trim', explode(',', $raw));
		if (in_array('', $types, true))
		{
			throw new \InvalidArgumentException('document_types: пустой элемент списка');
		}
		return array_values(array_unique($types));
	}
}
