<?php

declare(strict_types=1);

namespace WD\AI\Diag\Check;

use Bitrix\Main\DB\Connection;

use WD\AI\Bitrix\Database as DatabaseHelper;
use WD\AI\Localization\Loc;

final class DatabaseChecks implements CheckGroupInterface
{
	/**
	 * @return list<CheckResult>
	 */
	public function run(): array
	{
		$connection = DatabaseHelper::connect();

		return [
			$this->connection($connection),
			$this->version($connection),
			$this->time($connection),
			$this->mode($connection),
			$this->connectionCharset($connection),
			$this->databaseCharset($connection),
			$this->tableFormat($connection),
			$this->tableCharset($connection),
			$this->tableStatus($connection),
		];
	}

	private function connection(Connection $connection): CheckResult
	{
		try {
			$connection->query('SELECT 1');
		} catch (\Throwable $error) {
			return $this->result('connection', CheckResult::STATUS_ERROR, 'CONNECTION_FAIL', [
				$error->getMessage(),
			]);
		}

		return $this->result('connection', CheckResult::STATUS_OK, 'CONNECTION_OK', [
			$this->msg('CONNECTION_TYPE', ['#TYPE#' => $connection->getType()]),
		]);
	}

	private function version(Connection $connection): CheckResult
	{
		$type = $connection->getType();
		$minimum = $type === 'pgsql' ? '11.0.0' : '5.0.0';

		try {
			$version = (string)($connection->getVersion()[0] ?? '');
		} catch (\Throwable $error) {
			return $this->result('version', CheckResult::STATUS_ERROR, 'VERSION_FAIL', [
				$error->getMessage(),
			]);
		}

		if ($version === '' || version_compare($version, $minimum, '<')) {
			return $this->result('version', CheckResult::STATUS_ERROR, 'VERSION_FAIL', [
				$this->msg('VERSION_CURRENT', [
					'#CURRENT#' => $version,
					'#REQUIRED#' => $minimum,
				]),
			]);
		}

		return $this->result('version', CheckResult::STATUS_OK, 'VERSION_OK', [
			$this->msg('VERSION_CURRENT', [
				'#CURRENT#' => $version,
				'#REQUIRED#' => $minimum,
			]),
		]);
	}

	private function time(Connection $connection): CheckResult
	{
		try {
			$row = $connection->query($connection->getType() === 'pgsql'
				? 'SELECT NOW() AS DB_TIME'
				: 'SELECT NOW() AS DB_TIME')->fetch();
			$dbTime = strtotime((string)($row['DB_TIME'] ?? ''));
		} catch (\Throwable $error) {
			return $this->result('time', CheckResult::STATUS_ERROR, 'TIME_FAIL', [
				$error->getMessage(),
			]);
		}

		$diff = $dbTime === false ? null : abs(time() - $dbTime);

		if ($diff === null || $diff > 2) {
			return $this->result('time', CheckResult::STATUS_ERROR, 'TIME_FAIL', [
				$this->msg('TIME_DIFF', ['#VALUE#' => (string)$diff]),
			]);
		}

		return $this->result('time', CheckResult::STATUS_OK, 'TIME_OK');
	}

	private function mode(Connection $connection): CheckResult
	{
		if ($connection->getType() !== 'mysql') {
			return $this->result('mode', CheckResult::STATUS_SKIPPED, 'MODE_NOT_MYSQL');
		}

		$variables = $this->variables($connection);
		$warnings = [];

		if (strtoupper((string)($variables['innodb_strict_mode'] ?? 'OFF')) !== 'OFF') {
			$warnings[] = $this->msg('MODE_INNODB_STRICT', [
				'#VALUE#' => (string)($variables['innodb_strict_mode'] ?? ''),
			]);
		}

		if ((string)($variables['sql_mode'] ?? '') !== '') {
			$warnings[] = $this->msg('MODE_SQL_MODE', [
				'#VALUE#' => (string)$variables['sql_mode'],
			]);
		}

		if (strtolower((string)($variables['default_storage_engine'] ?? 'innodb')) !== 'innodb') {
			$warnings[] = $this->msg('MODE_ENGINE', [
				'#VALUE#' => (string)$variables['default_storage_engine'],
			]);
		}

		if ($warnings !== []) {
			return $this->result('mode', CheckResult::STATUS_WARNING, 'MODE_WARN', $warnings);
		}

		return $this->result('mode', CheckResult::STATUS_OK, 'MODE_OK');
	}

