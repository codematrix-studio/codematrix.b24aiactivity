<?php

declare(strict_types=1);

namespace WD\AI\Change;

use FilesystemIterator;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

use WD\AI\Setting\Options;
use WD\AI\Storage\ExternalStorage;

/**
 * Content-addressed storage of file snapshots.
 *
 * Only content is stored on disk. The journal keeps hashes, sizes and paths.
 */
final class RevisionStorage
{
	public const MAX_CONTENT_SIZE = 2_097_152;

	private readonly ExternalStorage $storage;

	public function __construct(
		Options $options,
		?string $explicitRoot = null,
	) {
		$this->storage = new ExternalStorage($options, $explicitRoot);
	}

	/**
	 * Get the configured storage root.
	 * @return string
	 */
	public function getConfiguredRoot(): string
	{
		return $this->storage->getConfiguredRoot();
	}

	/**
	 * Validate a storage path and create the marker file when needed.
	 *
	 * @throws InvalidArgumentException
	 * @return void
	 */
	public function assertValidPath(string $path): void
	{
		$this->storage->assertValidPath($path);
	}

	/**
	 * Store file contents and return their metadata.
	 *
	 * @return array{binary: bool, error: string, hash: string, size: int, stored: bool}
	 */
	public function store(string $content): array
	{
		$hash = hash('sha256', $content);
		$size = strlen($content);
		$binary = str_contains($content, "\0");

		if ($binary || $size > self::MAX_CONTENT_SIZE) {
			return [
				'binary' => $binary,
				'error' => '',
				'hash' => $hash,
				'size' => $size,
				'stored' => false,
			];
		}

		try {
			$root = $this->storage->getRevisionsPath();
			$target = $this->objectPath($root, $hash);
			$directory = dirname($target);

			if (!$this->isStoredObject($target, $hash, $size)) {
				$this->writeObject($directory, $target, $content);
			}

			return [
				'binary' => false,
				'error' => '',
				'hash' => $hash,
				'size' => $size,
				'stored' => true,
			];
		} catch (Throwable $error) {
			return [
				'binary' => false,
				'error' => $error->getMessage(),
				'hash' => $hash,
				'size' => $size,
				'stored' => false,
			];
		}
	}

	/**
	 * Get the total size of stored revision files.
	 *
	 * @return int
	 */
	public function getSize(): int
	{
		try {
			$real = $this->storage->getRevisionsPath();
		} catch (Throwable) {
			return 0;
		}

		$size = 0;

		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
				RecursiveIteratorIterator::LEAVES_ONLY
			);

			foreach ($iterator as $file) {
				if ($file->isFile()) {
					$size += (int)$file->getSize();
				}
			}
		} catch (Throwable) {
			return $size;
		}

		return $size;
	}

	/**
	 * Read a stored revision by hash.
	 *
	 * @throws InvalidArgumentException
	 * @return string
	 */
	public function read(string $root, string $hash): string
	{
		$root = trim($root);
		$hash = strtolower(trim($hash));

		if ($root === '' || preg_match('/^[a-f0-9]{64}$/', $hash) !== 1) {
			throw new InvalidArgumentException('Invalid file revision reference.');
		}

		try {
			$real = $this->storage->getRevisionsPathFor($root);
		} catch (InvalidArgumentException) {
			throw new InvalidArgumentException('File revision storage is not available.');
		}

		$target = $this->objectPath($real, $hash);

		if (!is_file($target)) {
			throw new InvalidArgumentException('File revision content is not found.');
		}

		$content = file_get_contents($target);

		if ($content === false || strlen($content) > self::MAX_CONTENT_SIZE) {
			throw new InvalidArgumentException('File revision content cannot be read.');
		}

		if (hash('sha256', $content) !== $hash) {
			throw new InvalidArgumentException('File revision content is corrupted.');
		}

		return $content;
	}

	private function objectPath(string $root, string $hash): string
	{
		return $root
			. DIRECTORY_SEPARATOR . 'objects'
			. DIRECTORY_SEPARATOR . substr($hash, 0, 2)
			. DIRECTORY_SEPARATOR . substr($hash, 2, 2)
			. DIRECTORY_SEPARATOR . $hash;
	}

	private function isStoredObject(string $target, string $hash, int $size): bool
	{
		return is_file($target)
			&& filesize($target) === $size
			&& hash_file('sha256', $target) === $hash;
	}

	private function writeObject(string $directory, string $target, string $content): void
	{
		if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
			throw new InvalidArgumentException('Cannot create the revision storage directory.');
		}

		$temporary = $directory . DIRECTORY_SEPARATOR . '.tmp-' . bin2hex(random_bytes(8));

		try {
			if (file_put_contents($temporary, $content, LOCK_EX) === false) {
				throw new InvalidArgumentException('Cannot write a file revision.');
			}

			chmod($temporary, 0600);

			if (!rename($temporary, $target)) {
				throw new InvalidArgumentException('Cannot publish a file revision.');
			}
		} finally {
			if (is_file($temporary)) {
				unlink($temporary);
			}
		}
	}
}
