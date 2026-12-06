<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CModule as BxModule;

use DirectoryIterator;

use WD\AI\Bitrix\Module as ModuleHelper;
use WD\AI\Support\File;
use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'main:module.list')]
final class ModuleList extends AbstractCommand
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
				'bitrix' => [
					'default' => null,
					'description' => $this->loc('PARAM_BITRIX'),
					'type' => ['boolean', 'null'],
				],
				'installed' => [
					'default' => true,
					'description' => $this->loc('PARAM_INSTALLED'),
					'type' => 'boolean',
				],
				'idOnly' => [
					'default' => false,
					'description' => $this->loc('PARAM_ID_ONLY'),
					'type' => 'boolean',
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
			$this->loc('HINT_BITRIX'),
			$this->loc('HINT_INSTALLED'),
			$this->loc('HINT_ID_ONLY'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'bitrix' => false,
			'installed' => true,
			'idOnly' => true,
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'ids' => [
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'items' => [
					'items' => [
						'properties' => [
							'DATE_ACTIVE' => ['type' => 'string'],
							'ID' => ['type' => 'string'],
							'INSTALLED' => ['type' => 'boolean'],
							'NAME' => ['type' => 'string'],
							'PATH' => ['type' => 'string'],
							'VERSION' => ['type' => 'string'],
						],
						'type' => 'object',
					],
					'type' => 'array',
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$bitrix = $params['bitrix'] ?? null;
		$bitrix = is_bool($bitrix) ? $bitrix : null;
		$installed = ($params['installed'] ?? true) === true;
		$idOnly = ($params['idOnly'] ?? false) === true;
		$items = $installed ? $this->installedItems() : $this->discoveredItems();

		$items = array_values(array_filter(
			$items,
			static function (array $item) use ($bitrix): bool {
				if ($bitrix === null) {
					return true;
				}

				$hasDot = str_contains((string)$item['ID'], '.');

				return $bitrix ? !$hasDot : $hasDot;
			}
		));

		usort(
			$items,
			static fn(array $left, array $right): int => strcmp(
				(string)$left['ID'],
				(string)$right['ID']
			)
		);

		if ($idOnly) {
			return [
				'ids' => array_map(
					static fn(array $item): string => (string)$item['ID'],
					$items
				),
			];
		}

		return ['items' => $items];
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function installedItems(): array
	{
		$items = [];
		$result = BxModule::GetList();

		while ($row = $result->Fetch()) {
			$moduleId = (string)($row['ID'] ?? '');

			if ($moduleId === '') {
				continue;
			}

			$items[] = [
				'DATE_ACTIVE' => (string)($row['DATE_ACTIVE'] ?? ''),
				'ID' => $moduleId,
				'INSTALLED' => true,
				'NAME' => ModuleHelper::getModuleName($moduleId) ?? '',
				'PATH' => ModuleHelper::getModulePath($moduleId) ?? '',
				'VERSION' => ModuleHelper::getModuleVersion($moduleId) ?? '',
			];
		}

		return $items;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function discoveredItems(): array
	{
		$items = [];
		$root = File::documentRoot();

		foreach (['/local/modules', '/bitrix/modules'] as $prefix) {
			$directory = $root . $prefix;

			if (!is_dir($directory)) {
				continue;
			}

			$iterator = new DirectoryIterator($directory);

			foreach ($iterator as $item) {
				if ($item->isDot() || !$item->isDir() || $item->isLink()) {
					continue;
				}

				$moduleId = $item->getFilename();

				if (
					!preg_match('#^[a-z0-9_]+(\.[a-z0-9_]+)*$#i', $moduleId)
					|| isset($items[$moduleId])
				) {
					continue;
				}

				$path = $prefix . '/' . $moduleId;
				$versionFile = $root . $path . '/install/version.php';

				if (!is_file($versionFile) || !is_readable($versionFile)) {
					continue;
				}

				$items[$moduleId] = [
					'DATE_ACTIVE' => '',
					'ID' => $moduleId,
					'INSTALLED' => ModuleHelper::isInstalled($moduleId),
					'NAME' => $moduleId,
					'PATH' => $path,
					'VERSION' => $this->readVersion($versionFile),
				];
			}
		}

		return array_values($items);
	}

	private function readVersion(string $file): string
	{
		$content = file_get_contents($file);

		if (!is_string($content)) {
			return '';
		}

		if (preg_match('~["\']VERSION["\']\s*=>\s*["\']([^"\']+)["\']~', $content, $match) !== 1) {
			return '';
		}

		return trim($match[1]);
	}
}
