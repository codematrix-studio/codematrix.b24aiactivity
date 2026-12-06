<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ConfirmationPreviewInterface;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'file:rename')]
final class FileRename extends AbstractCommand implements ConfirmationPreviewInterface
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
				'overwrite' => [
					'default' => false,
					'description' => $this->loc('PARAM_OVERWRITE'),
					'type' => 'boolean',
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
				'file' => [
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
			$this->loc('HINT_OVERWRITE'),
			$this->loc('HINT_SYMLINK'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['path' => '/local/test.txt', 'target' => '/local/test2.txt'];
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return list<array{label: string, value: string, type?: string, language?: string}>
	 */
	public function getConfirmationPreview(array $arguments): array
	{
		$fields = [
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

		if (($arguments['overwrite'] ?? false) === true) {
			$fields[] = [
				'label' => $this->loc('PREVIEW_OVERWRITE'),
				'type' => 'text',
				'value' => $this->loc('PREVIEW_YES'),
			];
		}

		return $fields;
	}

	protected function doExecute(array $params): array
	{
		$path = trim((string)($params['path'] ?? ''));
		$target = trim((string)($params['target'] ?? ''));
		$overwrite = ($params['overwrite'] ?? false) === true;
		$source = FileData::resolveExisting($path);
		$destination = FileData::resolveTarget($target);
		FileData::assertWriteAllowed($source);
		FileData::assertWriteAllowed($destination);

		if (FileData::isSymlink($path) || FileData::isSymlink($target)) {
			throw new CommandException($this->loc('ERROR_SYMLINK'));
		}

		if (!is_file($source)) {
			throw new CommandException($this->loc('ERROR_SOURCE_NOT_FILE'));
		}

		if (!FileData::can('fm_edit_existent_file', $source)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS_SOURCE'));
		}

		if (!is_writable(dirname($source)) || !is_writable(dirname($destination))) {
			throw new CommandException($this->loc('ERROR_WRITABLE'));
		}

		if (file_exists($destination)) {
			if (!$overwrite || !is_file($destination)) {
				throw new CommandException($this->loc('ERROR_TARGET_EXISTS'));
			}

			if (!FileData::can('fm_edit_existent_file', $destination)) {
				throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS_TARGET'));
			}
		} elseif (!FileData::can('fm_create_new_file', $destination)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS_NEW'));
		}

		if (!rename($source, $destination)) {
			throw new CommandException($this->loc('ERROR_RENAME'));
		}

		return [
			'file' => [
				'PATH' => FileData::relative($destination),
				'SOURCE' => FileData::relative($source),
			],
		];
	}
}
