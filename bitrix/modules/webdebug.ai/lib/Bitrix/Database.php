<?php

declare(strict_types=1);

namespace WD\AI\Bitrix;

use RuntimeException;

use Bitrix\Main\Application as BxApplication;
use Bitrix\Main\DB\Connection as BxConnection;
use Bitrix\Main\DB\Result as BxResult;
use Bitrix\Main\Localization\Loc as BxLoc;

class Database
{
	/**
	 * Get application main connection
	 * @return BxConnection
	 */
	public static function connect(): BxConnection
	{
		/** @var BxConnection $connection */
		$connection = BxApplication::getConnection();

		return $connection;
	}

	/**
	 * Execute SQL query
	 * @return BxResult<array<string, mixed>>
	 */
	public static function query(string $sql): BxResult
	{
		try {
			return static::connect()->query($sql);
		} catch (\Bitrix\Main\DB\SqlQueryException $e) {
			throw new RuntimeException('SQL query failed: ' . $e->getMessage(), 0, $e);
		}
	}

	/**
	 * Prepare string for use in SQL
	 * @return string
	 */
	public static function forSql(string $value, int $maxlength = 0): string
	{
		return static::connect()->getSqlHelper()->forSql($value, $maxlength);
	}

	/**
	 * Prevent Mysql error `MySQL server has gone away`: imitate query
	 * @return void
	 */
	public static function preventSqlGoneAway(): void
	{
		static::query('SELECT 1;');
	}

	/**
	 * Set 12-hours-value for `wait_timeout`
	 * @return void
	 */
	public static function setWaitTimeout(int $timeout = 0): void
	{
		$timeout = $timeout > 0 ? (int)$timeout : 12 * 60 * 60;
		static::query("SET SESSION `wait_timeout`={$timeout};");
	}

	/**
	 * Get table metrics: auto-increment value and data/index sizes.
	 *
	 * @param string $table
	 *
	 * @return array{
	 *     auto_increment: int|null,
	 *     data_size: int,
	 *     index_size: int,
	 *     rows: int
	 * }
	 */
	public static function getTableMetrics(string $table): array
	{
		$tableSql = static::forSql($table);

		$sql = "
			SELECT AUTO_INCREMENT, DATA_LENGTH, INDEX_LENGTH, TABLE_ROWS
			FROM INFORMATION_SCHEMA.TABLES
			WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$tableSql}';
		";

		$row = static::query($sql)->fetch() ?: [];

