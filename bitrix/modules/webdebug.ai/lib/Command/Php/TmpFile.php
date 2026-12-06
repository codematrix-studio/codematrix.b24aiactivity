<?php

declare(strict_types=1);

namespace WD\AI\Command\Php;

use InvalidArgumentException;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ConfirmationPreviewInterface;
use WD\AI\Command\MutatingCommand;
use WD\AI\Setting\Options;
use WD\AI\Storage\ExternalStorage;
use WD\AI\Storage\TempStorage;

#[MutatingCommand(id: 'php:tmpfile')]
final class TmpFile extends AbstractCommand implements ConfirmationPreviewInterface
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
				'content' => [
					'description' => $this->loc('PARAM_CONTENT'),
					'format' => 'multiline',
					'type' => ['string', 'null'],
				],
			],
			'required' => ['name', 'content'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'file' => [
					'properties' => [
						'EXISTS' => ['type' => 'boolean'],
						'NAME' => ['type' => 'string'],
						'PATH' => ['type' => 'string'],
						'SIZE' => ['type' => 'integer'],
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
			$this->loc('HINT_CONTENT'),
			$this->loc('HINT_STORAGE'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'name' => 'job-123.php',
			'content' => "<?php\n\necho 'ok';\n",
		];
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return list<array{label: string, value: string, type?: string, language?: string}>
	 */
	public function getConfirmationPreview(array $arguments): array
	{
		$content = $arguments['content'] ?? null;
		$fields = [
			[
				'label' => $this->loc('PREVIEW_NAME'),
				'type' => 'text',
				'value' => (string)($arguments['name'] ?? ''),
			],
		];

		if (is_string($content)) {
			$fields[] = [
				'label' => $this->loc('PREVIEW_CONTENT'),
				'language' => 'php',
				'type' => 'code',
				'value' => $content,
			];
		}

		return $fields;
	}

	protected function doExecute(array $params): array
	{
		$moduleId = defined('WD_AI') ? (string)WD_AI : 'webdebug.ai';

		if (!ModuleAccess::canUpdate($moduleId)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS'));
		}

		$name = trim((string)($params['name'] ?? ''));

		if ($name === '') {
			throw new CommandException($this->loc('ERROR_NAME'));
		}

		if (!array_key_exists('content', $params)) {
			throw new CommandException($this->loc('ERROR_CONTENT'));
		}

		$content = $params['content'];

		if ($content !== null && !is_string($content)) {
			throw new CommandException($this->loc('ERROR_CONTENT'));
		}

		$storage = new TempStorage(new ExternalStorage(new Options()));

		try {
			$file = $content === null
				? $storage->delete($name)
				: $storage->write($name, $content);
		} catch (InvalidArgumentException $error) {
			throw new CommandException($error->getMessage());
		}

		return ['file' => $file];
	}
}