	private function connectionCharset(Connection $connection): CheckResult
	{
		if ($connection->getType() !== 'mysql') {
			return $this->result('connection_charset', CheckResult::STATUS_SKIPPED, 'CHARSET_NOT_MYSQL');
		}

		$variables = $this->variables($connection);
		$charset = (string)($variables['character_set_connection'] ?? '');
		$results = (string)($variables['character_set_results'] ?? '');
		$collation = (string)($variables['collation_connection'] ?? '');
		$errors = [];

		if (!in_array($charset, ['utf8', 'utf8mb3', 'utf8mb4'], true)) {
			$errors[] = $this->msg('CONNECTION_CHARSET', ['#VALUE#' => $charset]);
		} elseif (!preg_match('/^(utf8|utf8mb3|utf8mb4)_/', $collation)) {
			$errors[] = $this->msg('CONNECTION_COLLATION', ['#VALUE#' => $collation]);
		}

		if ($charset !== $results) {
			$errors[] = $this->msg('CONNECTION_RESULTS', [
				'#CONNECTION#' => $charset,
				'#RESULTS#' => $results,
			]);
		}

		if ($errors !== []) {
			return $this->result('connection_charset', CheckResult::STATUS_ERROR, 'CONNECTION_CHARSET_FAIL', $errors);
		}

		return $this->result('connection_charset', CheckResult::STATUS_OK, 'CONNECTION_CHARSET_OK', [
			$this->msg('CONNECTION_CHARSET_VALUE', [
				'#CHARSET#' => $charset,
				'#COLLATION#' => $collation,
			]),
		]);
	}

	private function databaseCharset(Connection $connection): CheckResult
	{
		if ($connection->getType() !== 'mysql') {
			return $this->result('database_charset', CheckResult::STATUS_SKIPPED, 'CHARSET_NOT_MYSQL');
		}

		$variables = $this->variables($connection);
		$connectionCharset = (string)($variables['character_set_connection'] ?? '');
		$connectionCollation = (string)($variables['collation_connection'] ?? '');
		$databaseCharset = (string)($variables['character_set_database'] ?? '');
		$databaseCollation = (string)($variables['collation_database'] ?? '');
		$errors = [];

		if ($connectionCharset !== $databaseCharset) {
			$errors[] = $this->msg('DATABASE_CHARSET', [
				'#CONNECTION#' => $connectionCharset,
				'#DATABASE#' => $databaseCharset,
			]);
		}

		if ($connectionCollation !== $databaseCollation) {
			$errors[] = $this->msg('DATABASE_COLLATION', [
				'#CONNECTION#' => $connectionCollation,
				'#DATABASE#' => $databaseCollation,
			]);
		}

		if ($errors !== []) {
			return $this->result('database_charset', CheckResult::STATUS_ERROR, 'DATABASE_CHARSET_FAIL', $errors);
		}

		return $this->result('database_charset', CheckResult::STATUS_OK, 'DATABASE_CHARSET_OK', [
			$this->msg('DATABASE_CHARSET_VALUE', [
				'#CHARSET#' => $databaseCharset,
				'#COLLATION#' => $databaseCollation,
			]),
		]);
	}

	private function tableFormat(Connection $connection): CheckResult
	{
		if ($connection->getType() !== 'mysql') {
			return $this->result('table_format', CheckResult::STATUS_SKIPPED, 'TABLE_FORMAT_NOT_MYSQL');
		}

		$sql = "SELECT TABLE_NAME, ENGINE, ROW_FORMAT
			FROM information_schema.TABLES
			WHERE TABLE_SCHEMA = DATABASE()
				AND TABLE_TYPE = 'BASE TABLE'
				AND TABLE_NAME LIKE 'b\\_%'
				AND (
					UPPER(ROW_FORMAT) IN ('REDUNDANT', 'COMPACT')
					OR ENGINE <> 'InnoDB'
				)";

		try {
			$rows = $connection->query($sql)->fetchAll();
		} catch (\Throwable $error) {
			return $this->result('table_format', CheckResult::STATUS_ERROR, 'TABLE_FORMAT_FAIL', [
				$error->getMessage(),
			]);
		}

		if ($rows === []) {
			return $this->result('table_format', CheckResult::STATUS_OK, 'TABLE_FORMAT_OK');
		}

		$details = [];

		foreach (array_slice($rows, 0, 50) as $row) {
			$details[] = $this->msg('TABLE_FORMAT_ROW', [
				'#TABLE#' => (string)($row['TABLE_NAME'] ?? ''),
				'#ENGINE#' => (string)($row['ENGINE'] ?? ''),
				'#FORMAT#' => (string)($row['ROW_FORMAT'] ?? ''),
			]);
		}

		return $this->result('table_format', CheckResult::STATUS_WARNING, 'TABLE_FORMAT_WARN', $details);
	}

