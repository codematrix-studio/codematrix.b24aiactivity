<?php

declare(strict_types=1);

namespace WD\AI\Command\Php;

use InvalidArgumentException;

use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Setting\Options;
use WD\AI\Storage\ExternalStorage;
use WD\AI\Storage\TempStorage;

#[MutatingCommand(id: 'php:exec')]
final class PhpExec extends AbstractCommand
{
	private const DEFAULT_TIMEOUT = 30;

	private const MAX_ARGS = 50;

	private const MAX_OUTPUT_SIZE = 1_048_576;

	private const MAX_TIMEOUT = 300;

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
				'args' => [
					'description' => $this->loc('PARAM_ARGS'),
					'items' => ['type' => 'string'],
					'maxItems' => self::MAX_ARGS,
					'type' => 'array',
				],
				'timeout' => [
					'default' => self::DEFAULT_TIMEOUT,
					'description' => $this->loc('PARAM_TIMEOUT'),
					'maximum' => self::MAX_TIMEOUT,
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
				'ERROR' => ['type' => 'string'],
				'EXIT_CODE' => ['type' => 'integer'],
				'OUTPUT' => ['type' => 'string'],
				'PATH' => ['type' => 'string'],
				'TIMEOUT' => ['type' => 'boolean'],
				'TRUNCATED' => ['type' => 'boolean'],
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
			$this->loc('HINT_STORAGE'),
			$this->loc('HINT_ADMIN'),
			$this->loc('HINT_ARGS'),
			$this->loc('HINT_LIMIT'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'name' => 'job-123.php',
			'args' => ['--dry-run'],
			'timeout' => 30,
		];
	}

	/**
	 * Keep bulky process output out of the audit and change journal.
	 *
	 * @param array<mixed> $result
	 * @return array<mixed>
	 */
	public function getAuditResult(array $result): array
	{
		unset($result['ERROR'], $result['OUTPUT']);

		return $result;
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$name = trim((string)($params['name'] ?? ''));

		if ($name === '') {
			throw new CommandException($this->loc('ERROR_NAME'));
		}

		$args = $this->args($params['args'] ?? []);
		$timeout = max(
			1,
			min((int)($params['timeout'] ?? self::DEFAULT_TIMEOUT), self::MAX_TIMEOUT)
		);
		$storage = new TempStorage(new ExternalStorage(new Options()));

		try {
			$path = $storage->resolveExisting($name);
		} catch (InvalidArgumentException $error) {
			throw new CommandException($error->getMessage(), 0, $error);
		}

		return $this->run($path, $args, $timeout);
	}

	/**
	 * @return list<string>
	 */
	private function args(mixed $values): array
	{
		if (!is_array($values)) {
			return [];
		}

		if (count($values) > self::MAX_ARGS) {
			throw new CommandException($this->loc('ERROR_ARGS'));
		}

		$result = [];

		foreach ($values as $value) {
			if (!is_scalar($value)) {
				throw new CommandException($this->loc('ERROR_ARGS'));
			}

			$arg = (string)$value;

			if (str_contains($arg, "\0")) {
				throw new CommandException($this->loc('ERROR_ARGS'));
			}

			$result[] = $arg;
		}

		return $result;
	}

	/**
	 * @param list<string> $args
	 * @return array<string, mixed>
	 */
	private function run(string $path, array $args, int $timeout): array
	{
		if (!function_exists('proc_open')) {
			throw new CommandException($this->loc('ERROR_PROC_OPEN'));
		}

		$binary = $this->phpBinary();
		$command = array_merge([$binary, $path], $args);
		$descriptors = [
			0 => ['pipe', 'r'],
			1 => ['pipe', 'w'],
			2 => ['pipe', 'w'],
		];

		// nosemgrep: tools.security.webdebug-ai-php-command-exec -- argv array without shell
		$process = proc_open(
			$command,
			$descriptors,
			$pipes,
			(string)($_SERVER['DOCUMENT_ROOT'] ?? dirname($path)),
			null,
			['bypass_shell' => true]
		);

		if (!is_resource($process)) {
			throw new CommandException($this->loc('ERROR_PROCESS'));
		}

		fclose($pipes[0]);
		stream_set_blocking($pipes[1], false);
		stream_set_blocking($pipes[2], false);

		$output = '';
		$error = '';
		$truncated = false;
		$timedOut = false;
		$started = microtime(true);
		$exitCode = -1;

		try {
			while (true) {
				$status = proc_get_status($process);
				$exitCode = $status['exitcode'];

				foreach ([1, 2] as $index) {
					$chunk = stream_get_contents($pipes[$index]);

					if (!is_string($chunk) || $chunk === '') {
						continue;
					}

					if ($index === 1) {
						$output = $this->append($output, $chunk, $truncated);
					} else {
						$error = $this->append($error, $chunk, $truncated);
					}
				}

				if (!$status['running']) {
					break;
				}

				if (microtime(true) - $started >= $timeout) {
					$timedOut = true;
					proc_terminate($process, 9);

					break;
				}

				usleep(50_000);
			}
		} finally {
			foreach ([1, 2] as $index) {
				if (is_resource($pipes[$index])) {
					fclose($pipes[$index]);
				}
			}

			$closed = proc_close($process);

			if (!$timedOut && $exitCode < 0 && $closed >= 0) {
				$exitCode = $closed;
			}
		}

		return [
			'ERROR' => $error,
			'EXIT_CODE' => $timedOut ? 124 : $exitCode,
			'OUTPUT' => $output,
			'PATH' => $path,
			'TIMEOUT' => $timedOut,
			'TRUNCATED' => $truncated,
		];
	}

	private function append(string $current, string $chunk, bool &$truncated): string
	{
		if (strlen($current) >= self::MAX_OUTPUT_SIZE) {
			$truncated = true;

			return $current;
		}

		$remaining = self::MAX_OUTPUT_SIZE - strlen($current);

		if (strlen($chunk) > $remaining) {
			$truncated = true;
			$chunk = substr($chunk, 0, $remaining);
		}

		return $current . $chunk;
	}

	private function phpBinary(): string
	{
		$candidates = [
			PHP_BINDIR . DIRECTORY_SEPARATOR . 'php',
			PHP_BINARY,
		];

		foreach ($candidates as $candidate) {
			if (is_executable($candidate)) {
				return $candidate;
			}
		}

		throw new CommandException($this->loc('ERROR_PHP_BINARY'));
	}
}
