<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CFile;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;

#[ReadCommand(id: 'main:file.get')]
final class FileGet extends AbstractCommand
{
	/**
	 * File fields and their normalization types.
	 *
	 * @var array<string, string>
	 */
	private const FIELDS = [
		'ID' => 'int',
		'TIMESTAMP_X' => 'datetime',
		'MODULE_ID' => 'string',
		'HEIGHT' => 'int',
		'WIDTH' => 'int',
		'FILE_SIZE' => 'int',
		'CONTENT_TYPE' => 'string',
		'SUBDIR' => 'string',
		'FILE_NAME' => 'string',
		'ORIGINAL_NAME' => 'string',
		'DESCRIPTION' => 'string',
		'HANDLER_ID' => 'string',
		'EXTERNAL_ID' => 'string',
		'VERSION_ORIGINAL_ID' => 'int',
		'META' => 'string',
		'SRC' => 'string',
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
				'id' => [
					'description' => $this->loc('PARAM_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'file' => [
					'description' => $this->loc('RESULT_FILE'),
					'properties' => RowSchema::schema(self::FIELDS),
					'type' => 'object',
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		$fileId = (int)($params['id'] ?? 0);

		if ($fileId <= 0) {
			throw new CommandException($this->loc('ERROR_ID'));
		}

		$file = CFile::GetFileArray($fileId);

		if (!is_array($file)) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $fileId]));
		}

		$path = (string)($file['SRC'] ?? '');

		/** @var \CUser|null $USER */
		global $USER;

		if (
			$path === ''
			|| !($USER instanceof \CUser)
			|| !$USER->CanDoFileOperation('fm_view_file', [false, $path])
		) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS', ['#ID#' => $fileId]));
		}

		return ['file' => RowSchema::normalize($file, self::FIELDS)];
	}
}
