<?php

declare(strict_types=1);

namespace WD\AI\Audit;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Conversation\ConversationTable;
use WD\AI\Conversation\MessageTable;
use WD\AI\Support\Json;

/**
 * Read-only queries used by the chat debug dialog.
 */
final class DebugStore
{
	private const MESSAGE_SORT_FIELDS = ['ID', 'CREATED_AT', 'ROLE', 'TYPE'];

	private const DEFAULT_LIMIT = 10;

	private const MAX_LIMIT = 100;

	/**
	 * Get a page of messages, optionally limited to one conversation.
	 *
	 * The stored JSON escapes non-ASCII characters, so the search is performed
	 * in PHP over the decoded content of all conversation messages.
	 *
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function getMessages(
		?int $conversationId,
		int $page,
		int $limit,
		string $search,
		string $sortField,
		string $order,
		string $role = '',
		string $type = '',
	): array {
		$filter = $conversationId === null ? [] : ['=CONVERSATION_ID' => $conversationId];

		if ($role !== '') {
			$filter['=ROLE'] = $role;
		}

		if ($type !== '') {
			$filter['=TYPE'] = $type;
		}

		$rows = MessageTable::query()
			->setSelect(['ID', 'CONVERSATION_ID', 'ROLE', 'TYPE', 'CONTENT', 'CREATED_AT'])
			->setFilter($filter)
			->setOrder($this->buildOrder($sortField, $order))
			->fetchAll();

		$words = preg_split('/\s+/u', mb_strtolower(trim($search)), -1, PREG_SPLIT_NO_EMPTY);
		$words = is_array($words) ? $words : [];
		$items = [];

		foreach ($rows as $row) {
			$content = Json::decode((string)($row['CONTENT'] ?? ''));
			$preview = is_array($content)
				? $this->contentPreview($content)
				: (string)$content;
			$createdAt = $this->formatDate($row['CREATED_AT'] ?? null);
			$item = [
				'CONVERSATION_ID' => (int)($row['CONVERSATION_ID'] ?? 0),
				'CREATED_AT' => $createdAt,
				'ID' => (int)($row['ID'] ?? 0),
				'PREVIEW' => $this->shorten(
					preg_replace('/[ \t]+/u', ' ', $preview) ?? $preview,
					160
				),
				'ROLE' => (string)($row['ROLE'] ?? ''),
				'TYPE' => (string)($row['TYPE'] ?? ''),
			];

			if ($words !== [] && !$this->matchesWords($item, $content, $words)) {
				continue;
			}

			$items[] = $item;
		}

		return [
			'items' => array_slice($items, $this->normalizeOffset($page, $limit), $this->normalizeLimit($limit)),
			'total' => count($items),
		];
	}

	/**
	 * Get a single message with its raw content.
	 * @return array<string, mixed>|null
	 */
	public function getMessage(int $id): ?array
	{
		$row = MessageTable::query()
			->setSelect(['ID', 'CONVERSATION_ID', 'ROLE', 'TYPE', 'CONTENT', 'TOOL_CALL_ID', 'CREATED_AT'])
			->setFilter(['=ID' => $id])
			->setLimit(1)
			->fetch();

		if (!is_array($row)) {
			return null;
		}

		$content = Json::decode((string)($row['CONTENT'] ?? ''));

		return [
			'CONVERSATION_ID' => (int)($row['CONVERSATION_ID'] ?? 0),
			'CONTENT' => is_array($content) ? $content : (string)($row['CONTENT'] ?? ''),
			'CREATED_AT' => $this->formatDate($row['CREATED_AT'] ?? null),
			'ID' => (int)($row['ID'] ?? 0),
			'ROLE' => (string)($row['ROLE'] ?? ''),
			'TOOL_CALL_ID' => (string)($row['TOOL_CALL_ID'] ?? ''),
			'TYPE' => (string)($row['TYPE'] ?? ''),
		];
	}

	/**
	 * Get a conversation.
	 * @return array<string, mixed>|null
	 */
	public function getConversation(int $id): ?array
	{
		$row = ConversationTable::query()
			->setSelect(['ID', 'USER_ID', 'TITLE', 'MODE', 'INSTANCE_ID', 'CREATED_AT', 'UPDATED_AT'])
			->setFilter(['=ID' => $id])
			->setLimit(1)
			->fetch();

		if (!is_array($row)) {
			return null;
		}

		return [
			'CREATED_AT' => $this->formatDate($row['CREATED_AT'] ?? null),
			'UPDATED_AT' => $this->formatDate($row['UPDATED_AT'] ?? null),
			'ID' => (int)($row['ID'] ?? 0),
			'INSTANCE_ID' => (string)($row['INSTANCE_ID'] ?? ''),
			'MODE' => (string)($row['MODE'] ?? ''),
			'TITLE' => (string)($row['TITLE'] ?? ''),
			'USER_ID' => (int)($row['USER_ID'] ?? 0),
		];
	}

	/**
	 * @param array<string, mixed> $item
	 * @param list<string> $words Lowercased search words
	 */
	private function matchesWords(array $item, mixed $content, array $words): bool
	{
		$haystack = mb_strtolower(implode(' ', [
			(string)($item['ID'] ?? ''),
			(string)($item['CONVERSATION_ID'] ?? ''),
			(string)($item['ROLE'] ?? ''),
			(string)($item['TYPE'] ?? ''),
			(string)($item['CREATED_AT'] ?? ''),
			is_array($content) ? Json::encode($content, JSON_UNESCAPED_UNICODE) : (string)$content,
		]));

		foreach ($words as $word) {
			if (!str_contains($haystack, $word)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @return array<string, string>
	 */
	private function buildOrder(string $field, string $order): array
	{
		$field = in_array($field, self::MESSAGE_SORT_FIELDS, true) ? $field : 'ID';
		$order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';

		return [$field => $order];
	}

	private function normalizeLimit(int $limit): int
	{
		return max(1, min($limit > 0 ? $limit : self::DEFAULT_LIMIT, self::MAX_LIMIT));
	}

	private function normalizeOffset(int $page, int $limit): int
	{
		$page = max(1, $page);

		return ($page - 1) * $this->normalizeLimit($limit);
	}

	private function formatDate(mixed $date): ?string
	{
		return $date instanceof BxDateTime ? $date->format('c') : null;
	}

	/**
	 * @param array<string, mixed> $content
	 */
	private function contentPreview(array $content): string
	{
		$lines = [];

		foreach ($content as $key => $value) {
			$text = $this->previewValue($value);

			if ($text === '') {
				continue;
			}

			$lines[] = $key . ': ' . $this->shorten($text, 30);
		}

		return $lines === [] ? Json::encode($content) : implode("\n", $lines);
	}

	private function previewValue(mixed $value): string
	{
		if ($value === null || $value === '') {
			return '';
		}

		if (is_bool($value)) {
			return $value ? 'true' : 'false';
		}

		if (is_scalar($value)) {
			$text = preg_replace('/\s+/u', ' ', (string)$value) ?? (string)$value;

			return trim($text);
		}

		return Json::encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	private function shorten(string $value, int $length): string
	{
		$value = trim($value);

		if (mb_strlen($value) <= $length) {
			return $value;
		}

		return mb_substr($value, 0, $length) . '…';
	}
}
