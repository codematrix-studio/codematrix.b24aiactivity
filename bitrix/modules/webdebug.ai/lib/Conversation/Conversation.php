<?php

declare(strict_types=1);

namespace WD\AI\Conversation;

/**
 * Conversation with metadata and, optionally, its messages.
 */
final class Conversation
{
	/**
	 * @param list<string> $approvals
	 * @param list<Message> $messages
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $userId,
		public readonly string $title,
		public readonly string $mode,
		public readonly string $instanceId,
		public readonly string $siteId,
		public readonly string $confirm,
		public readonly array $approvals,
		public readonly bool $archived,
		public readonly bool $pinned,
		public readonly ?string $createdAt,
		public readonly ?string $updatedAt,
		public readonly array $messages = [],
		public readonly int $userCount = 0,
		public readonly int $assistantCount = 0,
		public readonly ?int $messageId = null,
		public readonly string $snippet = '',
		public readonly string $systemPrompt = '',
	) {
	}

	/**
	 * @param list<Message> $messages
	 * @return self
	 */
	public function withMessages(array $messages): self
	{
		return new self(
			$this->id,
			$this->userId,
			$this->title,
			$this->mode,
			$this->instanceId,
			$this->siteId,
			$this->confirm,
			$this->approvals,
			$this->archived,
			$this->pinned,
			$this->createdAt,
			$this->updatedAt,
			$messages,
			$this->userCount,
			$this->assistantCount,
			$this->messageId,
			$this->snippet,
			$this->systemPrompt
		);
	}

	/**
	 * @return self
	 */
	public function withMessageCounts(int $userCount, int $assistantCount): self
	{
		return new self(
			$this->id,
			$this->userId,
			$this->title,
			$this->mode,
			$this->instanceId,
			$this->siteId,
			$this->confirm,
			$this->approvals,
			$this->archived,
			$this->pinned,
			$this->createdAt,
			$this->updatedAt,
			$this->messages,
			$userCount,
			$assistantCount,
			$this->messageId,
			$this->snippet,
			$this->systemPrompt
		);
	}

	/**
	 * @return self
	 */
	public function withSearchMatch(?int $messageId, string $snippet): self
	{
		return new self(
			$this->id,
			$this->userId,
			$this->title,
			$this->mode,
			$this->instanceId,
			$this->siteId,
			$this->confirm,
			$this->approvals,
			$this->archived,
			$this->pinned,
			$this->createdAt,
			$this->updatedAt,
			$this->messages,
			$this->userCount,
			$this->assistantCount,
			$messageId,
			$snippet
		);
	}

	/**
	 * Convert the conversation to the API format.
	 *
	 * @param bool $includeMessages Include the message list
	 * @return array<string, mixed>
	 */
	public function toArray(bool $includeMessages = false): array
	{
		$data = [
			'approvals' => $this->approvals,
			'archived' => $this->archived,
			'assistant_count' => $this->assistantCount,
			'confirm' => $this->confirm,
			'created_at' => $this->createdAt,
			'updated_at' => $this->updatedAt,
			'id' => $this->id,
			'instance_id' => $this->instanceId,
			'mode' => $this->mode,
			'site_id' => $this->siteId,
			'pinned' => $this->pinned,
			'title' => $this->title,
			'user_count' => $this->userCount,
			'user_id' => $this->userId,
		];

		if ($this->messageId !== null || $this->snippet !== '') {
			$data['message_id'] = $this->messageId;
			$data['snippet'] = $this->snippet;
		}

		if ($includeMessages) {
			$data['messages'] = array_map(
				static fn(Message $message): array => $message->toArray(),
				$this->messages
			);
			$data['system_prompt'] = $this->systemPrompt;
		}

		return $data;
	}
}
