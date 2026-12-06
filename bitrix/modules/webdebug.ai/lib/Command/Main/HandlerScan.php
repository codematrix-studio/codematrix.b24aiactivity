<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use DirectoryIterator;

use WD\AI\Bitrix\Module as ModuleHelper;
use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Support\Encoding;
use WD\AI\Support\File;

/**
 * Deterministic scan of one module for event handler code.
 *
 * It only reads PHP files and does not execute module code.
 */
#[ReadCommand(id: 'main:handler.scan')]
final class HandlerScan extends AbstractCommand
{
	private const MAX_FILE_BYTES = 2_000_000;

	private const MAX_FILES = 5_000;

	private const SNIPPET_LENGTH = 240;

	private const IGNORED_DIRS = [
		'.git', '.idea', '.svn', '.vscode', '__pycache__', 'lang', 'node_modules', 'vendor',
	];

	private const PATTERNS = [
		'Registration: legacy' => '~\b(?:Un)?RegisterModuleDependences\s*\(~',
		'Registration: D7' => '~\b(?:un)?registerEventHandler(?:Compatible)?\s*\(|\baddEventHandler\s*\(~',
		'Dispatch: legacy' => '~\b(?:ExecuteModuleEventEx|GetModuleEvents)\s*\(~',
		'EventManager / dispatch' => '~\bEvent::send\s*\(|->sendEvent\s*\(|new\s+\\\\?Event\s*\(|'
			. 'EventManager::getInstance\s*\(~',
		'Handler method' => '~function\s+[Oo]n[A-Z][A-Za-z0-9_]*\s*\(~',
		'Event constant' => '~\bEVENT_ON_[A-Z0-9_]+\b~',
		'Model event' => '~::On(?:Before|After)(?:Add|Update|Delete)\b~',
		'Init hook' => '~\bOn(?:PageStart|BeforeProlog|Prolog|Epilog|AfterEpilog)\b~',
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
				'module_id' => [
					'description' => $this->loc('PARAM_MODULE_ID'),
					'minLength' => 1,
					'type' => 'string',
				],
				'limit' => [
					'default' => 200,
					'description' => $this->loc('PARAM_LIMIT'),
					'maximum' => 500,
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['module_id'],
			'type' => 'object',
		];
	}

	/**
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [
			$this->loc('HINT_CATEGORIES'),
			$this->loc('HINT_LIMIT'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['module_id' => 'dev.pricestocklog'];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'categories' => [
					'items' => [
						'properties' => [
							'count' => ['type' => 'integer'],
							'items' => [
								'items' => [
									'properties' => [
										'file' => ['type' => 'string'],
										'line' => ['type' => 'integer'],
										'snippet' => ['type' => 'string'],
									],
									'type' => 'object',
								],
								'type' => 'array',
							],
							'name' => ['type' => 'string'],
							'truncated' => ['type' => 'boolean'],
						],
						'type' => 'object',
					],
					'type' => 'array',
				],
				'files_truncated' => ['type' => 'boolean'],
				'module' => [
					'properties' => [
						'code' => ['type' => 'string'],
						'installed' => ['type' => 'boolean'],
						'name' => ['type' => 'string'],
						'path' => ['type' => 'string'],
						'version' => ['type' => 'string'],
					],
					'type' => 'object',
				],
				'scanned_files' => ['type' => 'integer'],
				'total_matches' => ['type' => 'integer'],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$moduleId = trim((string)($params['module_id'] ?? ''));

		if (!ModuleHelper::isValid($moduleId)) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$relative = ModuleHelper::getModulePath($moduleId);

		if ($relative === null) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $moduleId]));
		}

		$root = File::documentRoot() . $relative;

		if (!is_dir($root) || !is_readable($root)) {
			throw new CommandException($this->loc('ERROR_READABLE'));
		}

		$limit = (int)($params['limit'] ?? 200);
		$limit = max(1, min(500, $limit));

		$hits = [];
		$truncated = [];

		foreach (array_keys(self::PATTERNS) as $name) {
			$hits[$name] = [];
		}

		$scanned = 0;
		$filesTruncated = false;

		$this->scanDirectory($root, $root, $limit, $hits, $truncated, $scanned, $filesTruncated);

		$categories = [];
		$total = 0;

		foreach (array_keys(self::PATTERNS) as $name) {
			$items = $hits[$name];
			$this->sortItems($items);
			$total += count($items);
			$categories[] = [
				'count' => count($items),
				'items' => $items,
				'name' => $name,
				'truncated' => isset($truncated[$name]),
			];
		}

		return [
			'categories' => $categories,
			'files_truncated' => $filesTruncated,
			'module' => [
				'code' => $moduleId,
				'installed' => ModuleHelper::isInstalled($moduleId),
				'name' => ModuleHelper::getModuleName($moduleId) ?? '',
				'path' => $relative,
				'version' => ModuleHelper::getModuleVersion($moduleId) ?? '',
			],
			'scanned_files' => $scanned,
			'total_matches' => $total,
		];
	}

	/**
	 * @param array<string, list<array{file: string, line: int, snippet: string}>> $hits
	 * @param array<string, bool> $truncated
	 */
	private function scanDirectory(
		string $root,
		string $directory,
		int $limit,
		array &$hits,
		array &$truncated,
		int &$scanned,
		bool &$filesTruncated,
	): void {
		if ($scanned >= self::MAX_FILES) {
			$filesTruncated = true;

			return;
		}

		$iterator = new DirectoryIterator($directory);

		foreach ($iterator as $item) {
			if ($scanned >= self::MAX_FILES) {
				$filesTruncated = true;

				return;
			}

			if ($item->isDot() || $item->isLink()) {
				continue;
			}

			$path = $item->getPathname();

			if ($item->isDir()) {
				if (!in_array($item->getFilename(), self::IGNORED_DIRS, true)) {
					$this->scanDirectory($root, $path, $limit, $hits, $truncated, $scanned, $filesTruncated);
				}

				continue;
			}

			if (strtolower($item->getExtension()) !== 'php') {
				continue;
			}

			if ($item->getSize() > self::MAX_FILE_BYTES) {
				continue;
			}

			$data = file_get_contents($path);

			if (!is_string($data)) {
				continue;
			}

			if (str_contains(substr($data, 0, 4096), "\0")) {
				continue;
			}

			$scanned++;

			$relative = $this->relative($root, $path);
			$lines = preg_split('/\R/', $data);

			if (!is_array($lines)) {
				continue;
			}

			foreach ($lines as $index => $line) {
				foreach (self::PATTERNS as $name => $pattern) {
					if (count($hits[$name]) >= $limit) {
						$truncated[$name] = true;
						continue;
					}

					if (preg_match($pattern, $line) !== 1) {
						continue;
					}

					$hits[$name][] = [
						'file' => $relative,
						'line' => $index + 1,
						'snippet' => mb_substr(Encoding::toUtf8(trim($line)), 0, self::SNIPPET_LENGTH),
					];
				}
			}
		}
	}

	/**
	 * @param list<array{file: string, line: int, snippet: string}> $items
	 */
	private function sortItems(array &$items): void
	{
		usort(
			$items,
			static fn(array $left, array $right): int => strcmp($left['file'], $right['file'])
				?: $left['line'] <=> $right['line']
		);
	}

	private function relative(string $root, string $path): string
	{
		$root = rtrim(str_replace('\\', '/', $root), '/') . '/';
		$path = str_replace('\\', '/', $path);

		return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
	}
}
