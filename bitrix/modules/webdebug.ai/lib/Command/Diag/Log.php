<?php

declare(strict_types=1);

namespace WD\AI\Command\Diag;

use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\ReadCommand;
use WD\AI\Diag\LogReader;

#[ReadCommand(id: 'diag:log')]
final class Log extends AbstractCommand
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
				'lines' => [
					'default' => 200,
					'description' => $this->loc('PARAM_LINES'),
					'maximum' => LogReader::MAX_LINES,
					'minimum' => 1,
					'type' => 'integer',
				],
				'strip_trace' => [
					'default' => true,
					'description' => $this->loc('PARAM_STRIP_TRACE'),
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
				'main' => [
					'additionalProperties' => true,
					'type' => ['object', 'null'],
				],
				'settings' => [
					'additionalProperties' => true,
					'type' => ['object', 'null'],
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
			$this->loc('HINT_MAIN'),
			$this->loc('HINT_SETTINGS'),
			$this->loc('HINT_LINES'),
			$this->loc('HINT_STRIP_TRACE'),
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$reader = new LogReader();
		$lines = (int)($params['lines'] ?? 200);
		$stripTrace = ($params['strip_trace'] ?? true) === true;

		return [
			'main' => $this->read(
				$reader,
				$reader->mainPath(),
				$lines,
				$stripTrace
			),
			'settings' => $this->read(
				$reader,
				$reader->settingsPath(),
				$lines,
				$stripTrace
			),
		];
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function read(
		LogReader $reader,
		?string $path,
		int $lines,
		bool $stripTrace,
	): ?array {
		if ($path === null) {
			return null;
		}

		return $reader->read($path, $lines, $stripTrace);
	}
}
