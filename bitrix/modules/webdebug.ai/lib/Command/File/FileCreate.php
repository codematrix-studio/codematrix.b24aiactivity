<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ConfirmationPreviewInterface;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'file:create')]
final class FileCreate extends AbstractCommand implements ConfirmationPreviewInterface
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
				'path' => [
					'description' => $this->loc('PARAM_PATH'),
					'minLength' => 1,
					'type' => 'string',
				],
				'content' => [
					'description' => $this->loc('PARAM_CONTENT'),
					'type' => 'string',
				],
				'language' => [
					'description' => $this->loc('PARAM_LANGUAGE'),
					'type' => 'string',
				],
			],
			'required' => ['path', 'content'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'file' => [
					'additionalProperties' => true,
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
			$this->loc('HINT_PATH'),
			$this->loc('HINT_EXISTING'),
			$this->loc('HINT_CHECK'),
			$this->loc('HINT_LANGUAGE'),
			$this->loc('HINT_LINT'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['path' => '/local/test.txt', 'content' => $this->loc('EXAMPLE_CONTENT')];
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return list<array{label: string, value: string, type?: string, language?: string}>
	 */
	public function getConfirmationPreview(array $arguments): array
	{
		$fields = [
			[
				'label' => $this->loc('PREVIEW_PATH'),
				'type' => 'text',
				'value' => (string)($arguments['path'] ?? ''),
			],
			[
				'label' => $this->loc('PREVIEW_CONTENT'),
				'language' => FileData::detectLanguage(
					(string)($arguments['path'] ?? ''),
					$arguments['language'] ?? null
				),
				'type' => 'code',
				'value' => (string)($arguments['content'] ?? ''),
			],
		];

		return $fields;
	}

	protected function doExecute(array $params): array
	{
		$path = trim((string)($params['path'] ?? ''));
		$content = (string)($params['content'] ?? '');
		$absolute = FileData::resolveTarget($path);
		FileData::assertWriteAllowed($absolute);

		if (FileData::isSymlink($path)) {
			throw new CommandException($this->loc('ERROR_SYMLINK'));
		}

		if (is_dir($absolute)) {
			throw new CommandException($this->loc('ERROR_IS_DIR'));
		}

		if (file_exists($absolute)) {
			throw new CommandException($this->loc('ERROR_EXISTS'));
		}

		if (!FileData::can('fm_create_new_file', $absolute)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS'));
		}

		if (!is_writable(dirname($absolute))) {
			throw new CommandException($this->loc('ERROR_WRITABLE'));
		}

		if (PhpSyntax::isPhpPath($path)) {
			$errors = PhpSyntax::lint($content);

			if ($errors !== []) {
				throw new CommandException($this->loc('ERROR_SYNTAX', [
					'#LINE#' => $errors[0]['line'],
					'#MESSAGE#' => $errors[0]['message'],
				]));
			}
		}

		if (file_put_contents($absolute, $content, LOCK_EX) === false) {
			throw new CommandException($this->loc('ERROR_WRITE'));
		}

		return [
			'file' => [
				'CREATED' => true,
				'PATH' => FileData::relative($absolute),
				'SIZE' => (int)filesize($absolute),
			],
		];
	}
}
