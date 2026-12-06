<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use WD\AI\Command\CommandException;
use WD\AI\Localization\Loc;

/**
 * Path resolution and Bitrix file access checks inside the document root.
 */
final class FileData
{
	/**
	 * Core files that must never be changed, even by an administrator.
	 *
	 * @var list<string>
	 */
	private const WRITE_PROTECTED = [
		'/.env',
		'/.htaccess',
		'/404.php',
		'/urlrewrite.php',
		'/bitrix/.settings.php',
		'/bitrix/.settings_extra.php',
		'/bitrix/license_key.php',
		'/bitrix/php_interface/after_connect.php',
		'/bitrix/php_interface/after_connect_d7.php',
		'/bitrix/php_interface/dbconn.php',
		'/local/.settings.php',
		'/local/.settings_extra.php',
		'/local/php_interface/after_connect.php',
		'/local/php_interface/after_connect_d7.php',
		'/local/php_interface/dbconn.php',
	];

	/**
	 * Files that must not be read by file commands.
	 *
	 * Read protection follows write protection, except for files that contain
	 * no secrets and are safe to inspect.
	 *
	 * @var list<string>
	 */
	private const READ_ALLOWED = [
		'/bitrix/php_interface/after_connect.php',
		'/bitrix/php_interface/after_connect_d7.php',
		'/local/php_interface/after_connect.php',
		'/local/php_interface/after_connect_d7.php',
		'/urlrewrite.php',
	];

	private function __construct()
	{
	}

