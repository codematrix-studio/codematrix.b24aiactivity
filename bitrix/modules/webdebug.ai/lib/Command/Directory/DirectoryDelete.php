<?php

declare(strict_types=1);

namespace WD\AI\Command\Directory;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ConfirmationPreviewInterface;
use WD\AI\Command\File\FileData;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'directory:delete')]
final class DirectoryDelete extends AbstractCommand implements ConfirmationPreviewInterface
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
				'directory' => [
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
			$this->loc('HINT_EMPTY'),
			$this->loc('HINT_RECURSIVE'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['path' => '/local/test'];
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return list<array{label: string, value: string, type?: string, language?: string}>
	 */
	public function getConfirmationPreview(array $arguments): array
	{
		return [
			[
				'label' => $this->loc('PREVIEW_PATH'),
				'type' => 'text',
				'value' => (string)($arguments['path'] ?? ''),
			],
		];
	}

	protected function doExecute(array $params): array
	{
		$path = trim((string)($params['path'] ?? ''));
		$absolute = FileData::resolveExisting($path);

		if (FileData::isSymlink($path)) {
			throw new CommandException($this->loc('ERROR_SYMLINK'));
		}
		$relative = FileData::relative($absolute);

		if ($relative === '/' || !is_dir($absolute)) {
			throw new CommandException($this->loc('ERROR_NOT_DIR'));
		}

		if (!FileData::can('fm_delete_folder', $absolute)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS'));
		}

		if (!is_writable(dirname($absolute))) {
			throw new CommandException($this->loc('ERROR_WRITABLE'));
		}

		$items = array_values(array_diff((array)scandir($absolute), ['.', '..']));

		if ($items !== []) {
			throw new CommandException($this->loc('ERROR_NOT_EMPTY'));
		}

		if (!rmdir($absolute)) {
			throw new CommandException($this->loc('ERROR_DELETE'));
		}

		return [
			'directory' => [
				'DELETED' => true,
				'PATH' => $relative,
			],
		];
	}
}
