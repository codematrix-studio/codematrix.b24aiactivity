<?php

declare(strict_types=1);

namespace WD\AI\Security;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

use WD\AI\Audit\AuditReason;
use WD\AI\Audit\AuditRecorderInterface;
use WD\AI\Audit\AuditStage;
use WD\AI\Audit\ExecutionContext;
use WD\AI\Change\ChangeJournalInterface;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\Registry;
use WD\AI\Permission\CommandPermissions;
use WD\AI\Security\Exception\AccessDeniedException;
use WD\AI\Security\Exception\CommandNotFoundException;

/**
 * Security Gateway: the only entry point for command execution.
 *
 * Checks the command is registered, validates parameters and the execution
 * mode, runs the command and writes append-only audit events.
 */
final class Gateway
{
	private const MODES = [AbstractCommand::MODE_ACTION, AbstractCommand::MODE_PLAN];

	public function __construct(
		private readonly Registry $registry,
		private readonly AuditRecorderInterface $audit,
		private readonly CommandPermissions $permissions,
		private readonly ChangeJournalInterface $changes,
		private readonly WriteAccessInterface $writeAccess,
	) {
	}

	/**
	 * Execute a command.
	 *
	 * @param array<mixed> $params
	 * @throws AccessDeniedException
	 * @throws CommandNotFoundException
	 * @throws InvalidArgumentException
	 * @return array<mixed>
	 */
	public function execute(
		ExecutionContext $context,
		string $commandId,
		array $params,
		string $mode,
	): array {
		$startedAt = hrtime(true);
		$attempt = $this->prepare($context, $commandId, $params, $mode);
		$command = $attempt->command;
		$auditParams = $command === null ? [] : $command->getAuditParams($params);
		$correlationId = $this->audit->requested($context, $commandId, $mode, $auditParams);

		if (!$attempt->isSuccessful() || $command === null) {
			$this->deny(
				$correlationId,
				$context,
				$commandId,
				$mode,
				$attempt->stage ?? AuditStage::Registry,
				$attempt->reason ?? AuditReason::CommandError,
				$startedAt,
				$attempt->error ?? new RuntimeException('Command readiness check failed.')
			);
		}

		return $this->runPrepared(
			$context,
			$command,
			$commandId,
			$params,
			$mode,
			$correlationId,
			$startedAt
		);
	}

	/**
	 * Run the command pipeline and describe every step for debugging.
	 *
	 * A dry run stops after the checks and does not execute the command.
	 *
	 * @param array<mixed> $params
	 * @return array<string, mixed>
	 */
	public function debug(
		ExecutionContext $context,
		string $commandId,
		array $params,
		string $mode,
		bool $dryRun,
	): array {
		$startedAt = hrtime(true);
		$attempt = $this->prepare($context, $commandId, $params, $mode);
		$report = [
			'command' => $attempt->command === null
				? null
				: $this->registry->describe($attempt->command),
			'dry_run' => $dryRun,
			'error' => null,
			'mode' => $mode,
			'result' => null,
			'steps' => [],
			'user_id' => $context->userId,
		];

		foreach ($attempt->steps as $step) {
			$report['steps'][] = $this->debugStep($step, true);
		}

		if (!$attempt->isSuccessful() || $attempt->command === null) {
			$error = $attempt->error ?? new RuntimeException('Command readiness check failed.');

			return $this->debugFail(
				$report,
				$startedAt,
				$this->debugStepCode($attempt->stage ?? AuditStage::Registry),
				$error::class,
				$error->getMessage(),
				$attempt->error
			);
		}

		if ($dryRun) {
			$report['steps'][] = $this->debugStep('execute', null, 'Skipped: dry run.');

			return $this->debugFinish($report, $startedAt);
		}

		$runStartedAt = hrtime(true);
		$correlationId = $this->audit->requested(
			$context,
			$commandId,
			$mode,
			$attempt->command->getAuditParams($params)
		);

		try {
			$report['result'] = $this->runPrepared(
				$context,
				$attempt->command,
				$commandId,
				$params,
				$mode,
				$correlationId,
				$runStartedAt
			);
		} catch (Throwable $error) {
			return $this->debugFail(
				$report,
				$startedAt,
				'execute',
				$error::class,
				$error->getMessage(),
				$error
			);
		}

		$report['steps'][] = $this->debugStep('execute', true);

		return $this->debugFinish($report, $startedAt);
	}

