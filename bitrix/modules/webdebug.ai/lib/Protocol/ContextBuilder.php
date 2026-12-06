<?php

declare(strict_types=1);

namespace WD\AI\Protocol;

use WD\AI\Bitrix\Site as SiteHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\PromptCatalog;
use WD\AI\Conversation\Store;
use WD\AI\Localization\Loc;
use WD\AI\Plugin\Api\Prompt\PromptSection;
use WD\AI\Plugin\PluginRegistry;
use WD\AI\Skill\Catalog as SkillCatalog;

/**
 * Builds the provider message list from the system prompt and the stored
 * conversation messages.
 *
 * With native tool support a command call is sent as an assistant message with
 * `tool_calls` and the result as a `tool` message; otherwise the same data is
 * sent as plain text.
 */
final class ContextBuilder
{
	public function __construct(
		private readonly PromptCatalog $catalog,
		private readonly SkillCatalog $skillCatalog,
		private readonly ?PluginRegistry $plugins = null,
	) {
	}

	/**
	 * Build the provider messages.
	 *
	 * @param list<array<string, mixed>> $messages Stored conversation messages
	 * @param list<string>|null $enabledIds Command IDs allowed for the user, null means all
	 * @return list<array<string, mixed>>
	 */
	public function build(
		string $systemPrompt,
		array $messages,
		bool $nativeTools = true,
		?array $enabledIds = null,
		bool $requiresReasoning = false,
		int $userId = 0,
		string $knowledgeLevel = '',
		bool $isAdmin = false,
	): array {
		return $this->buildWithSystem(
			$this->buildSystem($systemPrompt, $enabledIds, $userId, knowledgeLevel: $knowledgeLevel, isAdmin: $isAdmin),
			$messages,
			$nativeTools,
			$requiresReasoning
		);
	}

	/**
	 * Build provider messages from an already prepared system message.
	 *
	 * @param list<array<string, mixed>> $messages Stored conversation messages
	 * @return list<array<string, mixed>>
	 */
	public function buildWithSystem(
		string $system,
		array $messages,
		bool $nativeTools = true,
		bool $requiresReasoning = false,
	): array {
		$result = [
			[
				'content' => $system,
				'role' => 'system',
			],
		];
		$toolCalls = [];
		$reasoningContent = '';
		$lastUserIndex = -1;

		foreach ($messages as $index => $message) {
			if ((string)($message['role'] ?? '') === Store::ROLE_USER) {
				$lastUserIndex = $index;
			}
		}

		foreach ($messages as $index => $message) {
			$role = (string)($message['role'] ?? '');
			$type = (string)($message['type'] ?? '');
			$content = is_array($message['content'] ?? null) ? $message['content'] : [];

			$toolCallId = (string)($message['tool_call_id'] ?? '');

			if (
				$nativeTools
				&& $role === Store::ROLE_ASSISTANT
				&& $type === Action::TYPE_TOOL_CALL
				&& $toolCallId !== ''
			) {
				$toolCalls[] = $this->mapToolCallItem($message, $content);

				if (
					$reasoningContent === ''
					&& $index > $lastUserIndex
					&& is_string($content['reasoning_content'] ?? null)
				) {
					$reasoningContent = $content['reasoning_content'];
				}

				continue;
			}

			if ($toolCalls !== []) {
				$result[] = $this->buildToolCallsMessage($toolCalls, $reasoningContent, $requiresReasoning);
				$toolCalls = [];
				$reasoningContent = '';
			}

			$mapped = $this->mapMessage(
				$message,
				$nativeTools,
				$requiresReasoning,
				$index >= $lastUserIndex
			);

			if ($mapped !== null) {
				$result[] = $mapped;
			}
		}

		if ($toolCalls !== []) {
			$result[] = $this->buildToolCallsMessage($toolCalls, $reasoningContent, $requiresReasoning);
		}

		return $this->sanitizeToolMessages($result);
	}

