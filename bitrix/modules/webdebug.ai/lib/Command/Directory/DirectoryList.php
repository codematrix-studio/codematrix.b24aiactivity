<?php

declare(strict_types=1);

namespace WD\AI\Command\Directory;

use DirectoryIterator;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\File\FileData;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'directory:list')]
final class DirectoryList extends AbstractCommand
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
				'hidden' => [
					'default' => false,
					'description' => $this->loc('PARAM_HIDDEN'),
					'type' => 'boolean',
				],
				'brief' => [
					'default' => true,
					'description' => $this->loc('PARAM_BRIEF'),
					'type' => 'boolean',
				],
				'fields' => [
					'description' => $this->loc('PARAM_FIELDS'),
					'items' => ['enum' => ['MTIME', 'NAME', 'PATH', 'RIGHTS', 'SIZE', 'TYPE'], 'type' => 'string'],
					'type' => 'array',
				],
				'limit' => [
					'default' => 100,
					'description' => $this->loc('PARAM_LIMIT'),
					'maximum' => 1000,
					'minimum' => 1,
					'type' => 'integer',
				],
				'sort' => [
					'default' => 'name',
					'description' => $this->loc('PARAM_SORT'),
					'enum' => ['name', 'mtime', 'size'],
					'type' => 'string',
				],
				'order' => [
					'default' => 'asc',
					'description' => $this->loc('PARAM_ORDER'),
					'enum' => ['asc', 'desc'],
					'type' => 'string',
				],
				'path' => [
					'default' => '/',
					'description' => $this->loc('PARAM_PATH'),
					'type' => 'string',
				],
				'rights' => [
					'default' => false,
					'description' => $this->loc('PARAM_RIGHTS'),
					'type' => 'boolean',
				],
			],
			'type' => 'object',
		];
	}
	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'additionalProperties' => true,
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
			$this->loc('HINT_PATH'),
			$this->loc('HINT_HIDDEN'),
			$this->loc('HINT_LIMIT'),
			$this->loc('HINT_SORT'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['path' => '/local', 'hidden' => false, 'limit' => 50];
	}

	protected function doExecute(array $params): array
	{
		$path = (string)($params['path'] ?? '/');
		$absolute = FileData::resolveExisting($path);

		if (!is_dir($absolute)) {
			throw new CommandException($this->loc('ERROR_NOT_DIR'));
		}

		if (!FileData::can('fm_view_listing', $absolute)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS'));
		}

		if (!is_readable($absolute)) {
			throw new CommandException($this->loc('ERROR_READABLE'));
		}

		$showHidden = ($params['hidden'] ?? false) === true;
		$limit = max(1, min((int)($params['limit'] ?? 100), 1000));
		$brief = ($params['brief'] ?? true) === true;
		$rights = ($params['rights'] ?? false) === true;
		$fields = $this->fields($params['fields'] ?? null, $brief, $rights);
		$sort = is_string($params['sort'] ?? null) ? $params['sort'] : 'name';
		$order = is_string($params['order'] ?? null) ? $params['order'] : 'asc';
		$items = [];
		$iterator = new DirectoryIterator($absolute);

		foreach ($iterator as $item) {
			if ($item->isDot() || $item->isLink()) {
				continue;
			}

			$name = $item->getFilename();

			if (!$showHidden && str_starts_with($name, '.')) {
				continue;
			}

			$itemPath = $item->getPathname();
			$isDir = $item->isDir();

			$items[] = [
				'MTIME' => (int)$item->getMTime(),
				'NAME' => $name,
				'PATH' => FileData::relative($itemPath),
				'RIGHTS' => [
					'BX.CREATE_FILE' => $isDir && FileData::can('fm_create_new_file', $itemPath),
					'BX.CREATE_FOLDER' => $isDir && FileData::can('fm_create_new_folder', $itemPath),
					'BX.DELETE' => FileData::can(
						$isDir ? 'fm_delete_folder' : 'fm_delete_file',
						$itemPath
					),
					'BX.EDIT' => FileData::can(
						$isDir ? 'fm_edit_existent_folder' : 'fm_edit_existent_file',
						$itemPath
					),
					'BX.VIEW' => FileData::can(
						$isDir ? 'fm_view_listing' : 'fm_view_file',
						$itemPath
					),
					'IS_READABLE' => is_readable($itemPath),
					'IS_WRITABLE' => is_writable($itemPath),
				],
				'SIZE' => $isDir ? null : (int)$item->getSize(),
				'TYPE' => $isDir ? 'dir' : 'file',
			];
		}

		usort(
			$items,
			static function (array $left, array $right) use ($sort, $order): int {
				if ($sort === 'name' && $left['TYPE'] !== $right['TYPE']) {
					$result = $left['TYPE'] === 'dir' ? -1 : 1;
				} elseif ($sort === 'mtime') {
					$result = (int)$left['MTIME'] <=> (int)$right['MTIME'];
				} elseif ($sort === 'size') {
					$result = (int)($left['SIZE'] ?? 0) <=> (int)($right['SIZE'] ?? 0);
				} else {
					$result = strnatcasecmp((string)$left['NAME'], (string)$right['NAME']);
				}

				if ($result === 0 && $sort !== 'name') {
					$result = strnatcasecmp((string)$left['NAME'], (string)$right['NAME']);
				}

				return $order === 'desc' ? -$result : $result;
			}
		);

		$result = [];

		foreach (array_slice($items, 0, $limit) as $item) {
			$result[] = array_intersect_key($item, array_flip($fields));
		}

		return ['items' => $result];
	}

	/**
	 * @return list<string>
	 */
	private function fields(mixed $fields, bool $brief, bool $rights): array
	{
		$allowed = ['MTIME', 'NAME', 'PATH', 'RIGHTS', 'SIZE', 'TYPE'];
		$default = $brief
			? ['MTIME', 'NAME', 'PATH', 'SIZE', 'TYPE']
			: ['MTIME', 'NAME', 'PATH', 'RIGHTS', 'SIZE', 'TYPE'];

		if (!is_array($fields) || $fields === []) {
			return $rights && !in_array('RIGHTS', $default, true)
				? [...$default, 'RIGHTS']
				: $default;
		}

		$result = [];

		foreach ($fields as $field) {
			$field = strtoupper((string)$field);

			if (in_array($field, $allowed, true)) {
				$result[$field] = true;
			}
		}

		return array_keys($result);
	}
}
