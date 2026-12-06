<?php

declare(strict_types=1);

namespace WD\AI\Command\Directory;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use UnexpectedValueException;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ConfirmationPreviewInterface;
use WD\AI\Command\File\FileData;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'directory:copy')]
final class DirectoryCopy extends AbstractCommand implements ConfirmationPreviewInterface
{
	private const MAX_FILES = 10000;

	private const MAX_BYTES = 536870912;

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
			$this->loc('HINT_COPY'),
			$this->loc('HINT_TARGET'),
			$this->loc('HINT_PROTECTED'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['path' => '/local/test', 'target' => '/local/test-copy'];
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return list<array{label: string, value: string, type?: string, language?: string}>
	 */
	public function getConfirmationPreview(array $arguments): array
	{
		return [
			[
				'label' => $this->loc('PREVIEW_SOURCE'),
				'type' => 'text',
				'value' => (string)($arguments['path'] ?? ''),
			],
			[
				'label' => $this->loc('PREVIEW_TARGET'),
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
		FileData::assertWriteAllowed($destination);

		if (FileData::isSymlink($path) || FileData::isSymlink($target)) {
			throw new CommandException($this->loc('ERROR_SYMLINK'));
		}

		$relative = FileData::relative($source);

		if ($relative === '/' || !is_dir($source)) {
			throw new CommandException($this->loc('ERROR_NOT_DIR'));
		}

		if (!FileData::can('fm_view_listing', $source)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS_READ'));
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

		if (!is_writable(dirname($destination))) {
			throw new CommandException($this->loc('ERROR_WRITABLE'));
		}

		$entries = $this->scan($source);
		$this->checkCopyAccess($source, $destination, $entries);

		if (!mkdir($destination, 0755)) {
			throw new CommandException($this->loc('ERROR_CREATE_TARGET'));
		}

		$copied = 0;
		$bytes = 0;

		foreach ($entries as $entry) {
			$sourcePath = $source . $entry['path'];
			$destinationPath = $destination . $entry['path'];

			if ($entry['directory']) {
				if (!mkdir($destinationPath, 0755) && !is_dir($destinationPath)) {
					throw new CommandException($this->loc(
						'ERROR_CREATE_DIR',
						['#PATH#' => $entry['path']]
					));
				}

				continue;
			}

			if (!copy($sourcePath, $destinationPath)) {
				throw new CommandException($this->loc(
					'ERROR_COPY_FILE',
					['#PATH#' => $entry['path']]
				));
			}

			$copied++;
			$bytes += $entry['size'];
		}

		return [
			'directory' => [
				'BYTES' => $bytes,
				'FILES' => $copied,
				'PATH' => FileData::relative($destination),
				'SOURCE' => $relative,
			],
		];
	}

	/**
	 * Scan the source directory without following symlinks.
	 *
	 * @throws CommandException
	 * @return list<array{path: string, directory: bool, size: int}>
	 */
	private function scan(string $source): array
	{
		$entries = [];
		$files = 0;
		$bytes = 0;

		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
				RecursiveIteratorIterator::SELF_FIRST
			);

			foreach ($iterator as $item) {
				if (!($item instanceof SplFileInfo)) {
					continue;
				}

				if ($item->isLink()) {
					throw new CommandException($this->loc('ERROR_SYMLINK_IN_DIR'));
				}

				$path = '/' . ltrim(substr($item->getPathname(), strlen($source)), '/');

				if ($item->isDir()) {
					$entries[] = ['path' => $path, 'directory' => true, 'size' => 0];
					continue;
				}

				$files++;
				$bytes += $item->getSize();

				if ($files > self::MAX_FILES) {
					throw new CommandException($this->loc('ERROR_TOO_MANY'));
				}

				if ($bytes > self::MAX_BYTES) {
					throw new CommandException($this->loc('ERROR_TOO_LARGE'));
				}

				$entries[] = ['path' => $path, 'directory' => false, 'size' => $item->getSize()];
			}
		} catch (UnexpectedValueException $error) {
			throw new CommandException($this->loc('ERROR_SCAN'), 0, $error);
		}

		return $entries;
	}

	/**
	 * Check Bitrix rights for every copied entry.
	 *
	 * @param list<array{path: string, directory: bool, size: int}> $entries
	 * @throws CommandException
	 * @return void
	 */
	private function checkCopyAccess(string $source, string $destination, array $entries): void
	{
		foreach ($entries as $entry) {
			FileData::assertWriteAllowed($destination . $entry['path']);

			if ($entry['directory']) {
				if (!FileData::can('fm_view_listing', $source . $entry['path'])) {
					throw new CommandException($this->loc(
						'ERROR_RIGHTS_READ_PATH',
						['#PATH#' => $entry['path']]
					));
				}

				if (!FileData::can('fm_create_new_folder', $destination . $entry['path'])) {
					throw new CommandException($this->loc(
						'ERROR_RIGHTS_CREATE_PATH',
						['#PATH#' => $entry['path']]
					));
				}

				continue;
			}

			if (!FileData::can('fm_view_file', $source . $entry['path'])) {
				throw new CommandException($this->loc(
					'ERROR_RIGHTS_READ_PATH',
					['#PATH#' => $entry['path']]
				));
			}

			if (!FileData::can('fm_create_new_file', $destination . $entry['path'])) {
				throw new CommandException($this->loc(
					'ERROR_RIGHTS_CREATE_PATH',
					['#PATH#' => $entry['path']]
				));
			}
		}
	}
}
