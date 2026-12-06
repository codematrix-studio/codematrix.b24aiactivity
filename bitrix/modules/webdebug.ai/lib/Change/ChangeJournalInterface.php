<?php

declare(strict_types=1);

namespace WD\AI\Change;

use WD\AI\Audit\ExecutionContext;

/**
 * Change journal contract for the command gateway.
 */
interface ChangeJournalInterface
{
	/**
	 * @param array<string, mixed> $params
	 * @return int|null
	 */
	public function started(
		ExecutionContext $context,
		string $commandId,
		array $params,
		string $mode,
		string $correlationId,
	): ?int;

	/**
	 * @param array<string, mixed> $result
	 * @return void
	 */
	public function completed(int $changeId, array $result): void;

	/**
	 * @return void
	 */
	public function failed(int $changeId, string $error): void;
}
