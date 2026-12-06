<?php

declare(strict_types=1);

namespace WD\AI\Storage;

use InvalidArgumentException;

use WD\AI\Setting\OptionRegistry;
use WD\AI\Setting\Options;

/**
 * Shared external storage root for revisions and temporary files.
 */
final class ExternalStorage
{
	private const MARKER = '.webdebug-ai-storage';

	private const REVISIONS = 'revisions';

	private const TEMP = 'tmp';

	/** @var array<string, string> */
	private array $validatedRoots = [];

	public function __construct(
		private readonly Options $options,
		private readonly ?string $explicitRoot = null,
	) {
	}

	/**
	 * Get the configured storage root.
	 */
	public function getConfiguredRoot(): string
	{
		if ($this->explicitRoot !== null) {
			return trim($this->explicitRoot);
		}

		return trim((string)$this->options->getGlobal(OptionRegistry::STORAGE_PATH, ''));
	}

	/**
	 * Validate a storage path and create the service directories when needed.
	 *
	 * @throws InvalidArgumentException
	 */
	public function assertValidPath(string $path): void
	{
		$this->resolveRoot($path);
	}

	/**
	 * Get the revision storage directory.
	 *
	 * @throws InvalidArgumentException
	 */
	public function getRevisionsPath(): string
	{
		return $this->resolveSubdirectory(self::REVISIONS);
	}

	/**
	 * Get the revision directory for an explicit storage root.
	 *
	 * @throws InvalidArgumentException
	 */
	public function getRevisionsPathFor(string $root): string
	{
		return $this->resolveSubdirectory(self::REVISIONS, $root);
	}

	/**
	 * Get the temporary file storage directory.
	 *
	 * @throws InvalidArgumentException
	 */
	public function getTempPath(): string
	{
		return $this->resolveSubdirectory(self::TEMP);
	}

	/**
	 * Check whether a path is inside the document root.
	 */
	public function isInsideDocumentRoot(string $path): bool
	{
		$root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
		$real = realpath($path);

		if ($root === false || $real === false) {
			return false;
		}

		return $real === $root || str_starts_with($real, $root . DIRECTORY_SEPARATOR);
	}

	/**
	 * @throws InvalidArgumentException
	 */
	private function resolveSubdirectory(string $name, ?string $root = null): string
	{
		$root = $this->resolveRoot($root);
		$path = $root . DIRECTORY_SEPARATOR . $name;

		if (!is_dir($path) && !mkdir($path, 0700) && !is_dir($path)) {
			throw new InvalidArgumentException('Cannot create the storage subdirectory.');
		}

		$real = realpath($path);

		if ($real === false || !is_dir($real) || !is_writable($real)) {
			throw new InvalidArgumentException('Storage subdirectory is not writable.');
		}

		return $real;
	}

	/**
	 * @throws InvalidArgumentException
	 */
	private function resolveRoot(?string $path = null): string
	{
		$path = trim($path ?? $this->getConfiguredRoot());

		if ($path === '') {
			throw new InvalidArgumentException('Storage path is not configured.');
		}

		if (isset($this->validatedRoots[$path])) {
			return $this->validatedRoots[$path];
		}

		if (!$this->isAbsolutePath($path)) {
			throw new InvalidArgumentException('Storage path must be absolute.');
		}

		if (is_link($path)) {
			throw new InvalidArgumentException('Storage path must not be a symbolic link.');
		}

		if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
			throw new InvalidArgumentException('Cannot create the storage directory.');
		}

		$root = realpath($path);

		if ($root === false || !is_dir($root)) {
			throw new InvalidArgumentException('Storage directory does not exist.');
		}

		if (!is_writable($root)) {
			throw new InvalidArgumentException('Storage directory is not writable.');
		}

		if ($this->isInsideDocumentRoot($root)) {
			throw new InvalidArgumentException(
				'Storage directory must be outside the document root.'
			);
		}

		$marker = $root . DIRECTORY_SEPARATOR . self::MARKER;

		if (!is_file($marker)) {
			$entries = scandir($root);

			if ($entries === false) {
				throw new InvalidArgumentException('Storage directory cannot be read.');
			}

			$entries = array_values(array_diff($entries, ['.', '..']));

			if ($entries !== []) {
				throw new InvalidArgumentException(
					'Storage directory must be empty or contain the marker file.'
				);
			}

			if (file_put_contents($marker, "webdebug.ai storage\n", LOCK_EX) === false) {
				throw new InvalidArgumentException('Cannot create the storage marker file.');
			}

			file_put_contents(
				$root . DIRECTORY_SEPARATOR . '.htaccess',
				"<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
					. "<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
				LOCK_EX
			);
			file_put_contents($root . DIRECTORY_SEPARATOR . 'index.html', '', LOCK_EX);
		}

		return $this->validatedRoots[$path] = $root;
	}

	private function isAbsolutePath(string $path): bool
	{
		return str_starts_with($path, '/')
			|| preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1;
	}
}
