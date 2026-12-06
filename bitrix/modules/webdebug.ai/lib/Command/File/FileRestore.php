<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Change\ChangeTable;
use WD\AI\Change\FileRevisionTable;
use WD\AI\Change\RevisionStorage;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ConfirmationPreviewInterface;
use WD\AI\Command\MutatingCommand;
use WD\AI\Setting\Options;

#[MutatingCommand(id: 'file:restore')]
final class FileRestore extends AbstractCommand implements ConfirmationPreviewInterface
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
				'change_id' => [
					'description' => $this->loc('PARAM_CHANGE_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['change_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'change' => [
					'additionalProperties' => true,
					'type' => 'object',
				],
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
			$this->loc('HINT_CONFLICT'),
			$this->loc('HINT_REVERTIBLE'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['change_id' => 1];
	}

	/**
	 * @param array<string, mixed> $arguments
	 * @return list<array{label: string, value: string, type?: string}>
	 */
	public function getConfirmationPreview(array $arguments): array
	{
		return [
			[
				'label' => $this->loc('PREVIEW_CHANGE_ID'),
				'type' => 'text',
				'value' => (string)($arguments['change_id'] ?? ''),
			],
		];
	}

	protected function doExecute(array $params): array
	{
		$changeId = (int)($params['change_id'] ?? 0);
		$change = ChangeTable::query()
			->setSelect([
				'ID',
				'REVERTED_AT',
				'REVERTIBLE',
				'STATUS',
				'USER_ID',
			])
			->setFilter(['=ID' => $changeId])
			->setLimit(1)
			->fetch();

		if (!is_array($change)) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND'));
		}

		if ((string)($change['STATUS'] ?? '') !== 'success') {
			throw new CommandException($this->loc('ERROR_NOT_SUCCESS'));
		}

		if ((string)($change['REVERTIBLE'] ?? 'N') !== 'Y') {
			throw new CommandException($this->loc('ERROR_NOT_REVERTIBLE'));
		}

		if (($change['REVERTED_AT'] ?? null) !== null) {
			throw new CommandException($this->loc('ERROR_ALREADY_REVERTED'));
		}

		$userId = UserHelper::getId() ?? 0;

		if (!UserHelper::isAdmin() && (int)($change['USER_ID'] ?? 0) !== $userId) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$revision = FileRevisionTable::query()
			->setSelect([
				'AFTER_HASH',
				'BEFORE_HASH',
				'BEFORE_STORED',
				'CHANGE_ID',
				'ID',
				'PATH',
				'SCOPE',
				'SITE_ROOT_HASH',
				'STORAGE_ROOT',
			])
			->setFilter(['=CHANGE_ID' => $changeId])
			->setLimit(1)
			->fetch();

		if (!is_array($revision)) {
			throw new CommandException($this->loc('ERROR_NOT_FILE'));
		}

		if ((string)($revision['SCOPE'] ?? '') !== 'site') {
			throw new CommandException($this->loc('ERROR_SCOPE'));
		}

		$root = FileData::documentRoot();

		if ((string)($revision['SITE_ROOT_HASH'] ?? '') !== sha1($root)) {
			throw new CommandException($this->loc('ERROR_SITE'));
		}

		$path = (string)($revision['PATH'] ?? '');
		$absolute = FileData::resolveTarget($path);
		FileData::assertWriteAllowed($absolute);

		if (FileData::isSymlink($path)) {
			throw new CommandException($this->loc('ERROR_SYMLINK'));
		}

		$afterHash = (string)($revision['AFTER_HASH'] ?? '');
		$currentHash = is_file($absolute) ? hash_file('sha256', $absolute) : '';
		$currentHash = $currentHash === false ? '' : $currentHash;

		if ($currentHash !== $afterHash) {
			throw new CommandException($this->loc('ERROR_CONFLICT'));
		}

		$beforeHash = (string)($revision['BEFORE_HASH'] ?? '');
		$action = $beforeHash === ''
			? $this->deleteCreatedFile($absolute)
			: $this->restoreFile($absolute, $revision);

		ChangeTable::update($changeId, [
			'REVERTED_AT' => new BxDateTime(),
			'REVERTIBLE' => 'N',
		]);

		return [
			'change' => [
				'ID' => $changeId,
				'REVERTED' => true,
			],
			'file' => [
				'ACTION' => $action,
				'HASH' => is_file($absolute) ? hash_file('sha256', $absolute) : null,
				'PATH' => $path,
			],
		];
	}

	private function deleteCreatedFile(string $absolute): string
	{
		if (!is_file($absolute)) {
			throw new CommandException($this->loc('ERROR_CONFLICT'));
		}

		if (!FileData::can('fm_delete_file', $absolute)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS'));
		}

		if (!is_writable(dirname($absolute))) {
			throw new CommandException($this->loc('ERROR_WRITABLE'));
		}

		if (!unlink($absolute)) {
			throw new CommandException($this->loc('ERROR_DELETE'));
		}

		return 'deleted';
	}

	/**
	 * @param array<string, mixed> $revision
	 */
	private function restoreFile(string $absolute, array $revision): string
	{
		if ((string)($revision['BEFORE_STORED'] ?? 'N') !== 'Y') {
			throw new CommandException($this->loc('ERROR_NOT_STORED'));
		}

		$content = (new RevisionStorage(new Options()))->read(
			(string)($revision['STORAGE_ROOT'] ?? ''),
			(string)($revision['BEFORE_HASH'] ?? '')
		);

		if (PhpSyntax::isPhpPath($absolute)) {
			$errors = PhpSyntax::lint($content);

			if ($errors !== []) {
				throw new CommandException($this->loc('ERROR_SYNTAX', [
					'#LINE#' => $errors[0]['line'],
					'#MESSAGE#' => $errors[0]['message'],
				]));
			}
		}

		$exists = is_file($absolute);
		$operation = $exists ? 'fm_edit_existent_file' : 'fm_create_new_file';

		if (!FileData::can($operation, $absolute)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS'));
		}

		if ($exists && !is_writable($absolute)) {
			throw new CommandException($this->loc('ERROR_WRITABLE'));
		}

		if (!$exists && !is_writable(dirname($absolute))) {
			throw new CommandException($this->loc('ERROR_WRITABLE'));
		}

		if (file_put_contents($absolute, $content, LOCK_EX) === false) {
			throw new CommandException($this->loc('ERROR_WRITE'));
		}

		return 'restored';
	}
}
