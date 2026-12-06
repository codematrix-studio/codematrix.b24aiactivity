<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use DirectoryIterator;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'file:find')]
final class FileFind extends AbstractCommand
{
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
				'name' => [
					'description' => $this->loc('PARAM_NAME'),
					'minLength' => 1,
					'type' => 'string',
				],
				'path' => [
					'default' => '/',
					'description' => $this->loc('PARAM_PATH'),
					'type' => 'string',
				],
				'type' => [
					'default' => 'file',
					'description' => $this->loc('PARAM_TYPE'),
					'enum' => ['file', 'dir', 'any'],
					'type' => 'string',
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
			],
			'required' => ['name'],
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
			$this->loc('HINT_SEARCH'),
			$this->loc('HINT_GLOB'),
			$this->loc('HINT_DEPTH'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['path' => '/local', 'name' => 'header', 'depth' => 5, 'limit' => 20];
	}

	protected function doExecute(array $params): array
	{
		$path = (string)($params['path'] ?? '/');
		$name = trim((string)($params['name'] ?? ''));
		$absolute = FileData::resolveExisting($path);

		if ($name === '') {
			throw new CommandException($this->loc('ERROR_NAME'));
		}

		if (!is_dir($absolute)) {
			throw new CommandException($this->loc('ERROR_NOT_DIR'));
		}

		if (!FileData::can('fm_view_listing', $absolute)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS'));
		}

		if (!is_readable($absolute)) {
			throw new CommandException($this->loc('ERROR_READABLE'));
		}

		$depth = max(0, min((int)($params['depth'] ?? 10), 30));
		$limit = max(1, min((int)($params['limit'] ?? 100), 500));
		$type = is_string($params['type'] ?? null) ? $params['type'] : 'file';

		if (!in_array($type, ['file', 'dir', 'any'], true)) {
			$type = 'file';
		}

		$items = [];
		$queue = [[$absolute, 0]];

		while ($queue !== [] && count($items) < $limit) {
			[$current, $level] = array_shift($queue);

			if (!is_readable($current)) {
				continue;
			}

			$iterator = new DirectoryIterator($current);

			foreach ($iterator as $item) {
				if ($item->isDot() || $item->isLink()) {
					continue;
				}

				$itemPath = $item->getPathname();
				$isDir = $item->isDir();

				if ($isDir) {
					if (!FileData::can('fm_view_listing', $itemPath)) {
						continue;
					}

					if ($level < $depth) {
						$queue[] = [$itemPath, $level + 1];
					}
				} elseif (!FileData::can('fm_view_file', $itemPath)) {
					continue;
				}

				if (($type === 'file' && $isDir) || ($type === 'dir' && !$isDir)) {
					continue;
				}

				if (!$this->matchesName($item->getFilename(), $name)) {
					continue;
				}

				$items[] = [
					'MTIME' => (int)$item->getMTime(),
					'NAME' => $item->getFilename(),
					'PATH' => FileData::relative($itemPath),
					'SIZE' => $isDir ? 0 : (int)$item->getSize(),
					'TYPE' => $isDir ? 'dir' : 'file',
				];

				if (count($items) >= $limit) {
					break;
				}
			}
		}

		return ['items' => $items];
	}

	private function matchesName(string $name, string $pattern): bool
	{
		if (strpbrk($pattern, '*?[') !== false) {
			return fnmatch($pattern, $name, FNM_CASEFOLD);
		}

		return stripos($name, $pattern) !== false;
	}
}