	/**
	 * @param array<string, mixed> $message
	 * @return array<string, mixed>|null
	 */
	private function mapMessage(
		array $message,
		bool $nativeTools,
		bool $requiresReasoning = false,
		bool $isCurrentTurn = true,
	): ?array {
		$role = (string)($message['role'] ?? '');
		$type = (string)($message['type'] ?? '');
		$content = is_array($message['content'] ?? null) ? $message['content'] : [];
		$text = is_string($content['text'] ?? null) ? trim($content['text']) : '';

		if ($role === Store::ROLE_USER) {
			$images = is_array($content['images'] ?? null) ? $content['images'] : [];

			if (!$isCurrentTurn) {
				$images = array_values(array_filter(
					$images,
					static fn(mixed $image): bool => is_array($image)
						&& (string)($image['mode'] ?? 'always') === 'always'
				));
			}

			if ($text === '' && $images === []) {
				return null;
			}

			if ($images === []) {
				return ['content' => $text, 'role' => 'user'];
			}

			$parts = $text === '' ? [] : [['text' => $text, 'type' => 'text']];

			foreach ($images as $image) {
				$url = is_array($image) && is_string($image['dataUrl'] ?? null)
					? $image['dataUrl']
					: '';

				if ($url !== '') {
					$parts[] = [
						'image_url' => ['url' => $url],
						'type' => 'image_url',
					];
				}
			}

			return ['content' => $parts, 'role' => 'user'];
		}

		if ($role === Store::ROLE_ASSISTANT && $type === Action::TYPE_TOOL_CALL) {
			return $this->mapToolCall($message, $content, $nativeTools);
		}

		if ($role === Store::ROLE_TOOL && $type === Action::TYPE_TOOL_RESULT) {
			return $this->mapToolResult($message, $content, $nativeTools);
		}

		if ($role === Store::ROLE_ASSISTANT && $type === Action::TYPE_ERROR) {
			return null;
		}

		if ($role === Store::ROLE_ASSISTANT) {
			if ($text === '') {
				return null;
			}

			$mapped = ['content' => $text, 'role' => 'assistant'];

			if ($requiresReasoning && $isCurrentTurn) {
				$mapped['reasoning_content'] = is_string($content['reasoning_content'] ?? null)
					? $content['reasoning_content']
					: '';
			}

			return $mapped;
		}

		return null;
	}

	/**
	 * @param array<string, mixed> $message
	 * @param array<string, mixed> $content
	 * @return array<string, mixed>
	 */
	private function mapToolCall(array $message, array $content, bool $nativeTools): array
	{
		$toolCallId = (string)($message['tool_call_id'] ?? '');

		if ($nativeTools && $toolCallId !== '') {
			$reasoningContent = is_string($content['reasoning_content'] ?? null)
				? $content['reasoning_content']
				: '';

			return $this->buildToolCallsMessage(
				[$this->mapToolCallItem($message, $content)],
				$reasoningContent
			);
		}

		$command = (string)($content['command'] ?? '');
		$arguments = is_array($content['arguments'] ?? null) ? $content['arguments'] : [];
		$comment = is_string($content['comment'] ?? null) ? trim($content['comment']) : '';

		if ($comment !== '') {
			$arguments['comment'] = $comment;
		}

		$title = is_string($content['title'] ?? null) ? trim($content['title']) : '';

		if ($title !== '') {
			$arguments['title'] = $title;
		}

		return [
			'content' => (string)json_encode([
				'arguments' => $arguments,
				'command' => $command,
				'type' => Action::TYPE_TOOL_CALL,
			], JSON_UNESCAPED_UNICODE),
			'role' => 'assistant',
		];
	}

	/**
	 * Map a stored tool call to the provider tool_call item.
	 *
	 * @param array<string, mixed> $message
	 * @param array<string, mixed> $content
	 * @return array<string, mixed>
	 */
	private function mapToolCallItem(array $message, array $content): array
	{
		$command = (string)($content['command'] ?? '');
		$arguments = is_array($content['arguments'] ?? null) ? $content['arguments'] : [];
		$comment = is_string($content['comment'] ?? null) ? trim($content['comment']) : '';

		if ($comment !== '') {
			$arguments['comment'] = $comment;
		}

		$title = is_string($content['title'] ?? null) ? trim($content['title']) : '';

		if ($title !== '') {
			$arguments['title'] = $title;
		}

		return [
			'function' => [
				'arguments' => (string)json_encode($arguments, JSON_UNESCAPED_UNICODE),
				'name' => ToolMapper::encode($command),
			],
			'id' => (string)($message['tool_call_id'] ?? ''),
			'type' => 'function',
		];
	}

