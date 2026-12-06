<?php

declare(strict_types=1);

namespace WD\AI\Support;

use Bitrix\Main\Loader as BxLoader;

class File
{
	/**
	 * Get document root
	 * @return string
	 */
	public static function documentRoot(): string
	{
		$root = BxLoader::getDocumentRoot();

		if (mb_strlen($root) > 1) {
			$root = rtrim($root, '/\\');
		}

		return $root;
	}

	/**
	 * Convert absolute filename to relative (from site root)
	 * @return string
	 */
	public static function getRelativeFilename(string $path): string
	{
		return mb_substr($path, mb_strlen(static::documentRoot()));
	}

	/**
	 * Recursively finds all files in the given directory matching one of the given extensions
	 * @param string $directory Absolute directory path
	 * @param string|string[]|null $exts
	 * @return string[] List of matched file paths
	 */
	public static function findFiles(
		string $directory,
		string|array|null $exts = null,
		bool $recursive = true
	): array {
		if (!is_dir($directory) || !is_readable($directory)) {
			return [];
		}

		$files = [];
		$filter = is_array($exts) || is_string($exts);
		$exts = $filter ? array_map('strtolower', (array) $exts) : [];

		if ($recursive) {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
			);
		} else {
			$iterator = new \DirectoryIterator($directory);
		}

		foreach ($iterator as $fileInfo) {
			if (!$fileInfo->isFile()) {
				continue;
			}

			$ext = strtolower($fileInfo->getExtension());
			if ($filter && !in_array($ext, $exts, true)) {
				continue;
			}

			$files[] = $fileInfo->getPathname();
		}

		sort($files);

		return $files;
	}
}
