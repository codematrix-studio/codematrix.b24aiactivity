<?php

declare(strict_types=1);

namespace WD\AI\Provider;

/**
 * Normalized provider response.
 */
final class Response
{
	/**
	 * @param list<array{id: string, name: string, arguments: array<mixed>}> $toolCalls
	 * @param array{input: int, output: int, total: int} $usage
	 * @param array<string, mixed> $raw
	 */
	public function __construct(
		public readonly string $text,
		public readonly array $toolCalls,
		public readonly array $usage,
		public readonly string $finishReason,
		public readonly array $raw,
		public readonly string $reasoningContent = '',
		public readonly int $logId = 0,
	) {
	}

	public function withLogId(int $logId): self
	{
		return new self(
			$this->text,
			$this->toolCalls,
			$this->usage,
			$this->finishReason,
			$this->raw,
			$this->reasoningContent,
			$logId
		);
	}
}