	/**
	 * Build an assistant message with several parallel tool calls.
	 *
	 * @param list<array<string, mixed>> $toolCalls
	 * @return array<string, mixed>
	 */
	private function buildToolCallsMessage(
		array $toolCalls,
		string $reasoningContent = '',
		bool $includeReasoning = false,
	): array {
		$message = [
			'content' => '',
			'role' => 'assistant',
			'tool_calls' => $toolCalls,
		];

		if ($includeReasoning) {
			$message['reasoning_content'] = $reasoningContent;
		} elseif ($reasoningContent !== '') {
			$message['reasoning_content'] = $reasoningContent;
		}

		return $message;
	}

	/**
	 * Keep only complete tool call groups: every call must have its result.
	 *
	 * @param list<array<string, mixed>> $messages
	 * @return list<array<string, mixed>>
	 */
	private function sanitizeToolMessages(array $messages): array
	{
		$result = [];
		$count = count($messages);

		for ($i = 0; $i < $count; $i++) {
			$message = $messages[$i];
			$role = (string)($message['role'] ?? '');

			if ($role === 'tool') {
				continue;
			}

			$calls = is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : [];

			if ($role !== 'assistant' || $calls === []) {
				$result[] = $message;
				continue;
			}

			$callIds = [];

			foreach ($calls as $call) {
				if (!is_array($call) || !is_string($call['id'] ?? null) || $call['id'] === '') {
					continue;
				}

				$callIds[$call['id']] = $call;
			}

			$toolMessages = [];
			$j = $i + 1;

			while ($j < $count && ($messages[$j]['role'] ?? '') === 'tool') {
				$id = (string)($messages[$j]['tool_call_id'] ?? '');

				if (isset($callIds[$id]) && !isset($toolMessages[$id])) {
					$toolMessages[$id] = $messages[$j];
				}

				$j++;
			}

			$validCalls = [];

			foreach ($callIds as $id => $call) {
				if (isset($toolMessages[$id])) {
					$validCalls[] = $call;
				}
			}

			if ($validCalls !== []) {
				$message['tool_calls'] = $validCalls;
				$result[] = $message;

				foreach ($validCalls as $call) {
					$result[] = $toolMessages[$call['id']];
				}
			}

			$i = $j - 1;
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $message
	 * @param array<string, mixed> $content
	 * @return array<string, mixed>
	 */
	private function mapToolResult(array $message, array $content, bool $nativeTools): array
	{
		$command = (string)($content['command'] ?? '');
		$payload = ($content['ok'] ?? false) === true
			? ($content['result'] ?? null)
			: ($content['error'] ?? '');
		$json = (string)json_encode($payload, JSON_UNESCAPED_UNICODE);
		$toolCallId = (string)($message['tool_call_id'] ?? '');

		if (!$nativeTools || $toolCallId === '') {
			return [
				'content' => (string)Loc::getMessage(
					'TOOL_RESULT',
					['#COMMAND#' => $command, '#JSON#' => $json],
					class: self::class
				),
				'role' => 'user',
			];
		}

		return [
			'content' => $json,
			'role' => 'tool',
			'tool_call_id' => $toolCallId,
		];
	}

	/**
	 * Build the system message.
	 *
	 * @param list<string>|null $enabledIds Command IDs allowed for the user, null means all
	 * @return string
	 */
	public function buildSystem(
		string $systemPrompt,
		?array $enabledIds = null,
		int $userId = 0,
		string $siteId = '',
		string $knowledgeLevel = '',
		bool $isAdmin = false,
	): string {
		$replacements = [
			'#SYSTEM_PROMPT#' => trim($systemPrompt),
			'#KNOWLEDGE#' => $this->buildKnowledge($knowledgeLevel),
			'#PLUGIN_PROMPT#' => $this->buildPluginPrompt(),
			'#SITE_CONTEXT#' => $this->buildSiteContext($siteId),
			'#ENVIRONMENT#' => $this->buildEnvironment(),
			'#ACCESS#' => $this->buildAccess($isAdmin),
			'#HTTP_RULES#' => $this->buildHttpRules($enabledIds),
			'#COMMANDS#' => $this->catalog->buildList($enabledIds),
			'#SKILLS#' => $this->skillCatalog->build($userId),
		];

		$template = (string)Loc::getMessage('SYSTEM_PROMPT', class: self::class);
		$result = strtr($template, $replacements);
		$result = preg_replace("/\n{3,}/", "\n\n", $result) ?? $result;

		return trim($result);
	}

	/**
	 * Build the current user access block.
	 *
	 * @param bool $isAdmin User is a Bitrix administrator
	 * @return string
	 */
	private function buildAccess(bool $isAdmin): string
	{
		return (string)Loc::getMessage(
			$isAdmin ? 'ACCESS_ADMIN' : 'ACCESS_USER',
			class: self::class
		);
	}

	/**
	 * Build the environment block.
	 *
	 * Dynamic values must not be added here: the system prompt is the prefix of
	 * every provider request and any change resets prompt caching for the whole
	 * conversation.
	 */
	private function buildEnvironment(): string
	{
		$root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));

		return strtr(
			(string)Loc::getMessage('ENVIRONMENT', class: self::class),
			[
				'#BITRIX_DATE#' => defined('SM_VERSION_DATE') ? (string)SM_VERSION_DATE : '—',
				'#BITRIX_VERSION#' => defined('SM_VERSION') ? (string)SM_VERSION : '—',
				'#PHP_VERSION#' => PHP_VERSION,
				'#SERVER_TIMEZONE#' => date_default_timezone_get(),
				'#SITE_MODE#' => SiteHelper::isDevelopment()
					? (string)Loc::getMessage('SITE_MODE_DEV', class: self::class)
					: (string)Loc::getMessage('SITE_MODE_PROD', class: self::class),
				'#ROOT#' => $root === false ? '' : $root,
			]
		);
	}

