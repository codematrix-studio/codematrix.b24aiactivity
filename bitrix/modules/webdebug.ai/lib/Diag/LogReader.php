<?php

declare(strict_types=1);

namespace WD\AI\Diag;

use Bitrix\Main\Application as BxApplication;
use Bitrix\Main\Config\Configuration as BxConfiguration;

/**
 * Reads configured log files, including files outside DOCUMENT_ROOT.
 *
 * Paths are never supplied by the command caller: they come from
 * exception_handling.log.settings.file or the LOG_FILENAME constant.
 */
final class LogReader
{
	public const MAX_BYTES = 2_097_152;

	public const MAX_LINES = 1000;

	/**
	 * Get the log file configured in .settings.php.
	 * @return string|null
	 */
	public function settingsPath(): ?string
	{
		$config = BxConfiguration::getValue('exception_handling');

		if (!is_array($config)) {
			return null;
		}

		$log = $config['log'] ?? null;

		if (!is_array($log)) {
			return null;
		}

		if (!empty($log['class_name'])) {
			return null;
		}

		$settings = $log['settings'] ?? null;

		if (!is_array($settings) || !is_string($settings['file'] ?? null)) {
			return null;
		}

		return $this->resolvePath($settings['file']);
	}

	/**
	 * Get the log file from the LOG_FILENAME constant.
	 * @return string|null
	 */
	public function mainPath(): ?string
	{
		if (!defined('LOG_FILENAME') || !is_string(LOG_FILENAME)) {
			return null;
		}

		return $this->resolvePath(LOG_FILENAME);
	}

	/**
	 * Read the last lines of a configured log file.
	 *
	 * @return array{
	 *     path: string,
	 *     exists: bool,
	 *     readable: bool,
	 *     size: int,
	 *     mtime: string|null,
	 *     truncated: bool,
	 *     lines: list<string>
	 * }
	 */
	public function read(string $path, int $lines = 200, bool $stripTrace = false): array
	{
		$result = [
			'exists' => is_file($path),
			'lines' => [],
			'mtime' => null,
			'path' => $path,
			'readable' => false,
			'size' => 0,
			'truncated' => false,
		];

		if (!$result['exists']) {
			return $result;
		}

		$size = filesize($path);
		$mtime = filemtime($path);

		$result['size'] = $size === false ? 0 : (int)$size;
		$result['mtime'] = $mtime === false ? null : date('c', $mtime);

		if (!is_readable($path)) {
			return $result;
		}

		$result['readable'] = true;
		$start = max(0, $result['size'] - self::MAX_BYTES);
		$handle = fopen($path, 'rb');

		if ($handle === false) {
			$result['readable'] = false;
			return $result;
		}

		try {
			if ($start > 0) {
				fseek($handle, $start);
			}

			$content = stream_get_contents($handle, self::MAX_BYTES);
		} finally {
			fclose($handle);
		}

		$content = is_string($content) ? $content : '';
		$truncatedByBytes = $start > 0;

		if ($truncatedByBytes) {
			$newline = strpos($content, "\n");

			if ($newline !== false) {
				$content = substr($content, $newline + 1);
			}
		}

		$items = preg_split('/\r\n|\r|\n/', $content) ?: [];

		if ($items !== [] && end($items) === '') {
			array_pop($items);
		}

		$limit = max(1, min($lines, self::MAX_LINES));
		$result['truncated'] = $truncatedByBytes || count($items) > $limit;
		$result['lines'] = array_slice($items, -$limit);

		if ($stripTrace) {
			$result['lines'] = $this->stripTrace($result['lines']);
		}

		return $result;
	}

	/**
	 * Remove stack trace frames while keeping the error header and message.
	 *
	 * @param list<string> $lines
	 * @return list<string>
	 */
	private function stripTrace(array $lines): array
	{
		$result = [];
		$inTrace = false;

		foreach ($lines as $line) {
			if (preg_match('/^\s*#\d+:/', $line) === 1) {
				$inTrace = true;
				continue;
			}

			if ($inTrace && preg_match('/^\s/', $line) === 1) {
				continue;
			}

			$inTrace = false;
			$result[] = $line;
		}

		return $result;
	}

	private function resolvePath(string $path): ?string
	{
		$path = trim(str_replace('\\', '/', $path));

		if ($path === '') {
			return null;
		}

		if (!str_starts_with($path, '/') && preg_match('#^[a-z]:/#i', $path) !== 1) {
			$path = rtrim((string)BxApplication::getDocumentRoot(), '/') . '/' . $path;
		}

		return $path;
	}
}
