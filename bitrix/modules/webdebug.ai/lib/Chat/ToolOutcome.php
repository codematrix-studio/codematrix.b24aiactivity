<?php

declare(strict_types=1);

namespace WD\AI\Chat;

use WD\AI\Conversation\PendingAction;

/**
 * Normalized outcome of tool calls in one step.
 */
final class ToolOutcome
{
	/**
	 * @param list<array<string, mixed>> $toolResults
	 * @param list<array<string, mixed>>|null $plan
	 */
	public function __construct(
		public readonly array $toolResults,
		public readonly bool $hasToolCall,
		public readonly bool $hasPlan,
		public readonly bool $hasQuestion,
		public readonly bool $hasMessage,
		public readonly ?string $finalText,
		public readonly ?string $errorText,
		public readonly ?array $plan,
		public readonly ?PendingAction $pending = null,
	) {
	}
}
