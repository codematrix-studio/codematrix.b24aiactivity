<?php

declare(strict_types=1);

namespace WD\AI\Command\Php;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\File\FileData;
use WD\AI\Command\File\PhpSyntax;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'php:lint')]
final class PhpLint extends AbstractCommand
{
	private const MAX_SIZE = 5242880;

	private const MAX_PATHS = 50;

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
				'paths' => [
					'description' => $this->loc('PARAM_PATHS'),
					'items' => ['minLength' => 1, 'type' => 'string'],
					'maxItems' => self::MAX_PATHS,
					'minItems' => 1,
					'type' => 'array',
				],
				'max_size' => [
					'default' => self::MAX_SIZE,
					'description' => $this->loc('PARAM_MAX_SIZE'),
					'maximum' => self::MAX_SIZE,
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['paths'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'result' => [
					'items' => [
						'properties' => [
							'error' => ['type' => 'string'],
							'errors' => [
								'items' => [
									'properties' => [
										'line' => ['type' => 'integer'],
										'message' => ['type' => 'string'],
									],
									'type' => 'object',
								],
								'type' => 'array',
							],
							'path' => ['type' => 'string'],
							'valid' => ['type' => 'boolean'],
						],
						'required' => ['path', 'valid'],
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
			$this->loc('HINT_PATHS'),
			$this->loc('HINT_LIMIT'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'paths' => [
				'/local/php_interface/init.php',
				'/catalog/index.php',
			],
		];
	}

	protected function doExecute(array $params): array
	{
		$paths = is_array($params['paths'] ?? null) ? $params['paths'] : [];
		$maxSize = max(1, min((int)($params['max_size'] ?? self::MAX_SIZE), self::MAX_SIZE));

		if ($paths === []) {
			throw new CommandException($this->loc('ERROR_PATHS'));
		}

		$result = [];

		foreach ($paths as $value) {
			$path = is_string($value) ? trim($value) : '';

			try {
				$result[] = $this->checkFile($path, $maxSize);
			} catch (CommandException | CommandAccessDeniedException $error) {
				$result[] = [
					'error' => $error->getMessage(),
					'path' => $path,
					'valid' => false,
				];
			}
		}

		return ['result' => $result];
	}

	/**
	 * @throws CommandException
	 * @throws CommandAccessDeniedException
	 * @return array<string, mixed>
	 */
	private function checkFile(string $path, int $maxSize): array
	{
		$absolute = FileData::resolveExisting($path);
		FileData::assertReadAllowed($absolute);

		if (!is_file($absolute)) {
			throw new CommandException($this->loc('ERROR_NOT_FILE'));
		}

		if (!FileData::can('fm_view_file', $absolute)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS'));
		}

		if (!is_readable($absolute)) {
			throw new CommandException($this->loc('ERROR_READABLE'));
		}

		$size = (int)filesize($absolute);

		if ($size > $maxSize) {
			throw new CommandException($this->loc('ERROR_TOO_LARGE', ['#LIMIT#' => $maxSize]));
		}

		$errors = PhpSyntax::lint((string)file_get_contents($absolute));

		return [
			'errors' => $errors,
			'path' => FileData::relative($absolute),
			'valid' => $errors === [],
		];
	}
}
