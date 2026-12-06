<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

/**
 * Returns file metadata for several paths at once.
 */
#[ReadCommand(id: 'file:stat')]
final class FileStat extends AbstractCommand
{
	private const MAX_HASH_SIZE = 10485760;

	private const MAX_ITEMS = 100;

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
				'items' => [
					'description' => $this->loc('PARAM_ITEMS'),
					'format' => 'multiline',
					'minLength' => 1,
					'type' => 'string',
				],
				'hash' => [
					'default' => true,
					'description' => $this->loc('PARAM_HASH'),
					'type' => 'boolean',
				],
				'max_hash_size' => [
					'default' => self::MAX_HASH_SIZE,
					'description' => $this->loc('PARAM_MAX_HASH_SIZE'),
					'maximum' => self::MAX_HASH_SIZE,
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['items'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'errors' => [
					'additionalProperties' => ['type' => 'string'],
					'type' => 'object',
				],
				'items' => [
					'additionalProperties' => [
						'additionalProperties' => true,
						'type' => 'object',
					],
					'type' => 'object',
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
			$this->loc('HINT_HASH'),
			$this->loc('HINT_LINK'),
			$this->loc('HINT_ERRORS'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'items' => "/local/php_interface/init.php\n/upload/file.php",
			'hash' => true,
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$text = is_string($params['items'] ?? null) ? $params['items'] : '';
		$specs = FileSpec::parse($text, self::MAX_ITEMS);

		if ($specs === []) {
			throw new CommandException($this->loc('ERROR_ITEMS'));
		}

		$hash = ($params['hash'] ?? true) === true;
		$maxHashSize = max(1, min(
			(int)($params['max_hash_size'] ?? self::MAX_HASH_SIZE),
			self::MAX_HASH_SIZE
		));
		$items = [];
		$errors = [];

		foreach ($specs as $spec) {
			$path = trim($spec['path']);

			if ($path === '' || isset($items[$path]) || isset($errors[$path])) {
				continue;
			}

			try {
				$items[$path] = $this->describe($path, $hash, $maxHashSize);
			} catch (CommandException $error) {
				$errors[$path] = $error->getMessage();
			}
		}

		return [
			'errors' => (object)$errors,
			'items' => (object)$items,
		];
	}

	/**
	 * @throws CommandException
	 * @return array<string, mixed>
	 */
	private function describe(string $path, bool $hash, int $maxHashSize): array
	{
		$absolute = FileData::resolveTarget($path);

		if (!file_exists($absolute) && !is_link($absolute)) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#PATH#' => $path]));
		}

		$isLink = is_link($absolute);
		$isDir = is_dir($absolute);
		$stat = $isLink ? lstat($absolute) : stat($absolute);

		if (!is_array($stat)) {
			throw new CommandException($this->loc('ERROR_STAT', ['#PATH#' => $path]));
		}

		$item = [
			'CTIME' => (int)$stat['ctime'],
			'GROUP' => (int)$stat['gid'],
			'GROUP_NAME' => $this->groupName((int)$stat['gid']),
			'HASH_SKIPPED' => null,
			'LINK' => $isLink,
			'LINK_TARGET' => $isLink ? readlink($absolute) : null,
			'MTIME' => (int)$stat['mtime'],
			'OWNER' => (int)$stat['uid'],
			'OWNER_NAME' => $this->ownerName((int)$stat['uid']),
			'PERMISSIONS' => sprintf('%04o', ((int)$stat['mode']) & 0777),
			'READABLE' => is_readable($absolute),
			'SHA256' => null,
			'SIZE' => (int)$stat['size'],
			'TYPE' => $isLink ? 'link' : ($isDir ? 'dir' : 'file'),
			'WRITABLE' => is_writable($absolute),
		];
		$item['SHA256'] = $this->hash($absolute, $item, $hash, $maxHashSize);

		return $item;
	}

	/**
	 * Compute the SHA-256 hash when allowed.
	 *
	 * @param array<string, mixed> $item
	 * @return string|null
	 */
	private function hash(string $absolute, array &$item, bool $hash, int $maxHashSize): ?string
	{
		if (!$hash) {
			return null;
		}

		if (($item['TYPE'] ?? 'file') !== 'file') {
			$item['HASH_SKIPPED'] = ($item['LINK'] ?? false) ? 'link' : 'not_file';

			return null;
		}

		if (FileData::isReadDenied($absolute)) {
			$item['HASH_SKIPPED'] = 'read_denied';

			return null;
		}

		if (!is_readable($absolute)) {
			$item['HASH_SKIPPED'] = 'unreadable';

			return null;
		}

		if ((int)($item['SIZE'] ?? 0) > $maxHashSize) {
			$item['HASH_SKIPPED'] = 'too_large';

			return null;
		}

		$value = hash_file('sha256', $absolute);

		return is_string($value) ? $value : null;
	}

	private function ownerName(int $uid): ?string
	{
		if (!function_exists('posix_getpwuid')) {
			return null;
		}

		$info = posix_getpwuid($uid);

		return is_array($info) ? (string)$info['name'] : null;
	}

	private function groupName(int $gid): ?string
	{
		if (!function_exists('posix_getgrgid')) {
			return null;
		}

		$info = posix_getgrgid($gid);

		return is_array($info) ? (string)$info['name'] : null;
	}
}
