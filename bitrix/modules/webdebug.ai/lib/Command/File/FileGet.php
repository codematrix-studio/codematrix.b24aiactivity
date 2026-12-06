<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Support\Encoding;

/**
 * Reads several files or line ranges in one call.
 */
#[ReadCommand(id: 'file:get')]
final class FileGet extends AbstractCommand
{
	private const DEFAULT_MAX_SIZE = 16384;

	private const DEFAULT_TOTAL_MAX_SIZE = 131072;

	private const MAX_ITEMS = 100;

	private const MAX_SIZE = 5242880;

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
				'context' => [
					'default' => 0,
					'description' => $this->loc('PARAM_CONTEXT'),
					'maximum' => FileSpec::MAX_CONTEXT,
					'minimum' => 0,
					'type' => 'integer',
				],
				'max_size' => [
					'default' => self::DEFAULT_MAX_SIZE,
					'description' => $this->loc('PARAM_MAX_SIZE'),
					'maximum' => self::MAX_SIZE,
					'minimum' => 1,
					'type' => 'integer',
				],
				'total_max_size' => [
					'default' => self::DEFAULT_TOTAL_MAX_SIZE,
					'description' => $this->loc('PARAM_TOTAL_MAX_SIZE'),
					'maximum' => self::MAX_SIZE * 2,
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
					'additionalProperties' => ['type' => 'string'],
					'type' => 'object',
				],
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
			$this->loc('HINT_LIMIT'),
			$this->loc('HINT_SMALL'),
			$this->loc('HINT_RANGE'),
			$this->loc('HINT_STATS'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'context' => 5,
			'items' => "/local/init.php:48\n"
				. '/bitrix/php_interface/init.php:100:120',
		];
	}

	protected function doExecute(array $params): array
	{
		$text = is_string($params['items'] ?? null) ? $params['items'] : '';
		$specs = FileSpec::parse($text, self::MAX_ITEMS);

		if ($specs === []) {
			throw new CommandException($this->loc('ERROR_ITEMS'));
		}

		$defaultContext = max(0, min((int)($params['context'] ?? 0), FileSpec::MAX_CONTEXT));
		$maxSize = max(1, min((int)($params['max_size'] ?? self::DEFAULT_MAX_SIZE), self::MAX_SIZE));
		$totalMax = max(1, min(
			(int)($params['total_max_size'] ?? self::DEFAULT_TOTAL_MAX_SIZE),
			self::MAX_SIZE * 2
		));
		$items = [];
		$errors = [];
		$returned = 0;
		$truncated = false;

		foreach ($specs as $spec) {
			$line = $spec['line'];

			if (isset($items[$line]) || isset($errors[$line])) {
				continue;
			}

			if ($spec['error'] !== '') {
				$errors[$line] = $this->loc('ERROR_RANGE');

				continue;
			}

			$remaining = $totalMax - $returned;

			if ($remaining <= 0) {
				$truncated = true;

				break;
			}

			$context = $spec['context'] ?? $defaultContext;
			$from = $spec['from'] > 0 ? max(1, $spec['from'] - $context) : 0;
			$to = $spec['to'] > 0 ? $spec['to'] + $context : 0;

			if ($spec['from'] > 0 && $to > 0 && $to < $from) {
				$to = $from;
			}

			try {
				$file = FileReader::read(
					$spec['path'],
					$from,
					$to,
					min($maxSize, $remaining)
				);
			} catch (CommandException | CommandAccessDeniedException $error) {
				$errors[$line] = $error->getMessage();

				continue;
			}

			if ($file['BINARY'] === true) {
				$errors[$line] = $this->loc('ERROR_BINARY');

				continue;
			}

			if ($file['TRUNCATED'] === true) {
				$truncated = true;
			}

			$content = is_string($file['CONTENT'] ?? null)
				? Encoding::toUtf8($file['CONTENT'])
				: '';
			$returned += strlen($content);
			$items[$line] = $content;
		}

		return [
			'errors' => (object)$errors,
			'items' => (object)$items,
			'truncated' => $truncated,
		];
	}
}
