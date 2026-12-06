<?php

declare(strict_types=1);

namespace WD\AI\Conversation;

/**
 * Stored conversation message.
 */
final class Message
{
	/**
	 * @param array<string, mixed> $content
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $role,
		public readonly string $type,
		public readonly array $content,
		public readonly string $toolCallId,
		public readonly string $provider,
		public readonly string $model,
		public readonly ?string $createdAt,
		public readonly int $providerLogId = 0,
	) {
	}

	/**
	 * Convert the message to the API and storage format.
	 * @return array<string, mixed>
	 */
	public function toArray(): array
	{
		return [
			'content' => $this->content,
			'created_at' => $this->createdAt,
			'id' => $this->id,
			'model' => $this->model,
			'provider_log_id' => $this->providerLogId,
			'provider' => $this->provider,
			'role' => $this->role,
			'tool_call_id' => $this->toolCallId,
			'type' => $this->type,
		];
	}
}
