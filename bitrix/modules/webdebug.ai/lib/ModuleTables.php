<?php

declare(strict_types=1);

namespace WD\AI;

use WD\AI\Bitrix\Database;

/**
 * Module database tables and their SQL schema.
 *
 * The live database is the source of truth: schema changes are applied to the
 * tables directly, and `tables.dump` regenerates the install SQL from it.
 */
final class ModuleTables
{
	private const TABLE_PREFIX = 'wd_ai_';

	/** @var list<string>|null */
	private ?array $tables = null;

	/**
	 * Get module table names.
	 * @return list<string>
	 */
	public function getTables(): array
	{
		if ($this->tables !== null) {
			return $this->tables;
		}

		$pattern = Database::forSql(self::TABLE_PREFIX . '%');
		$rows = Database::query("SHOW TABLES LIKE '{$pattern}'")->fetchAll();

		$tables = [];
		foreach ($rows as $row) {
			$table = reset($row);

			if (is_string($table) && str_starts_with($table, self::TABLE_PREFIX)) {
				$tables[] = $table;
			}
		}

		sort($tables);

		return $this->tables = $tables;
	}

	/**
	 * Get CREATE TABLE SQL for all module tables.
	 * @return string
	 */
	public function getSql(): string
	{
		$schemas = [];

		foreach ($this->getTables() as $table) {
			$schema = Database::getTableSchema($table);

			if ($schema !== null) {
				$schemas[] = $schema;
			}
		}

		if ($schemas === []) {
			return '';
		}

		return implode(PHP_EOL . PHP_EOL, $schemas) . PHP_EOL;
	}

	/**
	 * Get DROP TABLE SQL for all module tables.
	 * @return string
	 */
	public function getUninstallSql(): string
	{
		$lines = [];

		foreach ($this->getTables() as $table) {
			$lines[] = "DROP TABLE IF EXISTS `{$table}`;";
		}

		if ($lines === []) {
			return '';
		}

		return implode(PHP_EOL, $lines) . PHP_EOL;
	}
}
