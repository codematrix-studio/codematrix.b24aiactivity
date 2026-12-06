<?php

declare(strict_types=1);

namespace WD\AI\Protocol;

use WD\AI\Bitrix\User;
use WD\AI\Permission\CommandPermissions;
use WD\AI\Setting\OptionRegistry;
use WD\AI\Setting\Options;

/**
 * Builds the system message of a chat request.
 *
 * Both the agent loop and the admin prompt preview use this builder, so the
 * preview always matches the real request.
 */
final class SystemPrompt
{
	public function __construct(
		private readonly Options $options,
		private readonly CommandPermissions $permissions,
		private readonly ContextBuilder $builder,
	) {
	}

	/**
	 * @param list<string>|null $enabledIds
	 * @param array<string, mixed> $overrides Option values used instead of the saved ones
	 * @return string
	 */
	public function build(
		int $userId,
		?array $enabledIds = null,
		string $siteId = '',
		array $overrides = [],
	): string {
		$enabledIds ??= $this->permissions->getEnabledIds($userId);
		$options = $overrides + $this->options->getAll($userId);
		$systemPrompt = trim((string)($options[OptionRegistry::SYSTEM_PROMPT] ?? ''));
		$knowledgeLevel = (string)($options[OptionRegistry::KNOWLEDGE_LEVEL] ?? '');

		return $this->builder->buildSystem(
			$systemPrompt,
			$enabledIds,
			$userId,
			$siteId,
			$knowledgeLevel,
			User::isAdmin($userId)
		);
	}
}
