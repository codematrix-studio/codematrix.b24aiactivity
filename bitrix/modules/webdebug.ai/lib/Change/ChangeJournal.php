<?php

declare(strict_types=1);

namespace WD\AI\Change;

use RuntimeException;
use Throwable;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Audit\ExecutionContext;
use WD\AI\Plugin\Api\Change\ChangeEvent;
use WD\AI\Plugin\PluginRegistry;
use WD\AI\Command\File\FileData;
use WD\AI\Support\Json;

/**
 * Writes the change journal and file snapshots.
 *
 * Journal failures must never break the actual command, so all public methods
 * catch their own errors.
 */
final class ChangeJournal implements ChangeJournalInterface
{
	private const FILE_COMMANDS = [
		'file:create',
		'file:delete',
		'file:edit',
	];

	/** @var array<int, array<string, mixed>> */
	private array $runs = [];

	public function __construct(
		private readonly RevisionStorage $storage,
		private readonly ?PluginRegistry $plugins = null,
	) {
	}

	/**
	 * Start a journal entry before a mutating command runs.
	 *
	 * @param array<string, mixed> $params
	 * @return int|null
	 */
	public function started(
		ExecutionContext $context,
		string $commandId,
		array $params,
		string $mode,
		string $correlationId,
	): ?int {
		try {
			$createdAt = new BxDateTime();
			$result = ChangeTable::add([
				'COMMAND_ID' => $commandId,
				'CONVERSATION_ID' => $context->conversationId,
				'CORRELATION_ID' => $correlationId,
				'CREATED_AT' => $createdAt,
				'FINISHED_AT' => null,
				'MODE' => $mode,
				'REQUEST_JSON' => Json::encode($params),
				'REVERTIBLE' => 'N',
				'SITE_ID' => defined('SITE_ID') ? (string)SITE_ID : '',
				'SOURCE' => $context->source->value,
				'STATUS' => ChangeStatus::Started->value,
				'TASK_ID' => $context->taskId,
				'TOOL_CALL_ID' => $context->toolCallId,
				'USER_ID' => $context->userId,
			]);

			if (!$result->isSuccess()) {
				$this->logMessage('Cannot create a change journal entry.');
				return null;
			}

			$changeId = (int)$result->getId();
			$this->runs[$changeId] = [
				'command' => $commandId,
				'conversation_id' => $context->conversationId,
				'correlation_id' => $correlationId,
				'created_at' => $createdAt->format('c'),
				'params' => $params,
				'site_id' => defined('SITE_ID') ? (string)SITE_ID : '',
				'source' => $context->source->value,
				'task_id' => $context->taskId,
				'tool_call_id' => $context->toolCallId,
				'user_id' => $context->userId,
				'revision_id' => null,
				'revision_error' => '',
				'revertible' => false,
			];

			if (in_array($commandId, self::FILE_COMMANDS, true)) {
				$this->captureRevision($changeId);
			}

			$this->dispatchStarted($changeId);

			return $changeId;
		} catch (Throwable $error) {
			$this->logError($error);
			return null;
		}
	}

	/**
	 * Finish a journal entry after a successful command.
	 *
	 * @param array<string, mixed> $result
	 * @return void
	 */
	public function completed(int $changeId, array $result): void
	{
		$run = $this->runs[$changeId] ?? null;

		if ($run === null) {
			return;
		}

		try {
			if (is_int($run['revision_id'] ?? null)) {
				$this->captureAfter($changeId, $run);
				$run = $this->runs[$changeId] ?? $run;
			}

			$revertible = $this->isRevertible($run);

			$finishedAt = new BxDateTime();
			ChangeTable::update($changeId, [
				'FINISHED_AT' => $finishedAt,
				'RESULT_JSON' => Json::encode($result),
				'REVERTIBLE' => $revertible ? 'Y' : 'N',
				'STORAGE_ERROR' => (string)($run['revision_error'] ?? ''),
				'STATUS' => ChangeStatus::Success->value,
			]);
			$this->dispatchCompleted($changeId, $run, $result, $revertible, $finishedAt);
		} catch (Throwable $error) {
			$this->logError($error);
			$this->markStorageError($changeId, $error->getMessage());
		} finally {
			unset($this->runs[$changeId]);
		}
	}

	/**
	 * Finish a journal entry after a failed command.
	 *
	 * @return void
	 */
	public function failed(int $changeId, string $error): void
	{
		try {
			$finishedAt = new BxDateTime();
			ChangeTable::update($changeId, [
				'ERROR' => $error,
				'FINISHED_AT' => $finishedAt,
				'STATUS' => ChangeStatus::Failed->value,
			]);
			$this->dispatchFailed($changeId, $error, $finishedAt);
		} catch (Throwable $exception) {
			$this->logError($exception);
		} finally {
			unset($this->runs[$changeId]);
		}
	}

