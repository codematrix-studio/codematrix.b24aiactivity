<?php

declare(strict_types=1);

namespace WD\AI\Conversation;

/**
 * Result of forking a conversation.
 */
final class ForkResult
{
	public function __construct(
		public readonly int $id,
		public readonly string $prompt,
	) {
	}

	/**
	 * Convert the result to the API format.
	 * @return array{id: int, prompt: string}
	 */
	public function toArray(): array
	{
		return [
			'id' => $this->id,
			'prompt' => $this->prompt,
		];
	}
}
