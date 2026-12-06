<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use DirectoryIterator;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'file:grep')]
final class FileGrep extends AbstractCommand
{
	private const DEFAULT_EXTENSIONS = [
		'css', 'env', 'html', 'ini', 'js', 'json', 'md', 'php', 'scss',
		'sql', 'ts', 'txt', 'vue', 'xml', 'yaml', 'yml',
	];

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
					'default' => '/',
					'description' => $this->loc('PARAM_PATH'),
					'type' => 'string',
				],
				'query' => [
					'description' => $this->loc('PARAM_QUERY'),
					'minLength' => 1,
					'type' => 'string',
				],
				'patterns' => [
					'description' => $this->loc('PARAM_PATTERNS'),
					'items' => ['minLength' => 1, 'type' => 'string'],
					'type' => 'array',
				],
				'paths' => [
					'description' => $this->loc('PARAM_PATHS'),
					'items' => ['minLength' => 1, 'type' => 'string'],
					'type' => 'array',
				],
				'exclude' => [
					'description' => $this->loc('PARAM_EXCLUDE'),
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'include' => [
					'description' => $this->loc('PARAM_INCLUDE'),
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'context' => [
					'default' => 0,
					'description' => $this->loc('PARAM_CONTEXT'),
					'maximum' => 20,
					'minimum' => 0,
					'type' => 'integer',
				],
				'count_only' => [
					'default' => false,
					'description' => $this->loc('PARAM_COUNT_ONLY'),
					'type' => 'boolean',
				],
				'files_only' => [
					'default' => false,
					'description' => $this->loc('PARAM_FILES_ONLY'),
					'type' => 'boolean',
				],
				'extensions' => [
					'description' => $this->loc('PARAM_EXTENSIONS'),
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'depth' => [
					'default' => 10,
					'description' => $this->loc('PARAM_DEPTH'),
					'maximum' => 30,
					'minimum' => 0,
					'type' => 'integer',
				],
				'limit' => [
					'default' => 100,
					'description' => $this->loc('PARAM_LIMIT'),
					'maximum' => 500,
					'minimum' => 1,
					'type' => 'integer',
				],
				'offset' => [
					'default' => 0,
					'description' => $this->loc('PARAM_OFFSET'),
					'minimum' => 0,
					'type' => 'integer',
				],
				'max_size' => [
					'default' => 1048576,
					'description' => $this->loc('PARAM_MAX_SIZE'),
					'maximum' => 10485760,
					'minimum' => 1,
					'type' => 'integer',
				],
				'mode' => [
					'default' => 'literal',
					'description' => $this->loc('PARAM_MODE'),
					'enum' => ['literal', 'regex'],
					'type' => 'string',
				],
			],
			'required' => [],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'files' => [
					'items' => [
						'additionalProperties' => true,
						'type' => 'object',
					],
					'type' => 'array',
				],
				'items' => [
					'items' => [
						'additionalProperties' => true,
						'type' => 'object',
					],
					'type' => 'array',
				],
				'offset' => ['type' => 'integer'],
				'skipped' => [
					'additionalProperties' => true,
					'type' => 'object',
				],
				'total' => ['type' => 'integer'],
				'truncated' => ['type' => 'boolean'],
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
			$this->loc('HINT_MODE'),
			$this->loc('HINT_EXTENSIONS'),
			$this->loc('HINT_PATTERNS'),
			$this->loc('HINT_EXCLUDE'),
			$this->loc('HINT_INCLUDE'),
			$this->loc('HINT_CONTEXT'),
			$this->loc('HINT_OFFSET'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['path' => '/local', 'query' => 'bitrix', 'extensions' => ['php'], 'mode' => 'literal', 'limit' => 20];
	}

	protected function doExecute(array $params): array
	{
		$patterns = $this->patterns($params);
		$mode = (string)($params['mode'] ?? 'literal');
		$regexes = [];

		if ($mode === 'regex') {
			foreach ($patterns as $pattern) {
				$regexes[] = $this->compileRegex($pattern);
			}
		}

		$extensions = $this->getExtensions($params['extensions'] ?? null);
		$exclude = $this->stringList($params['exclude'] ?? null);
		$include = $this->stringList($params['include'] ?? null);
		$context = max(0, min((int)($params['context'] ?? 0), 20));
		$depth = max(0, min((int)($params['depth'] ?? 10), 30));
		$limit = max(1, min((int)($params['limit'] ?? 100), 500));
		$offset = max(0, (int)($params['offset'] ?? 0));
		$offsetRemaining = $offset;
		$maxSize = max(1, min((int)($params['max_size'] ?? 1048576), 10485760));
		$countOnly = ($params['count_only'] ?? false) === true;
		$filesOnly = ($params['files_only'] ?? false) === true;
		$paths = $this->paths($params);
		$items = [];
		$files = [];
		$counts = [];
		$skipped = ['binary' => 0, 'denied' => 0, 'too_large' => 0, 'unreadable' => 0];
		$truncated = false;

		foreach ($paths as $path) {
			$absolute = FileData::resolveExisting($path);

			if (is_file($absolute)) {
				$this->scanFile(
					$absolute,
					$patterns,
					$regexes,
					$include,
					$context,
					$limit,
					$maxSize,
					$countOnly,
					$filesOnly,
					$items,
					$files,
					$counts,
					$skipped,
					$truncated,
					$offsetRemaining
				);

				continue;
			}

			if (!is_dir($absolute)) {
				$skipped['unreadable']++;

				continue;
			}

			if (!FileData::can('fm_view_listing', $absolute)) {
				throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS'));
			}

			if (!is_readable($absolute)) {
				throw new CommandException($this->loc('ERROR_READABLE'));
			}

			$this->scanDirectory(
				$absolute,
				0,
				$depth,
				$patterns,
				$regexes,
				$extensions,
				$exclude,
				$include,
				$context,
				$limit,
				$maxSize,
				$countOnly,
				$filesOnly,
				$items,
				$files,
				$counts,
				$skipped,
				$truncated,
				$offsetRemaining
			);

			if ($truncated) {
				break;
			}
		}

		if ($countOnly) {
			$result = [];

			foreach ($counts as $file => $count) {
				$result[] = ['COUNT' => $count, 'PATH' => $file];
			}

			return [
				'files' => $result,
				'skipped' => $skipped,
				'total' => array_sum($counts),
				'truncated' => $truncated,
			];
		}

		if ($filesOnly) {
			return [
				'files' => array_values(array_unique($files)),
				'skipped' => $skipped,
				'truncated' => $truncated,
			];
		}

		return [
			'items' => $this->joinContext($items),
			'offset' => $offset,
			'skipped' => $skipped,
			'truncated' => $truncated,
		];
	}

	/**
	 * Join context lines into one string per match.
	 *
	 * @param list<array<string, mixed>> $items
	 * @return list<array<string, mixed>>
	 */
	private function joinContext(array $items): array
	{
		foreach ($items as &$item) {
			foreach (['BEFORE', 'AFTER'] as $key) {
				if (!is_array($item[$key] ?? null)) {
					continue;
				}

				$item[$key] = implode("\n", array_map(
					static fn(mixed $line): string => (string)$line,
					$item[$key]
				));
			}
		}

		unset($item);

		return $items;
	}

	/**
	 * @param array<string, mixed> $params
	 * @return list<string>
	 */
	private function paths(array $params): array
	{
		$paths = $this->stringList($params['paths'] ?? null);

		if ($paths === []) {
			$path = trim((string)($params['path'] ?? '/'));
			$paths[] = $path === '' ? '/' : $path;
		}

		return $paths;
	}

	/**
	 * @param array<string, mixed> $params
	 * @return list<string>
	 */
	private function patterns(array $params): array
	{
		$patterns = $this->stringList($params['patterns'] ?? null);
		$query = trim((string)($params['query'] ?? ''));

		if ($query !== '') {
			$patterns[] = $query;
		}

		if ($patterns === []) {
			throw new CommandException($this->loc('ERROR_QUERY'));
		}

		return array_values(array_unique($patterns));
	}

	/**
	 * @return list<string>
	 */
	private function stringList(mixed $values): array
	{
		if (!is_array($values)) {
			return [];
		}

		$result = [];

		foreach ($values as $value) {
			if (is_scalar($value) && trim((string)$value) !== '') {
				$result[] = trim((string)$value);
			}
		}

		return $result;
	}

	/**
	 * @param list<string> $patterns
	 * @param list<string> $regexes
	 * @param list<string> $extensions
	 * @param list<string> $exclude
	 * @param list<string> $include
	 * @param list<array<string, mixed>> $items
	 * @param list<string> $files
	 * @param array<string, int> $counts
	 * @param array<string, int> $skipped
	 */
	private function scanDirectory(
		string $absolute,
		int $level,
		int $depth,
		array $patterns,
		array $regexes,
		array $extensions,
		array $exclude,
		array $include,
		int $context,
		int $limit,
		int $maxSize,
		bool $countOnly,
		bool $filesOnly,
		array &$items,
		array &$files,
		array &$counts,
		array &$skipped,
		bool &$truncated,
		int &$offsetRemaining,
	): void {
		if ($truncated) {
			return;
		}

		$iterator = new DirectoryIterator($absolute);

		foreach ($iterator as $item) {
			if ($item->isDot() || $item->isLink()) {
				continue;
			}

			$itemPath = $item->getPathname();
			$relative = FileData::relative($itemPath);

			if ($this->isExcluded($relative, $item->getFilename(), $exclude)) {
				continue;
			}

			if ($item->isDir()) {
				if ($level < $depth && FileData::can('fm_view_listing', $itemPath)) {
					$this->scanDirectory(
						$itemPath,
						$level + 1,
						$depth,
						$patterns,
						$regexes,
						$extensions,
						$exclude,
						$include,
						$context,
						$limit,
						$maxSize,
						$countOnly,
						$filesOnly,
						$items,
						$files,
						$counts,
						$skipped,
						$truncated,
						$offsetRemaining
					);
				}

				continue;
			}

			if ($extensions !== [] && !in_array(strtolower($item->getExtension()), $extensions, true)) {
				continue;
			}

			$this->scanFile(
				$itemPath,
				$patterns,
				$regexes,
				$include,
				$context,
				$limit,
				$maxSize,
				$countOnly,
				$filesOnly,
				$items,
				$files,
				$counts,
				$skipped,
				$truncated,
				$offsetRemaining
			);

			if ($truncated) {
				return;
			}
		}
	}

	/**
	 * @param list<string> $patterns
	 * @param list<string> $regexes
	 * @param list<string> $include
	 * @param list<array<string, mixed>> $items
	 * @param list<string> $files
	 * @param array<string, int> $counts
	 * @param array<string, int> $skipped
	 */
	private function scanFile(
		string $absolute,
		array $patterns,
		array $regexes,
		array $include,
		int $context,
		int $limit,
		int $maxSize,
		bool $countOnly,
		bool $filesOnly,
		array &$items,
		array &$files,
		array &$counts,
		array &$skipped,
		bool &$truncated,
		int &$offsetRemaining,
	): void {
		$relative = FileData::relative($absolute);
		$name = basename($absolute);

		if (!$this->isIncluded($relative, $name, $include)) {
			return;
		}

		if (FileData::isReadDenied($absolute)) {
			$skipped['denied']++;

			return;
		}

		if (!is_file($absolute) || !FileData::can('fm_view_file', $absolute)) {
			$skipped['denied']++;

			return;
		}

		if (!is_readable($absolute)) {
			$skipped['unreadable']++;

			return;
		}

		$size = (int)filesize($absolute);

		if ($size > $maxSize) {
			$skipped['too_large']++;

			return;
		}

		$handle = fopen($absolute, 'rb');

		if ($handle === false) {
			$skipped['unreadable']++;

			return;
		}

		$sample = (string)fread($handle, 8192);

		if (str_contains($sample, "\0")) {
			$skipped['binary']++;
			fclose($handle);

			return;
		}

		rewind($handle);
		$fileCount = 0;
		$lineNumber = 0;
		$before = [];
		$afterRemaining = 0;
		$afterIndex = -1;

		while (($line = fgets($handle)) !== false) {
			$lineNumber++;
			$text = mb_substr(trim($line), 0, 500);

			if ($afterRemaining > 0 && $afterIndex >= 0 && isset($items[$afterIndex])) {
				$items[$afterIndex]['AFTER'][] = $text;
				$afterRemaining--;
			}

			$matched = false;

			foreach ($patterns as $index => $pattern) {
				$regex = $regexes[$index] ?? null;
				$matched = $regex !== null
					? preg_match($regex, $line) === 1
					: stripos($line, $pattern) !== false;

				if ($matched) {
					break;
				}
			}

			if ($matched) {
				$fileCount++;

				if ($filesOnly) {
					$files[] = $relative;
					break;
				}

				if (!$countOnly && $offsetRemaining > 0) {
					$offsetRemaining--;
				} elseif (!$countOnly) {
					$match = [
						'LINE' => $lineNumber,
						'PATH' => $relative,
						'TEXT' => $text,
					];

					if ($context > 0) {
						$match['BEFORE'] = $before;
						$match['AFTER'] = [];
					}

					$items[] = $match;

					if ($context > 0) {
						$afterIndex = array_key_last($items);
						$afterRemaining = $context;
					}

					if (count($items) >= $limit) {
						$truncated = true;
					}
				}
			}

			if ($context > 0) {
				$before[] = $text;

				if (count($before) > $context) {
					array_shift($before);
				}
			}

			if ($truncated) {
				break;
			}
		}

		fclose($handle);

		if ($countOnly && $fileCount > 0) {
			$counts[$relative] = $fileCount;

			if (count($counts) >= $limit) {
				$truncated = true;
			}
		}
	}

	/**
	 * @param list<string> $include
	 */
	private function isIncluded(string $relative, string $name, array $include): bool
	{
		if ($include === []) {
			return true;
		}

		$relative = ltrim($relative, '/');

		foreach ($include as $pattern) {
			if (fnmatch($pattern, $relative) || fnmatch($pattern, $name)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param list<string> $exclude
	 */
	private function isExcluded(string $relative, string $name, array $exclude): bool
	{
		$relative = ltrim($relative, '/');

		foreach ($exclude as $pattern) {
			if (fnmatch($pattern, $relative) || fnmatch($pattern, $name)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return list<string>
	 */
	private function getExtensions(mixed $extensions): array
	{
		if (!is_array($extensions) || $extensions === []) {
			return self::DEFAULT_EXTENSIONS;
		}

		$result = [];

		foreach ($extensions as $extension) {
			if (!is_string($extension)) {
				continue;
			}

			$extension = strtolower(ltrim(trim($extension), '.'));

			if ($extension === '*') {
				return [];
			}

			if ($extension !== '') {
				$result[] = $extension;
			}
		}

		return $result === [] ? self::DEFAULT_EXTENSIONS : $result;
	}

	/**
	 * Compile a regular expression and validate it.
	 */
	private function compileRegex(string $query): string
	{
		if (mb_strlen($query) > 200) {
			throw new CommandException($this->loc('ERROR_REGEX_LONG'));
		}

		$regex = '~' . str_replace('~', '\\~', $query) . '~iu';
		set_error_handler(static fn(): bool => true);
		$valid = preg_match($regex, '') !== false;
		restore_error_handler();

		if (!$valid) {
			throw new CommandException($this->loc('ERROR_REGEX_INVALID'));
		}

		return $regex;
	}
}
