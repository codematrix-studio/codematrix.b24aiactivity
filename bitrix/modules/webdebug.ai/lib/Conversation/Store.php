<?php

declare(strict_types=1);

namespace WD\AI\Conversation;

use InvalidArgumentException;
use RuntimeException;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Audit\AuditTable;
use WD\AI\Audit\ProviderLogTable;
use WD\AI\Support\Json;
use WD\AI\Localization\Loc;
use WD\AI\Protocol\Action;

/**
 * Conversation storage.
 */
final class Store
{
	public const ROLE_ASSISTANT = 'assistant';

	public const ROLE_TOOL = 'tool';

	public const ROLE_USER = 'user';

	public const TITLE_LENGTH = 60;

	/**
	 * Create a conversation.
	 *
	 * @throws RuntimeException
	 * @return Conversation
	 */
	public function create(int $userId, string $mode, string $instanceId = '', string $siteId = ''): Conversation
	{
		$now = new BxDateTime();

		$result = ConversationTable::add([
			'CREATED_AT' => $now,
			'UPDATED_AT' => $now,
			'INSTANCE_ID' => $instanceId,
			'MODE' => $mode,
			'SITE_ID' => $siteId,
			'TITLE' => '',
			'USER_ID' => $userId,
		]);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to create conversation: ' . implode('; ', $result->getErrorMessages())
			);
		}

		$conversation = $this->get((int)$result->getId());

		if ($conversation === null) {
			throw new RuntimeException('Failed to read the created conversation.');
		}

		return $conversation;
	}

	/**
	 * Build a conversation title from the first user message.
	 * @return string
	 */
	public static function buildTitle(string $message): string
	{
		$message = trim($message);

		return mb_strlen($message) > self::TITLE_LENGTH
			? mb_substr($message, 0, self::TITLE_LENGTH) . '…'
			: $message;
	}

	/**
	 * Build a fork title with the branch point.
	 * @return string
	 */
	public static function buildForkTitle(string $baseTitle, string $branchText): string
	{
		$base = self::normalizeTitleText($baseTitle);
		$branch = self::normalizeTitleText($branchText);

		if ($branch === '') {
			$branch = (string)Loc::getMessage('FORK_IMAGE_TITLE', class: static::class);
		}

		if ($base === '') {
			return self::shortenText($branch, self::TITLE_LENGTH);
		}

		if (mb_strtolower($base) === mb_strtolower($branch)) {
			return self::shortenText($base, self::TITLE_LENGTH);
		}

		$separator = ' → ';
		$base = self::shortenText($base, 30);
		$branchLength = self::TITLE_LENGTH - mb_strlen($base) - mb_strlen($separator);

		return $base . $separator . self::shortenText($branch, max(10, $branchLength));
	}

	/**
	 * @return string
	 */
	private static function normalizeTitleText(string $value): string
	{
		$value = preg_replace('/\s+/u', ' ', trim($value)) ?? $value;

		return trim($value);
	}

	/**
	 * @return string
	 */
	private static function shortenText(string $value, int $limit): string
	{
		if (mb_strlen($value) <= $limit) {
			return $value;
		}

		return mb_substr($value, 0, max(1, $limit - 1)) . '…';
	}

	/**
	 * Make the title unique within the user conversations.
	 * @return string
	 */
	private function makeUniqueTitle(int $userId, string $title): string
	{
		$titles = [];

		if ($userId > 0) {
			$rows = ConversationTable::query()
				->setSelect(['TITLE'])
				->setFilter(['=USER_ID' => $userId])
				->fetchAll();

			foreach ($rows as $row) {
				$titles[(string)($row['TITLE'] ?? '')] = true;
			}
		}

		if (!isset($titles[$title])) {
			return $title;
		}

		for ($index = 2; $index < 1000; $index++) {
			$candidate = $title . ' (' . $index . ')';

			if (!isset($titles[$candidate])) {
				return $candidate;
			}
		}

		return $title;
	}

	/**
	 * Copy a conversation up to a user message into a new conversation.
	 *
	 * The target message is not copied; its text is returned so the caller can
	 * put it into the composer.
	 *
	 * @throws InvalidArgumentException
	 * @throws RuntimeException
	 * @return ForkResult
	 */
	public function fork(int $conversationId, int $messageId): ForkResult
	{
		$conversation = $this->get($conversationId);

		if ($conversation === null) {
			throw new InvalidArgumentException('Conversation not found');
		}

		$target = MessageTable::query()
			->setSelect(['ID', 'CONVERSATION_ID', 'ROLE', 'CONTENT'])
			->setFilter(['=ID' => $messageId])
			->setLimit(1)
			->fetch();

		if (
			!is_array($target)
			|| (int)($target['CONVERSATION_ID'] ?? 0) !== $conversationId
		) {
			throw new InvalidArgumentException('Message not found in the conversation');
		}

		if ((string)($target['ROLE'] ?? '') !== self::ROLE_USER) {
			throw new InvalidArgumentException('Only user messages can be forked');
		}

		$before = MessageTable::query()
			->setSelect([
				'ID',
				'ROLE',
				'TYPE',
				'CONTENT',
				'TOOL_CALL_ID',
				'PROVIDER',
				'MODEL',
				'PROVIDER_LOG_ID',
			])
			->setFilter([
				'=CONVERSATION_ID' => $conversationId,
				'<ID' => $messageId,
			])
			->setOrder(['ID' => 'ASC'])
			->fetchAll();

		if ($before === []) {
			throw new InvalidArgumentException('There are no messages to copy');
		}

		$targetContent = Json::decode((string)($target['CONTENT'] ?? ''));
		$prompt = is_array($targetContent) && is_string($targetContent['text'] ?? null)
			? $targetContent['text']
			: '';

		$firstUserText = '';
		$previousText = '';

		foreach ($before as $row) {
			if ((string)($row['ROLE'] ?? '') !== self::ROLE_USER) {
				continue;
			}

			$decoded = Json::decode((string)($row['CONTENT'] ?? ''));

			if (!is_array($decoded) || !is_string($decoded['text'] ?? null)) {
				continue;
			}

			$text = self::normalizeTitleText($decoded['text']);

			if ($text === '') {
				continue;
			}

			if ($firstUserText === '') {
				$firstUserText = $text;
			}

			$previousText = $text;
		}

		if ($previousText === '') {
			$previousText = $firstUserText;
		}

		$baseTitle = trim($conversation->title);

		if ($baseTitle === '') {
			$baseTitle = $firstUserText;
		}

		$newConversation = $this->create(
			$conversation->userId,
			$conversation->mode,
			$conversation->instanceId,
			$conversation->siteId
		);
		$newId = $newConversation->id;

		if ($conversation->systemPrompt !== '') {
			$this->saveSystemPrompt($newId, $conversation->systemPrompt);
		}

		foreach ($before as $row) {
			$content = (string)($row['CONTENT'] ?? '');
			$decoded = Json::decode($content);
			$type = (string)($row['TYPE'] ?? '');
			$isTool = in_array($type, [Action::TYPE_TOOL_CALL, Action::TYPE_TOOL_RESULT], true);

			if ($isTool && is_array($decoded)) {
				$decoded['copied'] = true;
				$content = Json::encode($decoded);
			}

			$addResult = MessageTable::add([
				'CONVERSATION_ID' => $newId,
				'CONTENT' => $content,
				'CREATED_AT' => new BxDateTime(),
				'MODEL' => (string)($row['MODEL'] ?? ''),
				'PROVIDER' => (string)($row['PROVIDER'] ?? ''),
				'PROVIDER_LOG_ID' => (int)($row['PROVIDER_LOG_ID'] ?? 0),
				'ROLE' => (string)($row['ROLE'] ?? ''),
				'TOOL_CALL_ID' => (string)($row['TOOL_CALL_ID'] ?? ''),
				'TYPE' => $type,
			]);

			if (!$addResult->isSuccess()) {
				throw new RuntimeException(
					'Failed to copy a message: ' . implode('; ', $addResult->getErrorMessages())
				);
			}
		}

		$title = $this->makeUniqueTitle(
			$conversation->userId,
			self::buildForkTitle($baseTitle, $previousText)
		);

		$this->touch($newId, $conversation->mode, $title);

		return new ForkResult($newId, $prompt);
	}

	/**
	 * Get a conversation with its messages.
	 * @return Conversation|null
	 */
	public function get(int $id): ?Conversation
	{
		$row = ConversationTable::query()
			->setSelect($this->getSelect())
			->setFilter(['=ID' => $id])
			->setLimit(1)
			->fetch();

		if (!is_array($row)) {
			return null;
		}

		return $this->formatConversation($row)->withMessages($this->getMessages($id));
	}

	/**
	 * Get user conversations, pinned first, then newest first.
	 *
	 * @return list<Conversation>
	 */
	public function getList(int $userId, int $limit = 50, bool $archived = false): array
	{
		$limit = max(1, min($limit, 200));

		$rows = ConversationTable::query()
			->setSelect($this->getSelect())
			->setFilter([
				'=ARCHIVED' => $archived ? 'Y' : 'N',
				'=USER_ID' => $userId,
			])
			->setOrder(['PINNED' => 'DESC', 'UPDATED_AT' => 'DESC', 'ID' => 'DESC'])
			->setLimit($limit)
			->fetchAll();

		$conversations = array_values(array_map(
			fn(array $row): Conversation => $this->formatConversation($row),
			$rows
		));

		return $this->withMessageCounts($conversations);
	}

	/**
	 * Search user conversations by title and message content.
	 *
	 * @return list<Conversation>
	 */
	public function search(int $userId, string $search, int $limit = 50, bool $archived = false): array
	{
		$words = preg_split('/\s+/u', mb_strtolower(trim($search)), -1, PREG_SPLIT_NO_EMPTY);

		if ($words === false || $words === []) {
			return $this->getList($userId, $limit, $archived);
		}

		$rows = ConversationTable::query()
			->setSelect($this->getSelect())
			->setFilter([
				'=ARCHIVED' => $archived ? 'Y' : 'N',
				'=USER_ID' => $userId,
			])
			->setOrder(['PINNED' => 'DESC', 'UPDATED_AT' => 'DESC', 'ID' => 'DESC'])
			->fetchAll();

		if ($rows === []) {
			return [];
		}

		$conversations = array_map(
			fn(array $row): Conversation => $this->formatConversation($row),
			$rows
		);
		$ids = array_map(
			static fn(Conversation $conversation): int => $conversation->id,
			$conversations
		);
		$messages = [];

		$messageRows = MessageTable::query()
			->setSelect(['ID', 'CONVERSATION_ID', 'ROLE', 'TYPE', 'CONTENT'])
			->setFilter(['@CONVERSATION_ID' => $ids])
			->setOrder(['ID' => 'ASC'])
			->fetchAll();

		foreach ($messageRows as $message) {
			$messages[(int)($message['CONVERSATION_ID'] ?? 0)][] = $message;
		}

		$results = [];

		foreach ($conversations as $conversation) {
			$conversationId = $conversation->id;
			$titleMatches = $this->matchesWords(
				mb_strtolower($conversation->title),
				$words
			);
			$snippet = '';
			$messageId = null;

			foreach ($messages[$conversationId] ?? [] as $message) {
				$content = Json::decode((string)($message['CONTENT'] ?? ''));
				$encoded = is_array($content)
					? Json::encode($content, JSON_UNESCAPED_UNICODE)
					: (string)($message['CONTENT'] ?? '');
				$text = is_array($content) && is_string($content['text'] ?? null)
					? $content['text']
					: '';
				$haystack = mb_strtolower(implode(' ', [
					$encoded,
					(string)($message['ROLE'] ?? ''),
					(string)($message['TYPE'] ?? ''),
					(string)($message['ID'] ?? ''),
				]));

				if ($this->matchesWords($haystack, $words)) {
					$source = $text !== '' && $this->matchesWords(mb_strtolower($text), $words)
						? $text
						: $encoded;
					$snippet = $this->makeSnippet($source, $words);
					$messageId = (int)($message['ID'] ?? 0);
					break;
				}
			}

			if (!$titleMatches && $messageId === null) {
				continue;
			}

			$conversation = $conversation->withSearchMatch($messageId, $snippet);
			$results[] = $conversation;

			if (count($results) >= $limit) {
				break;
			}
		}

		return $this->withMessageCounts($results);
	}

	/**
	 * @param list<string> $words Lowercased search words
	 */
	private function matchesWords(string $haystack, array $words): bool
	{
		foreach ($words as $word) {
			if (!str_contains($haystack, $word)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param list<string> $words Lowercased search words
	 */
	private function makeSnippet(string $text, array $words, int $length = 90): string
	{
		$text = preg_replace('/\s+/u', ' ', trim($text)) ?? $text;

		if ($text === '') {
			return '';
		}

		$lower = mb_strtolower($text);
		$position = null;

		foreach ($words as $word) {
			$offset = mb_strpos($lower, $word);

			if ($offset !== false && ($position === null || $offset < $position)) {
				$position = $offset;
			}
		}

		if ($position === null) {
			return mb_substr($text, 0, $length);
		}

		$start = max(0, $position - 30);
		$snippet = mb_substr($text, $start, $length);

		if ($start > 0) {
			$snippet = '…' . $snippet;
		}

		if ($start + $length < mb_strlen($text)) {
			$snippet .= '…';
		}

		return $snippet;
	}

	/**
	 * Add a message to the conversation.
	 *
	 * Provider and model are inherited from the last user message when omitted.
	 *
	 * @param array<string, mixed> $content
	 * @throws RuntimeException
	 * @return int
	 */
	public function addMessage(
		int $conversationId,
		string $role,
		string $type,
		array $content,
		string $toolCallId = '',
		string $provider = '',
		string $model = '',
		int $providerLogId = 0,
	): int {
		if ($provider === '' && $model === '') {
			$context = $this->getLastProviderContext($conversationId);
			$provider = $context->provider;
			$model = $context->model;
		}

		$result = MessageTable::add([
			'CONVERSATION_ID' => $conversationId,
			'CONTENT' => Json::encode($content),
			'CREATED_AT' => new BxDateTime(),
			'MODEL' => $model,
			'PROVIDER' => $provider,
			'PROVIDER_LOG_ID' => $providerLogId,
			'ROLE' => $role,
			'TOOL_CALL_ID' => $toolCallId,
			'TYPE' => $type,
		]);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to save a message: ' . implode('; ', $result->getErrorMessages())
			);
		}

		return (int)$result->getId();
	}

	/**
	 * Save the frozen system prompt of a conversation.
	 *
	 * @return void
	 */
	public function saveSystemPrompt(int $conversationId, string $prompt): void
	{
		ConversationTable::update($conversationId, [
			'SYSTEM_PROMPT' => $prompt,
		]);
	}

	/**
	 * Update the conversation mode, title and modification date.
	 * @return void
	 */
	public function touch(int $conversationId, string $mode, ?string $title = null): void
	{
		$fields = [
			'UPDATED_AT' => new BxDateTime(),
			'MODE' => $mode,
		];

		if ($title !== null) {
			$fields['TITLE'] = $title;
		}

		ConversationTable::update($conversationId, $fields);
	}

	/**
	 * Get conversation messages in the stored format.
	 *
	 * @return list<Message>
	 */
	public function getMessages(int $conversationId): array
	{
		$rows = MessageTable::query()
			->setSelect([
				'ID',
				'ROLE',
				'TYPE',
				'CONTENT',
				'TOOL_CALL_ID',
				'PROVIDER',
				'MODEL',
				'CREATED_AT',
				'PROVIDER_LOG_ID',
			])
			->setFilter(['=CONVERSATION_ID' => $conversationId])
			->setOrder(['ID' => 'ASC'])
			->fetchAll();

		$messages = [];

		foreach ($rows as $row) {
			$content = Json::decode((string)($row['CONTENT'] ?? ''));

			$messages[] = new Message(
				(int)($row['ID'] ?? 0),
				(string)($row['ROLE'] ?? ''),
				(string)($row['TYPE'] ?? ''),
				is_array($content) ? $content : [],
				(string)($row['TOOL_CALL_ID'] ?? ''),
				(string)($row['PROVIDER'] ?? ''),
				(string)($row['MODEL'] ?? ''),
				$this->formatDate($row['CREATED_AT'] ?? null),
				(int)($row['PROVIDER_LOG_ID'] ?? 0)
			);
		}

		return $messages;
	}

	/**
	 * Count trailing tool results that report an unknown command.
	 *
	 * Assistant tool call messages between the results are skipped because the
	 * planner stores them before the results of the current step are executed.
	 *
	 * @param int $conversationId
	 * @param int $limit Maximum number of results to count
	 * @return int
	 */
	public function countTrailingProtocolErrors(int $conversationId, int $limit): int
	{
		$rows = MessageTable::query()
			->setSelect(['ROLE', 'TYPE', 'CONTENT'])
			->setFilter(['=CONVERSATION_ID' => $conversationId])
			->setOrder(['ID' => 'DESC'])
			->setLimit(max(1, $limit) * 2)
			->fetchAll();

		$count = 0;

		foreach ($rows as $row) {
			$role = (string)($row['ROLE'] ?? '');
			$type = (string)($row['TYPE'] ?? '');

			if ($role === self::ROLE_ASSISTANT && $type === Action::TYPE_TOOL_CALL) {
				continue;
			}

			if ($role !== self::ROLE_TOOL || $type !== Action::TYPE_TOOL_RESULT) {
				break;
			}

			$content = Json::decode((string)($row['CONTENT'] ?? ''));

			if (!is_array($content) || ($content['protocol_error'] ?? false) !== true) {
				break;
			}

			$count++;

			if ($count >= $limit) {
				break;
			}
		}

		return $count;
	}

	/**
	 * Get provider and model of the last stored message.
	 *
	 * @return ProviderContext
	 */
	private function getLastProviderContext(int $conversationId): ProviderContext
	{
		$row = MessageTable::query()
			->setSelect(['PROVIDER', 'MODEL'])
			->setFilter(['=CONVERSATION_ID' => $conversationId])
			->setOrder(['ID' => 'DESC'])
			->setLimit(1)
			->fetch();

		if (!is_array($row) || (string)($row['PROVIDER'] ?? '') === '') {
			return $this->getLastUserContext($conversationId);
		}

		return new ProviderContext(
			(string)($row['PROVIDER'] ?? ''),
			(string)($row['MODEL'] ?? '')
		);
	}

	/**
	 * Get provider and model of the last user message.
	 *
	 * @return ProviderContext
	 */
	public function getLastUserContext(int $conversationId): ProviderContext
	{
		$row = MessageTable::query()
			->setSelect(['PROVIDER', 'MODEL'])
			->setFilter([
				'=CONVERSATION_ID' => $conversationId,
				'=ROLE' => self::ROLE_USER,
			])
			->setOrder(['ID' => 'DESC'])
			->setLimit(1)
			->fetch();

		if (!is_array($row)) {
			return new ProviderContext('', '');
		}

		return new ProviderContext(
			(string)($row['PROVIDER'] ?? ''),
			(string)($row['MODEL'] ?? '')
		);
	}

	/**
	 * Update conversation fields.
	 *
	 * @param array<string, mixed> $fields
	 * @return void
	 */
	public function update(int $conversationId, array $fields): void
	{
		ConversationTable::update($conversationId, $fields);
	}

	/**
	 * Rename a conversation.
	 * @return void
	 */
	public function rename(int $conversationId, string $title): void
	{
		$title = trim($title);

		if ($title === '') {
			throw new InvalidArgumentException('Title must not be empty');
		}

		ConversationTable::update($conversationId, [
			'UPDATED_AT' => new BxDateTime(),
			'TITLE' => mb_substr($title, 0, 255),
		]);
	}

	/**
	 * Move a conversation to the archive or back to the active list.
	 * @return void
	 */
	public function setArchived(int $conversationId, bool $archived): void
	{
		ConversationTable::update($conversationId, [
			'ARCHIVED' => $archived ? 'Y' : 'N',
		]);
	}

	/**
	 * Pin or unpin a conversation.
	 * @return void
	 */
	public function setPinned(int $conversationId, bool $pinned): void
	{
		ConversationTable::update($conversationId, [
			'PINNED' => $pinned ? 'Y' : 'N',
		]);
	}

	/**
	 * Delete a conversation with its messages and tasks.
	 * @return void
	 */
	public function delete(int $conversationId): void
	{
		$taskIds = TaskTable::query()
			->setSelect(['ID'])
			->setFilter(['=CONVERSATION_ID' => $conversationId])
			->fetchAll();

		foreach ($taskIds as $task) {
			TaskTable::delete((int)($task['ID'] ?? 0));
		}

		$messageIds = MessageTable::query()
			->setSelect(['ID'])
			->setFilter(['=CONVERSATION_ID' => $conversationId])
			->fetchAll();

		foreach ($messageIds as $message) {
			MessageTable::delete((int)($message['ID'] ?? 0));
		}

		$this->deleteByConversation(ProviderLogTable::class, $conversationId);
		$this->deleteByConversation(AuditTable::class, $conversationId);

		ConversationTable::delete($conversationId);
	}

	/**
	 * Delete rows of a conversation-scoped table.
	 *
	 * @param class-string<\Bitrix\Main\ORM\Data\DataManager> $table
	 * @return void
	 */
	private function deleteByConversation(string $table, int $conversationId): void
	{
		$rows = $table::query()
			->setSelect(['ID'])
			->setFilter(['=CONVERSATION_ID' => $conversationId])
			->fetchAll();

		foreach ($rows as $row) {
			$table::delete((int)($row['ID'] ?? 0));
		}
	}

	/**
	 * Delete all active conversations of the user except the pinned and archived ones.
	 *
	 * @return int Deleted conversations count
	 */
	public function deleteAll(int $userId): int
	{
		$rows = ConversationTable::query()
			->setSelect(['ID'])
			->setFilter([
				'=ARCHIVED' => 'N',
				'=PINNED' => 'N',
				'=USER_ID' => $userId,
			])
			->fetchAll();

		$deleted = 0;

		foreach ($rows as $row) {
			$conversationId = (int)($row['ID'] ?? 0);

			if ($conversationId <= 0) {
				continue;
			}

			$this->delete($conversationId);
			$deleted++;
		}

		return $deleted;
	}

	/**
	 * @return list<string>
	 */
	private function getSelect(): array
	{
		return [
			'ID',
			'USER_ID',
			'TITLE',
			'MODE',
			'SITE_ID',
			'INSTANCE_ID',
			'CONFIRM',
			'APPROVALS',
			'SYSTEM_PROMPT',
			'ARCHIVED',
			'PINNED',
			'CREATED_AT',
			'UPDATED_AT',
		];
	}

	/**
	 * @param array<string, mixed> $row
	 * @return Conversation
	 */
	private function formatConversation(array $row): Conversation
	{
		return new Conversation(
			(int)($row['ID'] ?? 0),
			(int)($row['USER_ID'] ?? 0),
			(string)($row['TITLE'] ?? ''),
			(string)($row['MODE'] ?? ''),
			(string)($row['INSTANCE_ID'] ?? ''),
			(string)($row['SITE_ID'] ?? ''),
			(string)($row['CONFIRM'] ?? ''),
			$this->decodeList((string)($row['APPROVALS'] ?? '')),
			(string)($row['ARCHIVED'] ?? 'N') === 'Y',
			(string)($row['PINNED'] ?? 'N') === 'Y',
			$this->formatDate($row['CREATED_AT'] ?? null),
			$this->formatDate($row['UPDATED_AT'] ?? null),
			[],
			0,
			0,
			null,
			'',
			(string)($row['SYSTEM_PROMPT'] ?? '')
		);
	}

	/**
	 * @return list<string>
	 */
	private function decodeList(string $value): array
	{
		if ($value === '') {
			return [];
		}

		$data = Json::decode($value);

		return is_array($data) ? array_values(array_filter($data, 'is_string')) : [];
	}

	/**
	 * Add user and assistant message counts to conversations.
	 *
	 * @param list<Conversation> $conversations
	 * @return list<Conversation>
	 */
	private function withMessageCounts(array $conversations): array
	{
		$ids = array_map(
			static fn(Conversation $conversation): int => $conversation->id,
			$conversations
		);

		if ($ids === []) {
			return $conversations;
		}

		$rows = MessageTable::query()
			->setSelect(['CONVERSATION_ID', 'ROLE'])
			->setFilter(['@CONVERSATION_ID' => $ids])
			->fetchAll();

		$counts = [];

		foreach ($rows as $row) {
			$conversationId = (int)($row['CONVERSATION_ID'] ?? 0);
			$role = (string)($row['ROLE'] ?? '');

			if ($role === self::ROLE_USER) {
				$counts[$conversationId]['user'] = ($counts[$conversationId]['user'] ?? 0) + 1;
			} elseif ($role === self::ROLE_ASSISTANT) {
				$counts[$conversationId]['assistant'] = ($counts[$conversationId]['assistant'] ?? 0) + 1;
			}
		}

		foreach ($conversations as $index => $conversation) {
			$conversationId = $conversation->id;
			$conversations[$index] = $conversation->withMessageCounts(
				$counts[$conversationId]['user'] ?? 0,
				$counts[$conversationId]['assistant'] ?? 0
			);
		}

		return $conversations;
	}

	private function formatDate(mixed $date): ?string
	{
		return $date instanceof BxDateTime ? $date->format('c') : null;
	}
}
