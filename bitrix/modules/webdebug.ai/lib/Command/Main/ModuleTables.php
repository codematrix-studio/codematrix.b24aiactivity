<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Bitrix\Database;
use WD\AI\Bitrix\Module as ModuleHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Support\File;

#[ReadCommand(id: 'main:module.tables')]
final class ModuleTables extends AbstractCommand
{
	public function getTitle(): string
	{
		return $this->loc('TITLE');
	}

	public function getDescription(): string
	{
		return $this->loc('DESCRIPTION');
	}

	public function getParameters(): array
	{
		return [
			'additionalProperties' => false,
			'properties' => [
				'module_id' => [
					'description' => $this->loc('PARAM_MODULE_ID'),
					'minLength' => 1,
					'type' => 'string',
				],
			],
			'required' => ['module_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'module_id' => ['type' => 'string'],
				'prefix' => ['type' => 'string'],
				'sql_files' => [
					'items' => [
						'properties' => [
							'PATH' => ['type' => 'string'],
							'SIZE' => ['type' => 'integer'],
						],
						'type' => 'object',
					],
					'type' => 'array',
				],
				'tables' => [
					'items' => [
						'properties' => [
							'NAME' => ['type' => 'string'],
							'SCHEMA' => ['type' => 'string'],
						],
						'type' => 'object',
					],
					'type' => 'array',
				],
			],
			'type' => 'object',
		];
	}

	/**
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [
			$this->loc('HINT_SQL_FILES'),
			$this->loc('HINT_PREFIX'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['module_id' => 'webdebug.ai'];
	}

	protected function doExecute(array $params): array
	{
		$moduleId = trim((string)($params['module_id'] ?? ''));

		if (!ModuleHelper::isValid($moduleId)) {
			throw new CommandException($this->loc('ERROR_MODULE_ID'));
		}

		if (!ModuleAccess::canRead($moduleId)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$prefix = str_replace('.', '_', $moduleId) . '_';
		$prefixes = [$prefix, 'b_' . $prefix];
		$sqlFiles = [];
		$sqlPaths = [];
		$modulePath = $this->getModulePath($moduleId);

		if ($modulePath !== '') {
			$sqlPaths = File::findFiles($modulePath . '/install', 'sql');

			foreach ($sqlPaths as $file) {
				$sqlFiles[] = [
					'PATH' => File::getRelativeFilename($file),
					'SIZE' => (int)filesize($file),
				];
			}
		}

		return [
			'module_id' => $moduleId,
			'prefix' => $prefix,
			'sql_files' => $sqlFiles,
			'tables' => $this->getTables($prefixes, $this->getSqlTableNames($sqlPaths)),
		];
	}

	/**
	 * Get live database tables declared by SQL files or matched by prefixes.
	 *
	 * @param list<string> $prefixes
	 * @param list<string> $sqlTables
	 * @return list<array{NAME: string, SCHEMA: string}>
	 */
	private function getTables(array $prefixes, array $sqlTables): array
	{
		$conditions = [];

		foreach ($prefixes as $prefix) {
			$pattern = Database::forSql($prefix . '%');
			$conditions[] = "TABLE_NAME LIKE '{$pattern}'";
		}

		if ($sqlTables !== []) {
			$names = array_map(
				static fn(string $name): string => "'" . Database::forSql($name) . "'",
				$sqlTables
			);
			$conditions[] = 'TABLE_NAME IN (' . implode(', ', $names) . ')';
		}

		if ($conditions === []) {
			return [];
		}

		$where = '(' . implode(' OR ', $conditions) . ')';
		$rows = Database::query(
			"SELECT TABLE_NAME
			FROM INFORMATION_SCHEMA.TABLES
			WHERE TABLE_SCHEMA = DATABASE()
				AND TABLE_TYPE = 'BASE TABLE'
				AND {$where}"
		)->fetchAll();
		$tables = [];

		foreach ($rows as $row) {
			$name = (string)($row['TABLE_NAME'] ?? '');

			if ($name === '') {
				continue;
			}

			$tables[] = [
				'NAME' => $name,
				'SCHEMA' => Database::getTableSchema($name) ?? '',
			];
		}

		usort(
			$tables,
			static fn(array $left, array $right): int => strcmp(
				(string)$left['NAME'],
				(string)$right['NAME']
			)
		);

		return $tables;
	}

	/**
	 * Extract table names from CREATE TABLE statements in SQL files.
	 *
	 * @param array<string> $paths
	 * @return list<string>
	 */
	private function getSqlTableNames(array $paths): array
	{
		$names = [];

		foreach ($paths as $path) {
			if (!is_file($path) || !is_readable($path)) {
				continue;
			}

			$content = file_get_contents($path);

			if ($content === false) {
				continue;
			}

			if (
				preg_match_all(
					'#\bCREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?#i',
					$content,
					$matches
				) > 0
			) {
				foreach ($matches[1] as $name) {
					$names[$name] = true;
				}
			}
		}

		return array_keys($names);
	}

	/**
	 * Resolve a module directory, preferring local modules.
	 * @return string
	 */
	private function getModulePath(string $moduleId): string
	{
		$root = File::documentRoot();

		foreach (['/local/modules/', '/bitrix/modules/'] as $base) {
			$path = $root . $base . $moduleId;

			if (is_dir($path)) {
				return $path;
			}
		}

		return '';
	}
}
