<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use DirectoryIterator;

use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'file:recent')]
final class FileRecent extends AbstractCommand
{
	private const MAX_DEPTH = 30;

	private const MAX_FILES = 500;

	private const MAX_MATCHES = 5000;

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
				'hours' => [
					'default' => 24,
					'description' => $this->loc('PARAM_HOURS'),
					'maximum' => 8760,
					'minimum' => 1,
					'type' => 'integer',
				],
				'depth' => [
					'default' => 10,
					'description' => $this->loc('PARAM_DEPTH'),
					'maximum' => self::MAX_DEPTH,
					'minimum' => 0,
					'type' => 'integer',
				],
				'limit' => [
					'default' => 100,
					'description' => $this->loc('PARAM_LIMIT'),
					'maximum' => self::MAX_FILES,
					'minimum' => 1,
					'type' => 'integer',
				],
				'extensions' => [
					'description' => $this->loc('PARAM_EXTENSIONS'),
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'exclude' => [
					'description' => $this->loc('PARAM_EXCLUDE'),
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'hidden' => [
					'default' => true,
					'description' => $this->loc('PARAM_HIDDEN'),
					'type' => 'boolean',
				],
			],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'additionalProperties' => true,
						'type' => 'object',
					],
					'type' => 'array',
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
			$this->loc('HINT_HOURS'),
			$this->loc('HINT_EXCLUDE'),
			$this->loc('HINT_ORDER'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'path' => '/local',
			'hours' => 48,
			'extensions' => ['php', 'phtml', 'htaccess'],
			'limit' => 50,
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$path = trim((string)($params['path'] ?? '/'));
		$absolute = FileData::resolveExisting($path === '' ? '/' : $path);

		if (!is_dir($absolute)) {
			throw new CommandException($this->loc('ERROR_NOT_DIR'));
		}

		if (!FileData::can('fm_view_listing', $absolute)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS'));
		}

		if (!is_readable($absolute)) {
			throw new CommandException($this->loc('ERROR_READABLE'));
		}

		$hours = max(1, min((int)($params['hours'] ?? 24), 8760));
		$depth = max(0, min((int)($params['depth'] ?? 10), self::MAX_DEPTH));
		$limit = max(1, min((int)($params['limit'] ?? 100), self::MAX_FILES));
		$extensions = $this->extensions($params['extensions'] ?? null);
		$exclude = $this->strings($params['exclude'] ?? null);
		$hidden = ($params['hidden'] ?? true) === true;
		$cutoff = time() - $hours * 3600;
		$items = [];
		$truncated = false;

		$this->scan(
			$absolute,
			0,
			$depth,
			$cutoff,
			$extensions,
			$exclude,
			$hidden,
			$items,
			$truncated
		);

		usort(
			$items,
			static fn(array $left, array $right): int => ($right['MTIME'] <=> $left['MTIME'])
				?: strcmp((string)$left['PATH'], (string)$right['PATH'])
		);

		$total = count($items);

		return [
			'items' => array_slice($items, 0, $limit),
			'total' => $total,
			'truncated' => $truncated || $total > $limit,
		];
	}

	/**
	 * @param list<string> $extensions
	 * @param list<string> $exclude
	 * @param list<array<string, mixed>> $items
	 */
	private function scan(
		string $absolute,
		int $level,
		int $depth,
		int $cutoff,
		array $extensions,
		array $exclude,
		bool $hidden,
		array &$items,
		bool &$truncated,
	): void {
		if ($truncated) {
			return;
		}

		$iterator = new DirectoryIterator($absolute);

		foreach ($iterator as $item) {
			if ($item->isDot()) {
				continue;
			}

			$name = $item->getFilename();

			if (!$hidden && str_starts_with($name, '.')) {
				continue;
			}

			$itemPath = $item->getPathname();
			$relative = FileData::relative($itemPath);

			if ($this->isExcluded($relative, $name, $exclude)) {
				continue;
			}

			if ($item->isLink()) {
				$stat = lstat($itemPath);

				if (is_array($stat) && (int)$stat['mtime'] >= $cutoff) {
					$items[] = $this->describeLink($relative, $stat, $itemPath);
				}

				continue;
			}

			if ($item->isDir()) {
				if ($level < $depth && FileData::can('fm_view_listing', $itemPath)) {
					$this->scan(
						$itemPath,
						$level + 1,
						$depth,
						$cutoff,
						$extensions,
						$exclude,
						$hidden,
						$items,
						$truncated
					);
				}

				continue;
			}

			if ($extensions !== [] && !in_array(strtolower($item->getExtension()), $extensions, true)) {
				continue;
			}

			if (!FileData::can('fm_view_file', $itemPath)) {
				continue;
			}

			$mtime = (int)$item->getMTime();

			if ($mtime < $cutoff) {
				continue;
			}

			$items[] = [
				'CTIME' => (int)$item->getCTime(),
				'EXTENSION' => strtolower($item->getExtension()),
				'LINK' => false,
				'MTIME' => $mtime,
				'PATH' => $relative,
				'SIZE' => (int)$item->getSize(),
				'TYPE' => 'file',
			];

			if (count($items) >= self::MAX_MATCHES) {
				$truncated = true;
				return;
			}
		}
	}

	/**
	 * @param array<int|string, int> $stat
	 * @return array<string, mixed>
	 */
	private function describeLink(string $relative, array $stat, string $absolute): array
	{
		return [
			'CTIME' => (int)$stat['ctime'],
			'EXTENSION' => strtolower(pathinfo($relative, PATHINFO_EXTENSION)),
			'LINK' => true,
			'LINK_TARGET' => readlink($absolute),
			'MTIME' => (int)$stat['mtime'],
			'PATH' => $relative,
			'SIZE' => (int)$stat['size'],
			'TYPE' => 'link',
		];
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
	private function extensions(mixed $extensions): array
	{
		$result = [];

		foreach ($this->strings($extensions) as $extension) {
			$extension = strtolower(ltrim($extension, '.'));

			if ($extension !== '' && !in_array($extension, $result, true)) {
				$result[] = $extension;
			}
		}

		return $result;
	}

	/**
	 * @return list<string>
	 */
	private function strings(mixed $values): array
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
}