	/**
	 * Run the readiness checks of a command.
	 *
	 * @param array<mixed> $params
	 * @return CommandAttempt
	 */
	private function prepare(
		ExecutionContext $context,
		string $commandId,
		array $params,
		string $mode,
	): CommandAttempt {
		$command = $this->registry->get($commandId);

		if ($command === null) {
			return new CommandAttempt(
				null,
				[],
				new CommandNotFoundException("Command `{$commandId}` is not registered."),
				AuditStage::Registry,
				AuditReason::NotRegistered
			);
		}

		$steps = ['registered'];

		if (!$this->permissions->isEnabled($context->userId, $commandId)) {
			return new CommandAttempt(
				$command,
				$steps,
				new AccessDeniedException("Command `{$commandId}` is disabled for the current user."),
				AuditStage::Permission,
				AuditReason::Disabled
			);
		}

		$steps[] = 'permissions';

		if (!in_array($mode, self::MODES, true)) {
			return new CommandAttempt(
				$command,
				$steps,
				new InvalidArgumentException("Unknown execution mode `{$mode}`."),
				AuditStage::Mode,
				AuditReason::InvalidMode
			);
		}

		if ($command->isMutating() && $mode !== AbstractCommand::MODE_ACTION) {
			return new CommandAttempt(
				$command,
				$steps,
				new AccessDeniedException('Command is not allowed in plan mode.'),
				AuditStage::Mode,
				AuditReason::PlanMode
			);
		}

		$steps[] = 'mode';

		if ($command->isMutating() && !$this->writeAccess->canWrite()) {
			return new CommandAttempt(
				$command,
				$steps,
				new AccessDeniedException('Mutating commands require write access to the module.'),
				AuditStage::Write,
				AuditReason::AccessDenied
			);
		}

		$steps[] = 'write';
		$errors = Validator::validate($params, $command->getParameters());

		if ($errors !== []) {
			return new CommandAttempt(
				$command,
				$steps,
				new InvalidArgumentException('Invalid parameters: ' . implode('; ', $errors)),
				AuditStage::Params,
				AuditReason::InvalidParams
			);
		}

		$steps[] = 'params';

		return new CommandAttempt($command, $steps);
	}

	/**
	 * Execute a prepared command and write audit events.
	 *
	 * @param array<mixed> $params
	 * @throws Throwable
	 * @return array<mixed>
	 */
	private function runPrepared(
		ExecutionContext $context,
		AbstractCommand $command,
		string $commandId,
		array $params,
		string $mode,
		string $correlationId,
		int $startedAt,
	): array {
		$changeId = $command->isMutating()
			? $this->changes->started(
				$context,
				$commandId,
				$command->getAuditParams($params),
				$mode,
				$correlationId
			)
			: null;

		try {
			$result = $command->execute($params, $mode);
		} catch (CommandAccessDeniedException | AccessDeniedException $error) {
			if ($changeId !== null) {
				$this->changes->failed($changeId, $error->getMessage());
			}

			$this->audit->failed(
				$correlationId,
				$context,
				$commandId,
				$mode,
				AuditReason::AccessDenied,
				$error->getMessage(),
				$startedAt
			);

			throw $error;
		} catch (Throwable $error) {
			if ($changeId !== null) {
				$this->changes->failed($changeId, $error->getMessage());
			}

			$this->audit->failed(
				$correlationId,
				$context,
				$commandId,
				$mode,
				AuditReason::CommandError,
				$error->getMessage(),
				$startedAt
			);

			throw $error;
		}

		$auditResult = $command->getAuditResult($result);

		if ($changeId !== null) {
			$this->changes->completed($changeId, $auditResult);
		}

		$this->audit->completed(
			$correlationId,
			$context,
			$commandId,
			$mode,
			$auditResult,
			$startedAt
		);

		return $result;
	}

	/**
	 * Record a refused attempt and throw the original error.
	 *
	 * @throws Throwable
	 * @return never
	 */
	private function deny(
		string $correlationId,
		ExecutionContext $context,
		string $commandId,
		string $mode,
		AuditStage $stage,
		AuditReason $reason,
		int $startedAt,
		Throwable $error,
	): never {
		$this->audit->denied(
			$correlationId,
			$context,
			$commandId,
			$mode,
			$stage,
			$reason,
			$error->getMessage(),
			$startedAt
		);

		throw $error;
	}

	/**
	 * Get the debug step code of an audit stage.
	 * @return string
	 */
	private function debugStepCode(AuditStage $stage): string
	{
		return match ($stage) {
			AuditStage::Registry => 'registered',
			AuditStage::Permission => 'permissions',
			AuditStage::Mode => 'mode',
			AuditStage::Write => 'write',
			AuditStage::Params => 'params',
			default => 'execute',
		};
	}

	/**
	 * Append a successful or skipped step to the report.
	 *
	 * @return array{code: string, message: string, ok: bool|null}
	 */
	private function debugStep(string $code, ?bool $ok, string $message = ''): array
	{
		return [
			'code' => $code,
			'message' => $message,
			'ok' => $ok,
		];
	}

	/**
	 * Finish the report with a failed step.
	 *
	 * @param array<string, mixed> $report
	 * @return array<string, mixed>
	 */
	private function debugFail(
		array $report,
		int $startedAt,
		string $step,
		string $type,
		string $message,
		?Throwable $error = null,
	): array {
		$report['steps'][] = $this->debugStep($step, false, $message);
		$report['error'] = [
			'file' => $error?->getFile() ?? '',
			'line' => $error?->getLine() ?? 0,
			'message' => $message,
			'type' => $type,
		];

		return $this->debugFinish($report, $startedAt);
	}

	/**
	 * Add the elapsed time to the report.
	 *
	 * @param array<string, mixed> $report
	 * @return array<string, mixed>
	 */
	private function debugFinish(array $report, int $startedAt): array
	{
		$report['duration_ms'] = round((hrtime(true) - $startedAt) / 1_000_000, 2);

		return $report;
	}
}
