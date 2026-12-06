<?php

declare(strict_types=1);

namespace WD\AI\Audit;

use RuntimeException;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Plugin\Api\Audit\AuditEvent;
use WD\AI\Plugin\PluginRegistry;
use WD\AI\Support\Json;

/**
 * Writes append-only security audit events.
 */
final class AuditRecorder implements AuditRecorderInterface
{
	public function __construct(
		private readonly ?PluginRegistry $plugins = null,
	) {
	}
	/**
	 * Record the start of a command attempt.
	 *
	 * @param array<mixed> $params
	 * @throws RuntimeException
	 * @return string Correlation ID of the attempt
	 */
	public function requested(
		ExecutionContext $context,
		string $commandId,
		string $mode,
		array $params,
	): string {
		$correlationId = bin2hex(random_bytes(16));

		$this->write($correlationId, $context, [
			'COMMAND_ID' => $commandId,
			'DURATION_MS' => 0,
			'ERROR' => null,
			'EVENT' => AuditEventType::CommandRequested->value,
			'MODE' => $mode,
			'REASON' => '',
			'REQUEST' => Json::encode([
				'command' => $commandId,
				'params' => $params,
			]),
			'RESULT' => null,
			'STAGE' => AuditStage::Start->value,
			'STATUS' => AuditStatus::Pending->value,
		]);

		return $correlationId;
	}

	/**
	 * Record a successful command execution.
	 *
	 * @param array<mixed> $result
	 * @throws RuntimeException
	 * @return void
	 */
	public function completed(
		string $correlationId,
		ExecutionContext $context,
		string $commandId,
		string $mode,
		array $result,
		int $startedAt,
	): void {
		$this->write($correlationId, $context, [
			'COMMAND_ID' => $commandId,
			'DURATION_MS' => self::durationMs($startedAt),
			'ERROR' => null,
			'EVENT' => AuditEventType::CommandCompleted->value,
			'MODE' => $mode,
			'REASON' => '',
			'REQUEST' => null,
			'RESULT' => Json::encode($result),
			'STAGE' => AuditStage::Execute->value,
			'STATUS' => AuditStatus::Success->value,
		]);
	}

	/**
	 * Record a command attempt refused before execution.
	 *
	 * @throws RuntimeException
	 * @return void
	 */
	public function denied(
		string $correlationId,
		ExecutionContext $context,
		string $commandId,
		string $mode,
		AuditStage $stage,
		AuditReason $reason,
		string $message,
		int $startedAt,
	): void {
		$this->write($correlationId, $context, [
			'COMMAND_ID' => $commandId,
			'DURATION_MS' => self::durationMs($startedAt),
			'ERROR' => $message,
			'EVENT' => AuditEventType::CommandDenied->value,
			'MODE' => $mode,
			'REASON' => $reason->value,
			'REQUEST' => null,
			'RESULT' => null,
			'STAGE' => $stage->value,
			'STATUS' => AuditStatus::Denied->value,
		]);
	}

	/**
	 * Record a command execution error.
	 *
	 * @throws RuntimeException
	 * @return void
	 */
	public function failed(
		string $correlationId,
		ExecutionContext $context,
		string $commandId,
		string $mode,
		AuditReason $reason,
		string $message,
		int $startedAt,
	): void {
		$this->write($correlationId, $context, [
			'COMMAND_ID' => $commandId,
			'DURATION_MS' => self::durationMs($startedAt),
			'ERROR' => $message,
			'EVENT' => AuditEventType::CommandFailed->value,
			'MODE' => $mode,
			'REASON' => $reason->value,
			'REQUEST' => null,
			'RESULT' => null,
			'STAGE' => AuditStage::Execute->value,
			'STATUS' => AuditStatus::Error->value,
		]);
	}

	/**
	 * @param array<string, mixed> $fields
	 * @throws RuntimeException
	 * @return void
	 */
	private function write(
		string $correlationId,
		ExecutionContext $context,
		array $fields,
	): void {
		$createdAt = new BxDateTime();
		$result = AuditTable::add([
			...$fields,
			'CONVERSATION_ID' => $context->conversationId,
			'CORRELATION_ID' => $correlationId,
			'CREATED_AT' => $createdAt,
			'SOURCE' => $context->source->value,
			'TASK_ID' => $context->taskId,
			'TOOL_CALL_ID' => $context->toolCallId,
			'USER_ID' => $context->userId,
		]);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to write audit log: ' . implode('; ', $result->getErrorMessages())
			);
		}

		$this->plugins?->dispatchAudit(new AuditEvent(
			id: (int)$result->getId(),
			correlationId: $correlationId,
			event: (string)($fields['EVENT'] ?? ''),
			status: (string)($fields['STATUS'] ?? ''),
			source: $context->source->value,
			userId: $context->userId,
			conversationId: $context->conversationId,
			taskId: $context->taskId,
			toolCallId: $context->toolCallId,
			commandId: (string)($fields['COMMAND_ID'] ?? ''),
			mode: (string)($fields['MODE'] ?? ''),
			stage: (string)($fields['STAGE'] ?? ''),
			reason: (string)($fields['REASON'] ?? ''),
			error: isset($fields['ERROR']) ? (string)$fields['ERROR'] : null,
			durationMs: (int)($fields['DURATION_MS'] ?? 0),
			createdAt: $createdAt->format('c'),
			request: $this->decode($fields['REQUEST'] ?? null),
			result: $this->decode($fields['RESULT'] ?? null),
		));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function decode(mixed $value): array
	{
		$decoded = Json::tryDecode(is_string($value) ? $value : '');

		return is_array($decoded) ? $decoded : [];
	}

	private static function durationMs(int $startedAt): int
	{
		return (int)round((hrtime(true) - $startedAt) / 1_000_000);
	}
}
