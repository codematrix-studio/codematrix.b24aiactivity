<?php

declare(strict_types=1);

namespace WD\AI\Audit;

/**
 * Audit event writer contract.
 */
interface AuditRecorderInterface
{
	/**
	 * @param array<mixed> $params
	 * @return string Correlation ID of the attempt
	 */
	public function requested(
		ExecutionContext $context,
		string $commandId,
		string $mode,
		array $params,
	): string;

	/**
	 * @param array<mixed> $result
	 * @return void
	 */
	public function completed(
		string $correlationId,
		ExecutionContext $context,
		string $commandId,
		string $mode,
		array $result,
		int $startedAt,
	): void;

	/**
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
	): void;

	/**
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
	): void;
}
