<?php

declare(strict_types=1);

namespace WD\AI\Command\Directory;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ConfirmationPreviewInterface;
use WD\AI\Command\File\FileData;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'directory:rename')]
final class DirectoryRename extends AbstractCommand implements ConfirmationPreviewInterface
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
				'target' => [
					'description' => $this->loc('PARAM_TARGET'),
					'minLength' => 1,
					'type' => 'string',
				],
			],
			'required' => ['path', 'target'],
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
			$this->loc('HINT_MOVE'),
			$this->loc('HINT_TARGET'),
			$this->loc('HINT_PROTECTED'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['path' => '/local/test', 'target' => '/local/test2'];
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return list<array{label: string, value: string, type?: string, language?: string}>
	 */
	public function getConfirmationPreview(array $arguments): array
	{
		return [
			[
				'label' => $this->loc('PREVIEW_FROM'),
				'type' => 'text',
				'value' => (string)($arguments['path'] ?? ''),
			],
			[
				'label' => $this->loc('PREVIEW_TO'),
				'type' => 'text',
				'value' => (string)($arguments['target'] ?? ''),
			],
		];
	}

	protected function doExecute(array $params): array
	{
		$path = trim((string)($params['path'] ?? ''));
		$target = trim((string)($params['target'] ?? ''));
		$source = FileData::resolveExisting($path);
		$destination = FileData::resolveTarget($target);

		if (FileData::isSymlink($path) || FileData::isSymlink($target)) {
			throw new CommandException($this->loc('ERROR_SYMLINK'));
		}

		$relative = FileData::relative($source);

		if ($relative === '/' || !is_dir($source)) {
			throw new CommandException($this->loc('ERROR_NOT_DIR'));
		}

		if (FileData::containsProtected($source)) {
			throw new CommandException($this->loc('ERROR_PROTECTED'));
		}

		if (file_exists($destination)) {
			throw new CommandException($this->loc('ERROR_TARGET_EXISTS'));
		}

		if (str_starts_with($destination . DIRECTORY_SEPARATOR, $source . DIRECTORY_SEPARATOR)) {
			throw new CommandException($this->loc('ERROR_INTO_SELF'));
		}

		FileData::assertWriteAllowed($source);
		FileData::assertWriteAllowed($destination);

		if (!FileData::can('fm_edit_existent_folder', $source)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS_SOURCE'));
		}

		if (!FileData::can('fm_create_new_folder', $destination)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS_TARGET'));
		}

		if (!is_writable(dirname($source)) || !is_writable(dirname($destination))) {
			throw new CommandException($this->loc('ERROR_WRITABLE'));
		}

		if (!rename($source, $destination)) {
			throw new CommandException($this->loc('ERROR_RENAME'));
		}

		return [
			'directory' => [
				'PATH' => FileData::relative($destination),
				'SOURCE' => $relative,
			],
		];
	}
}