	/**
	 * Append the current mode to the last user message.
	 *
	 * The mode is not stored in the conversation history: it is only added to
	 * the outgoing request and stays at the end of the stable prompt prefix.
	 *
	 * @param list<array<string, mixed>> $messages
	 * @return list<array<string, mixed>>
	 */
	public function appendModeMessage(array $messages, string $mode, string $role = 'user'): array
	{
		$line = (string)Loc::getMessage(
			$mode === AbstractCommand::MODE_ACTION ? 'MODE_MESSAGE_ACTION' : 'MODE_MESSAGE_PLAN',
			class: self::class
		);
		$messages[] = [
			'content' => $line,
			'role' => $role,
		];

		return $messages;
	}

	/**
	 * Build sections contributed by plugins.
	 */
	private function buildPluginPrompt(): string
	{
		if ($this->plugins === null) {
			return '';
		}

		$sections = $this->plugins->getPromptSections();

		usort(
			$sections,
			static fn(PromptSection $left, PromptSection $right): int => [$left->priority, $left->id]
				<=> [$right->priority, $right->id]
		);

		return implode("\n\n", array_map(
			static fn(PromptSection $section): string => trim($section->content),
			$sections
		));
	}

	/**
	 * Build the knowledge-level instruction block.
	 */
	private function buildKnowledge(string $knowledgeLevel): string
	{
		return match ($knowledgeLevel) {
			'beginner' => (string)Loc::getMessage('KNOWLEDGE_BEGINNER', class: self::class),
			'simple' => (string)Loc::getMessage('KNOWLEDGE_SIMPLE', class: self::class),
			'developer' => (string)Loc::getMessage('KNOWLEDGE_DEVELOPER', class: self::class),
			default => '',
		};
	}

	/**
	 * Build the optional site context block.
	 * @return string
	 */
	private function buildSiteContext(string $siteId): string
	{
		$siteId = trim($siteId);

		if ($siteId === '') {
			return '';
		}

		$site = SiteHelper::getById($siteId);
		$domain = is_array($site) ? SiteHelper::getDomain($site) : '';

		if ($domain === '') {
			return (string)Loc::getMessage(
				'SITE_CONTEXT_NO_DOMAIN',
				['#SITE_ID#' => $siteId],
				class: self::class
			);
		}

		return (string)Loc::getMessage(
			'SITE_CONTEXT',
			['#SITE_ID#' => $siteId, '#DOMAIN#' => $domain],
			class: self::class
		);
	}

	/**
	 * Build the optional untrusted HTTP data warning.
	 *
	 * @param list<string>|null $enabledIds
	 * @return string
	 */
	private function buildHttpRules(?array $enabledIds): string
	{
		if ($enabledIds !== null && !in_array('http:text', $enabledIds, true)) {
			return '';
		}

		return (string)Loc::getMessage('HTTP_UNTRUSTED', class: self::class);
	}
}
