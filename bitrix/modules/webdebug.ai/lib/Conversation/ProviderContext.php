<?php

declare(strict_types=1);

namespace WD\AI\Conversation;

/**
 * Provider and model of the last user message.
 */
final class ProviderContext
{
	public function __construct(
		public readonly string $provider,
		public readonly string $model,
	) {
	}
}