	/**
	 * Capture the file state before the command.
	 *
	 * @return void
	 */
	private function captureRevision(int $changeId): void
	{
		$run = $this->runs[$changeId] ?? null;

		if ($run === null) {
			return;
		}

		try {
			$path = trim((string)($run['params']['path'] ?? ''));

			if ($path === '') {
				return;
			}

			$command = (string)$run['command'];
			$absolute = $command === 'file:create'
				? FileData::resolveTarget($path)
				: FileData::resolveExisting($path);
			$root = FileData::documentRoot();
			$scope = $this->scope($absolute, $root);
			$storedPath = $scope === RevisionScope::Site
				? FileData::relative($absolute)
				: $absolute;
			$before = null;

			if (is_file($absolute)) {
				FileData::assertReadAllowed($absolute);

				if (!FileData::can('fm_view_file', $absolute)) {
					throw new RuntimeException('Cannot read the file for a revision snapshot.');
				}

				$before = $this->snapshotFile($absolute);
			}

			$binary = $before['binary'] ?? false;

			$result = FileRevisionTable::add([
				'AFTER_HASH' => '',
				'AFTER_SIZE' => 0,
				'AFTER_STORED' => 'N',
				'BEFORE_HASH' => (string)($before['hash'] ?? ''),
				'BEFORE_SIZE' => (int)($before['size'] ?? 0),
				'BEFORE_STORED' => ($before['stored'] ?? false) ? 'Y' : 'N',
				'CHANGE_ID' => $changeId,
				'CREATED_AT' => new BxDateTime(),
				'IS_BINARY' => $binary ? 'Y' : 'N',
				'PATH' => $storedPath,
				'SCOPE' => $scope->value,
				'SITE_ROOT_HASH' => sha1($root),
				'STORAGE_ROOT' => $this->storage->getConfiguredRoot(),
			]);

			if (!$result->isSuccess()) {
				$run['revision_error'] = 'Cannot create a file revision.';
				$this->runs[$changeId] = $run;
				return;
			}

			$run['revision_id'] = (int)$result->getId();
			$run['before'] = $before;
			$run['revision_error'] = (string)($before['error'] ?? '');
			$this->runs[$changeId] = $run;
		} catch (Throwable $error) {
			$run['revision_error'] = $error->getMessage();
			$this->runs[$changeId] = $run;
		}
	}

	/**
	 * Capture the file state after the command.
	 *
	 * @param array<string, mixed> $run
	 * @return void
	 */
	private function captureAfter(int $changeId, array $run): void
	{
		$command = (string)$run['command'];

		if ($command === 'file:delete') {
			return;
		}

		$path = trim((string)($run['params']['path'] ?? ''));

		if ($path === '') {
			return;
		}

		$absolute = FileData::resolveExisting($path);
		$after = $this->snapshotFile($absolute);
		$before = is_array($run['before'] ?? null) ? $run['before'] : null;
		$binary = (bool)($before['binary'] ?? false) || (bool)($after['binary'] ?? false);
		$error = (string)($run['revision_error'] ?? '');

		if (($after['error'] ?? '') !== '') {
			$error = trim($error . ' ' . $after['error']);
		}

		$updateResult = FileRevisionTable::update((int)$run['revision_id'], [
			'AFTER_HASH' => (string)($after['hash'] ?? ''),
			'AFTER_SIZE' => (int)($after['size'] ?? 0),
			'AFTER_STORED' => ($after['stored'] ?? false) ? 'Y' : 'N',
			'IS_BINARY' => $binary ? 'Y' : 'N',
		]);

		if (!$updateResult->isSuccess()) {
			$error = trim($error . ' Cannot update the file revision.');
		}
		$run['after'] = $after;
		$run['revision_error'] = $error;
		$this->runs[$changeId] = $run;
	}

	/**
	 * @return array{binary: bool, error: string, hash: string, size: int, stored: bool}|null
	 */
	private function snapshotFile(string $absolute): ?array
	{
		$size = filesize($absolute);

		if ($size === false) {
			return null;
		}

		if ($size <= RevisionStorage::MAX_CONTENT_SIZE) {
			$content = file_get_contents($absolute);

			if ($content === false) {
				return null;
			}

			return $this->storage->store($content);
		}

		$hash = hash_file('sha256', $absolute);

		return [
			'binary' => false,
			'error' => $hash === false ? 'Cannot read the file hash.' : '',
			'hash' => $hash === false ? '' : $hash,
			'size' => $size,
			'stored' => false,
		];
	}