		return [
			'auto_increment' => isset($row['AUTO_INCREMENT'])
				? (int)$row['AUTO_INCREMENT']
				: null,
			'data_size' => (int)($row['DATA_LENGTH'] ?? 0),
			'index_size' => (int)($row['INDEX_LENGTH'] ?? 0),
			'rows' => (int)($row['TABLE_ROWS'] ?? 0),
		];
	}

	/**
	 * Get size for db table
	 * @return array<string, array{
	 *     SIZE: int,
	 *     DATA_LENGTH: int,
	 *     INDEX_LENGTH: int,
	 *     ROWS: int
	 * }>
	 */
	public static function getTablesSize(bool $sortByName = false): array
	{
		$result = [];

		// Build SQL-query
		$sql = "
			SELECT
				TABLE_NAME AS 'TABLE',
				DATA_LENGTH + INDEX_LENGTH AS 'SIZE',
				DATA_LENGTH,
				INDEX_LENGTH,
				TABLE_ROWS AS 'ROWS'
			FROM INFORMATION_SCHEMA.tables
			WHERE TABLE_SCHEMA=DATABASE()
			ORDER BY SIZE DESC;
		";

		// Get items
		$queryResult = static::query($sql);
		while ($item = $queryResult->fetch()) {
			// Convert '123' => 123
			foreach ($item as $key => $value) {
				if (is_numeric($value)) {
					$item[$key] = (int)$value;
				}
			}

			// Extract table name
			$tableName = $item['TABLE'];
			unset($item['TABLE']);

			$result[$tableName] = [
				'SIZE' => $item['SIZE'],
				'DATA_LENGTH' => $item['DATA_LENGTH'],
				'INDEX_LENGTH' => $item['INDEX_LENGTH'],
				'ROWS' => $item['ROWS'],
			];
		}

		// Sort by name
		if ($sortByName) {
			ksort($result);
		}

		return $result;
	}

	/**
	 * Get all tables size
	 * @return int
	 */
	public static function getDatabaseSize(): int
	{
		return array_reduce(
			static::getTablesSize(),
			fn($carry, $item) => $carry + $item['SIZE'],
			0
		);
	}

	/**
	 * Get table fields with extended data
	 * @return array<string, array{
	 *   COLUMN_NAME: string,
	 *   IS_NULLABLE: string,
	 *   COLUMN_TYPE: string,
	 *   DATA_TYPE: string,
	 *   LENGTH: string|null,
	 *   NUMERIC_PRECISION: string|null,
	 *   COLUMN_KEY: string
	 * }>|null
	 */
	public static function getTableFields(string $table): ?array
	{
		if (!mb_strlen($table)) {
			return null;
		}

		// Prepare SQL
		$tableSql = static::forSql($table);
		$sql = "
			SELECT
				COLUMN_NAME,
				IS_NULLABLE,
				UPPER(COLUMN_TYPE) as COLUMN_TYPE,
				UPPER(DATA_TYPE) as DATA_TYPE,
				CHARACTER_MAXIMUM_LENGTH as LENGTH,
				NUMERIC_PRECISION,
				COLUMN_KEY
			FROM
				INFORMATION_SCHEMA.COLUMNS
			WHERE
				table_schema=DATABASE()
			AND
				TABLE_NAME = '{$tableSql}';
		";

		// Get fields
		$fields = [];
		$queryResult = static::query($sql);
		while ($field = $queryResult->fetch()) {
			$fields[$field['COLUMN_NAME']] = [
				'COLUMN_NAME' => (string)$field['COLUMN_NAME'],
				'IS_NULLABLE' => (string)$field['IS_NULLABLE'],
				'COLUMN_TYPE' => (string)$field['COLUMN_TYPE'],
				'DATA_TYPE' => (string)$field['DATA_TYPE'],
				'LENGTH' => $field['LENGTH'] !== null
					? (string)$field['LENGTH']
					: null,
				'NUMERIC_PRECISION' => $field['NUMERIC_PRECISION'] !== null
					? (string)$field['NUMERIC_PRECISION']
					: null,
				'COLUMN_KEY' => (string)$field['COLUMN_KEY'],
			];
		}

		return $fields;
	}

	/**
	 * Get table schema for selected table and prettify
	 * @return ?string
	 */
	public static function getTableSchema(string $table, bool $pretty = true): ?string
	{
		$table = static::forSql($table);
		$sql = "SHOW CREATE TABLE {$table}";

		$schemaRaw = static::query($sql)->fetch();
		if (!$schemaRaw) {
			return null;
		}

		/** @var string $schema */
		$schema = $schemaRaw['Create Table'];

		if ($pretty) {
			# Add 'IF NOT EXISTS'
			$schema = str_replace('CREATE TABLE', 'CREATE TABLE IF NOT EXISTS', $schema);

			# Remove 'ENGINE=InnoDB AUTO_INCREMENT=1 DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci'
			$schema = preg_replace('#\s*ENGINE=.*?$#', ';', $schema) ?? $schema;

			# Margin '\s\s' => '\t'
			$schema = preg_replace('#^\s+#m', "\t", $schema) ?? $schema;

			# Keys (add line breaks)
			$schema = preg_replace('#\b(KEY `[A-Za-z0-9_]+` )#', '$1' . "\n\t\t", $schema) ?? $schema;

			# Constraints (add line breaks)
			$schema = preg_replace('#\b(CONSTRAINT `[A-Za-z0-9_]+` )#', '$1' . "\n\t\t", $schema) ?? $schema;

			# No trailing spaces after line breaks
			$schema = preg_replace('#[ \t]+$#m', '', $schema) ?? $schema;
		}

		return $schema;
	}

	/**
	 * Get table schema for selected table and prettify
	 * @return int
	 */
	public static function getTableRowsCount(string $table): int
	{
		$table = static::forSql($table);
		$sql = "SELECT COUNT(*) as COUNT FROM {$table}";

		if ($result = static::query($sql)->fetch()) {
			return (int)$result['COUNT'];
		}

		return 0;
	}

	/**
	 * Get available values for enum field
	 * @return string[]|null
	 */
	public static function getEnumValues(string $table, string $field): ?array
	{
		// Using cache
		static $cache = [];
		$result = &$cache[$table][$field];
		if (isset($result)) {
			return $result;
		}

		// Function-parser "'Y','N','let\\'s go'" => ['Y', 'N', 'let\'s go']
		$parser = function (string $input): array {
			$result = [];
			$current = '';
			$inQuote = false;
			$escape = false;

			for ($i = 0; $i < strlen($input); $i++) {
				$char = $input[$i];

				if ($escape) {
					$current .= $char;
					$escape = false;
					continue;
				}

				if ($char === '\\') {
					$escape = true;
					continue;
				}

				if ($char === "'") {
					if ($inQuote) {
						$result[] = $current;
						$current = '';
					}
					$inQuote = !$inQuote;
					continue;
				}

				if ($inQuote) {
					$current .= $char;
				}
			}

			return $result;
		};

		// If cache not exists, query
		$result = [];
		$tableSql = static::forSql($table);
		$fieldSql = static::forSql($field);
		$sql = sprintf("SHOW FIELDS FROM %s WHERE Field = '%s';", $tableSql, $fieldSql);
		$field = static::query($sql)->fetch();
		if (!$field) {
			return null;
		}

		// Check enums like a "enum('Y','N')"
		if (!preg_match('#^enum\((.*?)\)$#', $field['Type'], $match)) {
			return null;
		}

		// Put result to cache, parse values, skip empty values
		$result = array_filter($parser($match[1]), fn($item) => !!strlen($item));

		// Sort
		sort($result);

		return $result;
	}

	/**
	 * Get default valie for enum field
	 * @return string|null
	 */
	public static function getEnumDefault(string $table, string $field): ?string
	{
		// Using cache
		static $cache = [];
		$result = &$cache[$table][$field];
		if (isset($result)) {
			return $result;
		}

		// If cache not exists, query
		$result = '';
		$tableSql = static::forSql($table);
		$fieldSql = static::forSql($field);
		$sql = sprintf("SHOW FIELDS FROM %s WHERE Field = '%s';", $tableSql, $fieldSql);
		$field = static::query($sql)->fetch();
		if (!$field) {
			return null;
		}

		// Put result to cache
		$result = $field['Default'];

		return $result;
	}

	/**
	 * Get table fields for selected ORM model
	 * @return array<string, array{
	 *   COLUMN_NAME: string,
	 *   IS_NULLABLE: string,
	 *   COLUMN_TYPE: string,
	 *   DATA_TYPE: string,
	 *   LENGTH: string|null,
	 *   NUMERIC_PRECISION: string|null,
	 *   COLUMN_KEY: string,
	 *   TITLE: string
	 * }>|null
	 */
	public static function getModelFields(string $class): ?array
	{
		if (!class_exists($class)) {
			return null;
		}

		// Get raw fields
		$tableName = $class::getTableName();
		$fields = static::getTableFields($tableName);
		if (is_null($fields)) {
			return null;
		}

		// Set empty titles
		$fields = array_map(fn($field) => [...$field, 'TITLE' => ''], $fields);

		// Get titles for fields
		foreach ($class::getMap() as $fieldCode => $field) {
			if (!array_key_exists($fieldCode, $fields)) {
				continue;
			}
			$fields[$fieldCode]['TITLE'] = $field->getTitle();
		}

		return $fields;
	}

	/**
	 * Get Y and N array
	 * @return array<string,string>
	 */
	public static function getBooleans(): array
	{
		return [
			'Y' => BxLoc::getMessage('MAIN_YES') ?? 'Yes',
			'N' => BxLoc::getMessage('MAIN_NO') ?? 'No',
		];
	}

	/**
	 * SQL transactions: start
	 * @return void
	 */
	public static function startTransaction(): void
	{
		static::connect()->startTransaction();
	}

	/**
	 * SQL transactions: commit
	 * @return void
	 */
	public static function commitTransaction(): void
	{
		static::connect()->commitTransaction();
	}

	/**
	 * SQL transactions: rollback (cancel)
	 * @return void
	 */
	public static function rollbackTransaction(): void
	{
		static::connect()->rollbackTransaction();
	}
}
