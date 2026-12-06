<?php

declare(strict_types=1);

namespace WD\AI\Http\Handler;

use ZipArchive;

use WD\AI\Localization\Loc;
use WD\AI\Http\Exception\HttpException;
use WD\AI\Http\MarkupText;
use WD\AI\Http\Response;

/**
 * Shared ZIP/XML helpers for office documents.
 */
abstract class AbstractOfficeHandler implements HandlerInterface
{
	protected const MAX_ENTRIES = 200;

	protected const MAX_ENTRY_BYTES = 10 * 1024 * 1024;

	protected const MAX_TOTAL_BYTES = 50 * 1024 * 1024;

	/**
	 * Open the document archive from the response body.
	 *
	 * @param Response $response
	 * @param callable(ZipArchive): string $callback
	 * @throws HttpException
	 * @return string
	 */
	protected function withArchive(Response $response, callable $callback): string
	{
		if (!class_exists(ZipArchive::class)) {
			throw new HttpException((string)Loc::getMessage('ZIP_MISSING', class: static::class));
		}

		$filename = tempnam(sys_get_temp_dir(), 'wd_ai_http_');

		if ($filename === false) {
			throw new HttpException((string)Loc::getMessage('TEMP_CREATE_FAILED', class: static::class));
		}

		try {
			if (file_put_contents($filename, $response->body) === false) {
				throw new HttpException((string)Loc::getMessage('TEMP_SAVE_FAILED', class: static::class));
			}

			$archive = new ZipArchive();
			$result = $archive->open($filename);

			if ($result !== true) {
				throw new HttpException((string)Loc::getMessage('ARCHIVE_OPEN_FAILED', class: static::class));
			}

			try {
				$this->checkArchive($archive);

				return $callback($archive);
			} finally {
				$archive->close();
			}
		} finally {
			if (is_file($filename)) {
				unlink($filename);
			}
		}
	}

	/**
	 * Reject archive bombs before reading entries.
	 *
	 * @throws HttpException
	 * @return void
	 */
	private function checkArchive(ZipArchive $archive): void
	{
		$count = $archive->numFiles;

		if ($count > self::MAX_ENTRIES) {
			throw new HttpException((string)Loc::getMessage('TOO_MANY_ENTRIES', class: static::class));
		}

		$total = 0;

		for ($i = 0; $i < $count; $i++) {
			$stat = $archive->statIndex($i);

			if (is_array($stat)) {
				$total += $stat['size'];
			}
		}

		if ($total > self::MAX_TOTAL_BYTES) {
			throw new HttpException((string)Loc::getMessage('TOO_LARGE_TOTAL', class: static::class));
		}
	}

	/**
	 * Read one archive entry.
	 *
	 * @throws HttpException
	 * @return string
	 */
	protected function readEntry(ZipArchive $archive, string $name): string
	{
		$stat = $archive->statName($name);

		if (!is_array($stat)) {
			throw new HttpException((string)Loc::getMessage(
				'ENTRY_MISSING',
				['#NAME#' => $name],
				class: static::class
			));
		}

		if ($stat['size'] > self::MAX_ENTRY_BYTES) {
			throw new HttpException((string)Loc::getMessage(
				'ENTRY_TOO_LARGE',
				['#NAME#' => $name],
				class: static::class
			));
		}

		$content = $archive->getFromName($name, self::MAX_ENTRY_BYTES);

		if (!is_string($content)) {
			throw new HttpException((string)Loc::getMessage(
				'ENTRY_READ_FAILED',
				['#NAME#' => $name],
				class: static::class
			));
		}

		return $content;
	}

	/**
	 * List archive entries matching a regular expression.
	 *
	 * @return list<string>
	 */
	protected function findEntries(ZipArchive $archive, string $pattern): array
	{
		$result = [];

		for ($i = 0; $i < $archive->numFiles; $i++) {
			$name = $archive->getNameIndex($i);

			if (is_string($name) && preg_match($pattern, $name) === 1) {
				$result[] = $name;
			}
		}

		sort($result, SORT_NATURAL);

		return $result;
	}

	/**
	 * Convert XML markup into plain text with structural replacements.
	 *
	 * @param string $xml
	 * @param array<string, string> $replacements
	 * @return string
	 */
	protected function render(string $xml, array $replacements): string
	{
		foreach ($replacements as $pattern => $replacement) {
			$xml = preg_replace($pattern, $replacement, $xml) ?? $xml;
		}

		return MarkupText::normalize(html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}
}