	private function tableCharset(Connection $connection): CheckResult
	{
		if ($connection->getType() !== 'mysql') {
			return $this->result('table_charset', CheckResult::STATUS_SKIPPED, 'CHARSET_NOT_MYSQL');
		}

		$variables = $this->variables($connection);
		$databaseCollation = (string)($variables['collation_database'] ?? '');
		$sql = "SELECT TABLE_NAME, TABLE_COLLATION
			FROM information_schema.TABLES
			WHERE TABLE_SCHEMA = DATABASE()
				AND TABLE_TYPE = 'BASE TABLE'
				AND TABLE_NAME LIKE 'b\\_%'
				AND TABLE_COLLATION <> '" . $connection->getSqlHelper()->forSql($databaseCollation) . "'";

		try {
			$rows = $connection->query($sql)->fetchAll();
		} catch (\Throwable $error) {
			return $this->result('table_charset', CheckResult::STATUS_ERROR, 'TABLE_CHARSET_FAIL', [
				$error->getMessage(),
			]);
		}

		if ($rows === []) {
			return $this->result('table_charset', CheckResult::STATUS_OK, 'TABLE_CHARSET_OK', [
				$this->msg('TABLE_CHARSET_VALUE', ['#VALUE#' => $databaseCollation]),
			]);
		}

		$details = [];

		foreach (array_slice($rows, 0, 50) as $row) {
			$details[] = $this->msg('TABLE_CHARSET_ROW', [
				'#TABLE#' => (string)($row['TABLE_NAME'] ?? ''),
				'#COLLATION#' => (string)($row['TABLE_COLLATION'] ?? ''),
			]);
		}

		return $this->result('table_charset', CheckResult::STATUS_WARNING, 'TABLE_CHARSET_WARN', $details);
	}

	private function tableStatus(Connection $connection): CheckResult
	{
		if ($connection->getType() !== 'mysql') {
			return $this->result('table_status', CheckResult::STATUS_SKIPPED, 'TABLE_STATUS_NOT_MYSQL');
		}

		try {
			$tables = $connection->query("SHOW TABLES LIKE 'b\\_%'")->fetchAll();
		} catch (\Throwable $error) {
			return $this->result('table_status', CheckResult::STATUS_ERROR, 'TABLE_STATUS_FAIL', [
				$error->getMessage(),
			]);
		}

		$names = array_map(static fn(array $row): string => (string)reset($row), $tables);
		$helper = $connection->getSqlHelper();
		$errors = [];

		foreach (array_chunk($names, 50) as $chunk) {
			$quoted = array_map(static fn(string $table): string => $helper->quote($table), $chunk);

			try {
				$rows = $connection->query('CHECK TABLE ' . implode(', ', $quoted))->fetchAll();
			} catch (\Throwable $error) {
				$errors[] = $error->getMessage();
				continue;
			}

			foreach ($rows as $row) {
				if (in_array((string)($row['Msg_type'] ?? ''), ['error', 'warning'], true)) {
					$errors[] = (string)($row['Table'] ?? '') . ': ' . (string)($row['Msg_text'] ?? '');
				}
			}
		}

		if ($errors !== []) {
			return $this->result('table_status', CheckResult::STATUS_ERROR, 'TABLE_STATUS_FAIL', $errors);
		}

		return $this->result('table_status', CheckResult::STATUS_OK, 'TABLE_STATUS_OK', [
			$this->msg('TABLE_STATUS_CHECKED', ['#COUNT#' => (string)count($names)]),
		]);
	}

	/**
	 * @return array<string, string>
	 */
	private function variables(Connection $connection): array
	{
		$result = [];

		try {
			foreach ($connection->query('SHOW VARIABLES')->fetchAll() as $row) {
				$name = (string)($row['Variable_name'] ?? '');
				$value = (string)($row['Value'] ?? '');

				if ($name !== '') {
					$result[$name] = $value;
				}
			}
		} catch (\Throwable) {
			// The caller reports the missing values through their own checks.
		}

		return $result;
	}

	/**
	 * @param list<string> $details
	 */
	private function result(string $code, string $status, string $message, array $details = []): CheckResult
	{
		return new CheckResult(
			'db.' . $code,
			$this->msg('TITLE_' . strtoupper(str_replace('.', '_', $code))),
			$status,
			$this->msg($message),
			$details
		);
	}

	/**
	 * @param array<string, string>|null $replace
	 */
	private function msg(string $name, ?array $replace = null): string
	{
		return (string)Loc::getMessage($name, $replace, class: self::class);
	}
}
