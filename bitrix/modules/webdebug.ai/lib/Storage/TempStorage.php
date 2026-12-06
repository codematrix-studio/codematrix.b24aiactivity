<?php

declare(strict_types=1);

namespace WD\AI\Storage;

use InvalidArgumentException;

/**
 * Named temporary files inside the shared external storage.
 */
final class TempStorage
{
	public const MAX_CONTENT_SIZE = 1_048_576;

	private const NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/D';

	public function __construct(
		private readonly ExternalStorage $storage,
	) {
	}

	/**
	 * Create or replace a temporary file.
	 *
	 * @throws InvalidArgumentException
	 * @return array{NAME: string, PATH: string, EXISTS: bool, SIZE: int}
	 */
	public function write(string $name, string $content): array
	{
		$this->assertName($name);

		if (strlen($content) > self::MAX_CONTENT_SIZE) {
			throw new InvalidArgumentException('Temporary file content is too large.');
		}

		$this->assertOutsideDocumentRoot();
		$path = $this->path($name);

		if (is_link($path)) {
			throw new InvalidArgumentException('Temporary file must not be a symbolic link.');
		}

		$temporary = dirname($path) . DIRECTORY_SEPARATOR . '.tmp-' . bin2hex(random_bytes(8));

		try {
			if (file_put_contents($temporary, $content, LOCK_EX) === false) {
				throw new InvalidArgumentException('Cannot write the temporary file.');
			}

			if (!rename($temporary, $path)) {
				throw new InvalidArgumentException('Cannot replace the temporary file.');
			}
		} finally {
			if (is_file($temporary)) {
				unlink($temporary);
			}
		}

		chmod($path, 0640);

		return [
			'NAME' => $name,
			'PATH' => $path,
			'EXISTS' => true,
			'SIZE' => (int)filesize($path),
		];
	}

	/**
	 * Resolve an existing temporary file.
	 *
	 * @throws InvalidArgumentException
	 * @return string
	 */
	public function resolveExisting(string $name): string
	{
		$this->assertName($name);
		$this->assertOutsideDocumentRoot();
		$root = $this->storage->getTempPath();
		$path = $root . DIRECTORY_SEPARATOR . $name;

		if (is_link($path)) {
			throw new InvalidArgumentException('Temporary file must not be a symbolic link.');
		}

		$real = realpath($path);

		if (
			$real === false
			|| !is_file($real)
			|| !str_starts_with($real, $root . DIRECTORY_SEPARATOR)
		) {
			throw new InvalidArgumentException('Temporary file was not found.');
		}

		return $real;
	}

	/**
	 * Delete a temporary file. A missing file is not an error.
	 *
	 * @throws InvalidArgumentException
	 * @return array{NAME: string, PATH: string, EXISTS: bool, SIZE: int}
	 */
	public function delete(string $name): array
	{
		$this->assertName($name);
		$path = $this->path($name);

		if (is_link($path)) {
			throw new InvalidArgumentException('Temporary file must not be a symbolic link.');
		}

		$exists = is_file($path);

		if ($exists && !unlink($path)) {
			throw new InvalidArgumentException('Cannot delete the temporary file.');
		}

		return [
			'NAME' => $name,
			'PATH' => $path,
			'EXISTS' => false,
			'SIZE' => 0,
		];
	}

	/**
	 * @throws InvalidArgumentException
	 */
	private function assertOutsideDocumentRoot(): void
	{
		if ($this->storage->isInsideDocumentRoot($this->storage->getTempPath())) {
			throw new InvalidArgumentException(
				'Temporary file storage must be outside the document root.'
			);
		}
	}

	/**
	 * @throws InvalidArgumentException
	 */
	private function path(string $name): string
	{
		return $this->storage->getTempPath() . DIRECTORY_SEPARATOR . $name;
	}

	/**
	 * @throws InvalidArgumentException
	 */
	private function assertName(string $name): void
	{
		if (preg_match(self::NAME_PATTERN, $name) !== 1) {
			throw new InvalidArgumentException('Invalid temporary file name.');
		}
	}
}
