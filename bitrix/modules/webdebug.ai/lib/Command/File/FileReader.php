<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Localization\Loc;

/**
 * Reads text files and line ranges with access checks.
 */
final class FileReader
{
	private const SAMPLE_SIZE = 8192;

	private function __construct()
	{
	}

	/**
	 * Read a whole file or a line range.
	 *
	 * @param int $from First line, 1-based; 0 means from the start.
	 * @param int $to Last line, inclusive; 0 means to the end.
	 * @throws CommandAccessDeniedException
	 * @throws CommandException
	 * @return array{CONTENT: string|null, BINARY: bool, PATH: string, RETURNED: int, SIZE: int, TRUNCATED: bool}
	 */
	public static function read(string $path, int $from, int $to, int $maxSize): array
	{
		$maxSize = max(1, $maxSize);
		$absolute = FileData::resolveExisting($path);

		if (!is_file($absolute)) {
			throw new CommandException(self::loc('ERROR_NOT_FILE'));
		}

		FileData::assertReadAllowed($absolute);

		if (!FileData::can('fm_view_file', $absolute)) {
			throw new CommandAccessDeniedException(self::loc('ERROR_RIGHTS'));
		}

		if (!is_readable($absolute)) {
			throw new CommandException(self::loc('ERROR_READABLE'));
		}

		$size = (int)filesize($absolute);
		$handle = fopen($absolute, 'rb');

		if ($handle === false) {
			throw new CommandException(self::loc('ERROR_OPEN'));
		}

		$sample = (string)fread($handle, self::SAMPLE_SIZE);
		$isBinary = str_contains($sample, "\0");
		rewind($handle);
		$result = [
			'BINARY' => $isBinary,
			'CONTENT' => null,
			'PATH' => FileData::relative($absolute),
			'RETURNED' => 0,
			'SIZE' => $size,
			'TRUNCATED' => false,
		];

		if (!$isBinary) {
			if ($from > 0) {
				[$content, $returned, $truncated] = self::readLines(
					$handle,
					$from,
					$to,
					$maxSize
				);
			} else {
				$content = (string)fread($handle, $maxSize);
				$returned = substr_count($content, "\n");
				$truncated = $size > $maxSize;
			}

			$result['CONTENT'] = $content;
			$result['RETURNED'] = $returned;
			$result['TRUNCATED'] = $truncated;
		}

		fclose($handle);

		return $result;
	}

	/**
	 * @param resource $handle
	 * @return array{0: string, 1: int, 2: bool}
	 */
	private static function readLines($handle, int $from, int $to, int $maxSize): array
	{
		$content = '';
		$returned = 0;
		$line = 0;

		while (($row = fgets($handle)) !== false) {
			$line++;

			if ($line < $from) {
				continue;
			}

			if ($to > 0 && $line > $to) {
				break;
			}

			if (strlen($content) + strlen($row) > $maxSize) {
				return [$content, $returned, true];
			}

			$content .= $row;
			$returned++;
		}

		return [$content, $returned, false];
	}

	private static function loc(string $key): string
	{
		return (string)Loc::getMessage($key, class: self::class);
	}
}