	/**
	 * @param array<string, mixed> $run
	 */
	private function isRevertible(array $run): bool
	{
		if ((string)($run['revision_error'] ?? '') !== '') {
			return false;
		}

		$revisionId = $run['revision_id'] ?? null;

		if (!is_int($revisionId)) {
			return false;
		}

		$row = FileRevisionTable::query()
			->setSelect([
				'AFTER_STORED',
				'AFTER_HASH',
				'BEFORE_STORED',
				'BEFORE_HASH',
			])
			->setFilter(['=ID' => $revisionId])
			->setLimit(1)
			->fetch();

		if (!is_array($row)) {
			return false;
		}

		$beforeStored = (string)($row['BEFORE_STORED'] ?? 'N') === 'Y'
			&& (string)($row['BEFORE_HASH'] ?? '') !== '';
		$afterStored = (string)($row['AFTER_STORED'] ?? 'N') === 'Y'
			&& (string)($row['AFTER_HASH'] ?? '') !== '';
		$beforeExists = (string)($row['BEFORE_HASH'] ?? '') !== '';
		$afterExists = (string)($row['AFTER_HASH'] ?? '') !== '';
		$command = (string)($run['command'] ?? '');

		return match ($command) {
			'file:delete' => $beforeStored,
			'file:create' => $beforeExists ? $beforeStored && $afterStored : $afterStored,
			'file:edit' => $beforeStored && $afterStored,
			default => false,
		};
	}

	private function scope(string $absolute, string $root): RevisionScope
	{
		return $absolute !== $root && str_starts_with($absolute, $root . DIRECTORY_SEPARATOR)
			? RevisionScope::Site
			: RevisionScope::Shared;
	}

	private function dispatchStarted(int $changeId): void
	{
		$run = $this->runs[$changeId] ?? null;

		if ($run === null || $this->plugins === null) {
			return;
		}

		$this->plugins->dispatchChange(new ChangeEvent(
			id: $changeId,
			correlationId: (string)($run['correlation_id'] ?? ''),
			commandId: (string)($run['command'] ?? ''),
			status: ChangeStatus::Started->value,
			source: (string)($run['source'] ?? ''),
			userId: (int)($run['user_id'] ?? 0),
			siteId: (string)($run['site_id'] ?? ''),
			conversationId: (int)($run['conversation_id'] ?? 0),
			taskId: (int)($run['task_id'] ?? 0),
			toolCallId: (string)($run['tool_call_id'] ?? ''),
			createdAt: (string)($run['created_at'] ?? ''),
			finishedAt: null,
			error: null,
			storageError: '',
			revertible: false,
			request: is_array($run['params'] ?? null) ? $run['params'] : [],
		));
	}

	/**
	 * @param array<string, mixed> $run
	 * @param array<string, mixed> $result
	 */
	private function dispatchCompleted(
		int $changeId,
		array $run,
		array $result,
		bool $revertible,
		BxDateTime $finishedAt,
	): void {
		if ($this->plugins === null) {
			return;
		}

		$this->plugins->dispatchChange(new ChangeEvent(
			id: $changeId,
			correlationId: (string)($run['correlation_id'] ?? ''),
			commandId: (string)($run['command'] ?? ''),
			status: ChangeStatus::Success->value,
			source: (string)($run['source'] ?? ''),
			userId: (int)($run['user_id'] ?? 0),
			siteId: (string)($run['site_id'] ?? ''),
			conversationId: (int)($run['conversation_id'] ?? 0),
			taskId: (int)($run['task_id'] ?? 0),
			toolCallId: (string)($run['tool_call_id'] ?? ''),
			createdAt: (string)($run['created_at'] ?? ''),
			finishedAt: $finishedAt->format('c'),
			error: null,
			storageError: (string)($run['revision_error'] ?? ''),
			revertible: $revertible,
			request: is_array($run['params'] ?? null) ? $run['params'] : [],
			result: $result,
		));
	}

	private function dispatchFailed(int $changeId, string $error, BxDateTime $finishedAt): void
	{
		$run = $this->runs[$changeId] ?? null;

		if ($run === null || $this->plugins === null) {
			return;
		}

		$this->plugins->dispatchChange(new ChangeEvent(
			id: $changeId,
			correlationId: (string)($run['correlation_id'] ?? ''),
			commandId: (string)($run['command'] ?? ''),
			status: ChangeStatus::Failed->value,
			source: (string)($run['source'] ?? ''),
			userId: (int)($run['user_id'] ?? 0),
			siteId: (string)($run['site_id'] ?? ''),
			conversationId: (int)($run['conversation_id'] ?? 0),
			taskId: (int)($run['task_id'] ?? 0),
			toolCallId: (string)($run['tool_call_id'] ?? ''),
			createdAt: (string)($run['created_at'] ?? ''),
			finishedAt: $finishedAt->format('c'),
			error: $error,
			storageError: '',
			revertible: false,
			request: is_array($run['params'] ?? null) ? $run['params'] : [],
		));
	}

	private function markStorageError(int $changeId, string $message): void
	{
		try {
			ChangeTable::update($changeId, [
				'FINISHED_AT' => new BxDateTime(),
				'REVERTIBLE' => 'N',
				'STATUS' => ChangeStatus::Success->value,
				'STORAGE_ERROR' => $message,
			]);
		} catch (Throwable $error) {
			$this->logError($error);
		}
	}

	private function logError(Throwable $error): void
	{
		$this->logMessage($error->getMessage());
	}

	private function logMessage(string $message): void
	{
		if (function_exists('AddMessage2Log')) {
			\AddMessage2Log($message, 'webdebug.ai');
		}
	}
}
