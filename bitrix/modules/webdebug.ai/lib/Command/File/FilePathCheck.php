<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'file:path.check')]
final class FilePathCheck extends AbstractCommand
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
				'path' => [
					'description' => $this->loc('PARAM_PATH'),
					'minLength' => 1,
					'type' => 'string',
				],
			],
			'required' => ['path'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'path' => [
					'additionalProperties' => true,
					'type' => 'object',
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
			$this->loc('HINT_CHECK'),
			$this->loc('HINT_BEFORE'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['path' => '/local/templates/.default/header.php'];
	}

	protected function doExecute(array $params): array
	{
		$path = trim((string)($params['path'] ?? ''));

		if ($path === '') {
			throw new CommandException($this->loc('ERROR_PATH'));
		}

		$exists = false;

		try {
			$absolute = FileData::resolveExisting($path);
			$exists = true;
		} catch (CommandException) {
			$absolute = FileData::resolveTarget($path);
		}

		$isDir = $exists && is_dir($absolute);
		$isFile = $exists && is_file($absolute);
		$rightsPath = $exists ? $absolute : dirname($absolute);

		return [
			'path' => [
				'BITRIX' => [
					'CREATE_FILE' => FileData::can('fm_create_new_file', $absolute),
					'CREATE_FOLDER' => FileData::can('fm_create_new_folder', $absolute),
					'DELETE_FILE' => FileData::can('fm_delete_file', $absolute),
					'DELETE_FOLDER' => FileData::can('fm_delete_folder', $absolute),
					'EDIT_FILE' => FileData::can('fm_edit_existent_file', $absolute),
					'VIEW_FILE' => FileData::can('fm_view_file', $rightsPath),
					'VIEW_LISTING' => FileData::can('fm_view_listing', $rightsPath),
				],
				'EXISTS' => $exists,
				'MTIME' => $exists ? (int)filemtime($absolute) : null,
				'PATH' => FileData::relative($absolute),
				'SERVER' => [
					'IS_READABLE' => $exists && is_readable($absolute),
					'IS_WRITABLE' => $exists && is_writable($absolute),
					'PARENT_IS_WRITABLE' => is_writable(dirname($absolute)),
				],
				'SIZE' => $isFile ? (int)filesize($absolute) : null,
				'TYPE' => $isDir ? 'dir' : ($isFile ? 'file' : null),
			],
		];
	}
}
