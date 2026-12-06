<?php

declare(strict_types=1);

namespace WD\AI\Protocol;

use WD\AI\Conversation\Conversation;
use WD\AI\Conversation\Store;

/**
 * Rebuilds the system prompt and provider context of a conversation for the
 * admin debug dialog.
 */
final class PromptPreview
{
	public function __construct(
		private readonly Store $store,
		private readonly SystemPrompt $systemPrompt,
	) {
	}

	/**
	 * @return array{system_prompt: string, messages_count: int}
	 */
	public function build(Conversation $conversation): array
	{
		$conversationId = $conversation->id;
		$userId = $conversation->userId;
		$messages = $this->store->getMessages($conversationId);
		$system = $conversation->systemPrompt;

		if ($system === '') {
			$system = $this->systemPrompt->build($userId, siteId: $conversation->siteId);
		}

		return [
			'messages_count' => count($messages),
			'system_prompt' => $system,
		];
	}
}
