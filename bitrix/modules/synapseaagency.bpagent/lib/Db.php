<?php

namespace Synapsea\BpAgent;

use Bitrix\Main\Application;

/**
 * Тонкая прослойка над прямыми запросами.
 *
 * Нужна из-за двух различий между MySQL и PostgreSQL, на которые натыкается
 * любой код с сырым SQL:
 *
 *   1. Регистр ключей выборки. MySQL отдаёт имена колонок так, как они
 *      написаны в запросе, PostgreSQL складывает неэкранированные
 *      идентификаторы в нижний регистр. Один и тот же $row['TEMPLATE']
 *      работает на одной СУБД и возвращает null на другой, причём молча.
 *      Поэтому ключи приводятся к верхнему регистру сразу после выборки.
 *
	 *   2. Бинарные колонки. Для PostgreSQL явно выбираем encode(..., 'hex')
	 *      с отдельным псевдонимом. Формат сырых байтов по содержимому не угадываем.
 *
 * ORM этих забот не требует: там имена колонок задаёт getMap. Прослойка —
 * только для запросов к таблицам ядра, которые мы читаем напрямую.
 */
final class Db
{
	/** Колонки шаблона, которые всегда приходят бинарными. */
	public const TEMPLATE_COLUMNS = ['TEMPLATE', 'VARIABLES', 'PARAMETERS', 'CONSTANTS'];

	/** Явный транспорт bytea, независимый от драйвера и bytea_output. */
	public static function templateSelectColumns(): string
	{
		if (Application::getConnection()->getType() !== 'pgsql')
		{
			return implode(', ', self::TEMPLATE_COLUMNS);
		}

		return implode(', ', array_map(
			static fn($column) => "encode({$column}, 'hex') AS BPAGENT_{$column}_HEX",
			self::TEMPLATE_COLUMNS
		));
	}

	public static function rows(string $sql): array
	{
		$out = [];
		$result = Application::getConnection()->query($sql);

		while ($row = $result->fetch())
		{
			$out[] = self::normalizeRow($row);
		}

		return $out;
	}

	public static function row(string $sql): ?array
	{
		$row = Application::getConnection()->query($sql)->fetch();

		return $row ? self::normalizeRow($row) : null;
	}

	/**
	 * Ключи — в верхний регистр, бинарные колонки шаблона — в байты.
	 */
	public static function normalizeRow(array $row): array
	{
		$row = array_change_key_case($row, CASE_UPPER);

		foreach (self::TEMPLATE_COLUMNS as $column)
		{
			$alias = 'BPAGENT_' . $column . '_HEX';
			if (array_key_exists($alias, $row))
			{
				$hex = $row[$alias];
				if ($hex !== null && (!is_string($hex) || strlen($hex) % 2 !== 0
					|| ($hex !== '' && !ctype_xdigit($hex))))
				{
					throw new \UnexpectedValueException('неверный hex в колонке ' . $column);
				}
				$row[$column] = $hex === null ? null : hex2bin($hex);
				unset($row[$alias]);
			}
			if (array_key_exists($column, $row))
			{
				$row[$column] = self::binary($row[$column]);
			}
		}

		return $row;
	}

	/**
	 * Значение бинарной колонки — в байты, как их положил портал.
	 *
	 * Ничего не делает там, где и так строка: на MySQL это сквозной вызов.
	 */
	public static function binary($value): ?string
	{
		if ($value === null)
		{
			return null;
		}

		if (is_resource($value))
		{
			$value = stream_get_contents($value);
			if ($value === false)
			{
				throw new \RuntimeException('не удалось прочитать бинарную колонку');
			}
		}

		if (!is_string($value))
		{
			$value = (string)$value;
		}

		if ($value === '')
		{
			return null;
		}

		// Сжатые данные и несжатый serialize могут содержать любые escape-
		// последовательности. Повторно декодировать эти байты нельзя.
		return $value;
	}
}