	/**
	 * Get the document root.
	 */
	public static function documentRoot(): string
	{
		$root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));

		if ($root === false) {
			throw new CommandException((string)Loc::getMessage('ERROR_ROOT', class: static::class));
		}

		return $root;
	}

	/**
	 * Resolve an existing path and ensure it is inside the document root.
	 *
	 * @throws CommandException
	 */
	public static function resolveExisting(string $path): string
	{
		$candidate = self::candidate($path);
		$real = realpath($candidate);

		if ($real === false) {
			throw new CommandException((string)Loc::getMessage(
				'ERROR_PATH_NOT_FOUND',
				['#PATH#' => $path],
				class: static::class
			));
		}

		self::assertInsideRoot($real);

		return $real;
	}

	/**
	 * Resolve a path that may not exist yet.
	 *
	 * @throws CommandException
	 */
	public static function resolveTarget(string $path): string
	{
		$candidate = self::candidate($path);
		$base = basename($candidate);

		if ($base === '' || $base === '.' || $base === '..') {
			throw new CommandException((string)Loc::getMessage('ERROR_INVALID_PATH', class: static::class));
		}

		$parent = realpath(dirname($candidate));

		if ($parent === false) {
			throw new CommandException((string)Loc::getMessage(
				'ERROR_DIRECTORY_NOT_FOUND',
				['#PATH#' => $path],
				class: static::class
			));
		}

		self::assertInsideRoot($parent);

		return $parent . DIRECTORY_SEPARATOR . $base;
	}

	/**
	 * Convert an absolute path to a path relative to the document root.
	 */
	public static function relative(string $absolute): string
	{
		$root = self::documentRoot();

		if ($absolute === $root) {
			return '/';
		}

		self::assertInsideRoot($absolute);

		return '/' . ltrim(substr($absolute, strlen($root)), '/');
	}

	/**
	 * Ensure a core file is not changed.
	 *
	 * @throws CommandException
	 */
	public static function assertWriteAllowed(string $absolute): void
	{
		$path = self::relative($absolute);

		if (self::isWriteProtectedPath($path)) {
			throw new CommandException((string)Loc::getMessage(
				'ERROR_WRITE_PROTECTED',
				['#PATH#' => $path],
				class: static::class
			));
		}
	}

	/**
	 * Ensure a file is not read by file commands.
	 *
	 * @throws CommandException
	 */
	public static function assertReadAllowed(string $absolute): void
	{
		$path = self::relative($absolute);

		if (self::isReadDeniedPath($path)) {
			throw new CommandException((string)Loc::getMessage(
				'ERROR_READ_DENIED',
				['#PATH#' => $path],
				class: static::class
			));
		}
	}

	/**
	 * Check a file is among the read-denied paths.
	 */
	public static function isReadDenied(string $absolute): bool
	{
		return self::isReadDeniedPath(self::relative($absolute));
	}

	/**
	 * Check the path is write-protected.
	 */
	private static function isWriteProtectedPath(string $path): bool
	{
		$normalized = self::normalizePath($path);

		if (self::isInitPhpPath($normalized)) {
			return true;
		}

		foreach (self::WRITE_PROTECTED as $protected) {
			if (self::normalizePath($protected) === $normalized) {
				return true;
			}
		}

		$basename = basename($normalized);

		if ($basename === '.htaccess') {
			return true;
		}

		return in_array($basename, ['.settings.php', '.settings_extra.php'], true);
	}

	/**
	 * Check the path must not be read by generic file commands.
	 */
	private static function isReadDeniedPath(string $path): bool
	{
		if (!self::isWriteProtectedPath($path)) {
			return false;
		}

		$normalized = self::normalizePath($path);

		if (self::isInitPhpPath($normalized)) {
			return false;
		}

		foreach (self::READ_ALLOWED as $allowed) {
			if (self::normalizePath($allowed) === $normalized) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Check the path is an init.php loaded by the Bitrix prolog.
	 */
	private static function isInitPhpPath(string $normalized): bool
	{
		$paths = [
			'/bitrix/init.php',
			'/bitrix/php_interface/init.php',
			'/local/init.php',
			'/local/php_interface/init.php',
		];

		if (in_array($normalized, $paths, true)) {
			return true;
		}

		return preg_match(
			'#^/(?:local|bitrix)/php_interface/[^/]+/init\.php$#',
			$normalized
		) === 1;
	}

	/**
	 * Normalize a path for case-insensitive comparisons.
	 */
	private static function normalizePath(string $path): string
	{
		return strtolower(str_replace('\\', '/', $path));
	}

	/**
	 * Check a directory contains protected files in its subtree.
	 */
	public static function containsProtected(string $absolute): bool
	{
		$relative = self::relative($absolute);

		if ($relative === '/') {
			return true;
		}

		$prefix = rtrim($relative, '/') . '/';

		foreach (self::WRITE_PROTECTED as $path) {
			if (str_starts_with($path, $prefix)) {
				return true;
			}
		}

		return preg_match(
			'#^/(?:local|bitrix)(?:/php_interface(?:/[^/]+)?)?/$#',
			$prefix
		) === 1;
	}

	/**
	 * Check a Bitrix file operation for the current user.
	 */
	public static function can(string $operation, string $absolute): bool
	{
		/** @var \CUser|null $USER */
		global $USER;

		if (!($USER instanceof \CUser)) {
			return false;
		}

		return $USER->CanDoFileOperation(
			$operation,
			[self::siteId(), self::relative($absolute)]
		);
	}

	/**
	 * Check the input path is a symbolic link.
	 */
	public static function isSymlink(string $path): bool
	{
		return is_link(self::candidate($path));
	}

	/**
	 * Get the current site ID for the file rights check.
	 */
	public static function siteId(): string|false
	{
		$siteId = defined('SITE_ID') ? (string)constant('SITE_ID') : '';

		return $siteId !== '' ? $siteId : false;
	}

	/**
	 * Detect the highlight language for a file path.
	 *
	 * An explicit language takes priority when it has a safe form.
	 */
	public static function detectLanguage(string $path, mixed $language = null): string
	{
		if (is_string($language)) {
			$explicit = strtolower(trim($language));

			if (preg_match('#^[a-z0-9_+-]+$#', $explicit) === 1) {
				return $explicit;
			}
		}

		$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

		return match ($extension) {
			'bash', 'sh' => 'bash',
			'css', 'scss', 'sass' => 'css',
			'htm', 'html', 'svg', 'xml' => 'xml',
			'ini' => 'ini',
			'js', 'cjs', 'mjs' => 'javascript',
			'json' => 'json',
			'php', 'phtml' => 'php',
			'py' => 'python',
			'sql' => 'sql',
			'ts', 'tsx' => 'typescript',
			'yml', 'yaml' => 'yaml',
			default => 'text',
		};
	}

	/**
	 * Build an absolute candidate path without resolving it.
	 */
	private static function candidate(string $path): string
	{
		$root = self::documentRoot();
		$path = trim(str_replace('\\', '/', $path));

		if (str_contains($path, "\0")) {
			throw new CommandException((string)Loc::getMessage('ERROR_INVALID_PATH', class: static::class));
		}

		if ($path === '' || $path === '/') {
			return $root;
		}

		if (str_starts_with($path, $root)) {
			return $path;
		}

		return $root . '/' . ltrim($path, '/');
	}

	/**
	 * Ensure the path is inside the document root.
	 */
	private static function assertInsideRoot(string $path): void
	{
		$root = self::documentRoot();

		if ($path !== $root && !str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
			throw new CommandException((string)Loc::getMessage('ERROR_OUTSIDE_ROOT', class: static::class));
		}
	}
}
