<?php

declare(strict_types=1);

namespace WD\AI\Diag;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Audit\AuditTable;
use WD\AI\Audit\ProviderLogTable;
use WD\AI\Change\ChangeTable;
use WD\AI\Change\FileRevisionTable;
use WD\AI\Conversation\Conversation;
use WD\AI\Conversation\TaskTable;
use WD\AI\Protocol\Action;
use WD\AI\Support\Json;

/**
 * Aggregated statistics of one conversation for the debug panel.
 */
final class ConversationStats
{
	/**
	 * @return array<string, mixed>
	 */
	public function build(Conversation $conversation): array
	{
		$messages = $this->messageStats($conversation);

		return [
			'audit' => $this->auditStats($conversation->id),
			'changes' => $this->changeStats($conversation->id),
			'conversation' => [
				'archived' => $conversation->archived,
				'created_at' => $conversation->createdAt,
				'duration_seconds' => $this->duration($conversation->createdAt, $conversation->updatedAt),
				'id' => $conversation->id,
				'mode' => $conversation->mode,
				'pinned' => $conversation->pinned,
				'site_id' => $conversation->siteId,
				'title' => $conversation->title,
				'updated_at' => $conversation->updatedAt,
			],
			'messages' => $messages,
			'provider' => $this->providerStats($conversation->id),
			'tasks' => $this->taskStats($conversation->id),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function messageStats(Conversation $conversation): array
	{
		$result = [
			'assistant' => 0,
			'content_bytes' => 0,
			'errors' => 0,
			'first_at' => null,
			'images' => 0,
			'last_at' => null,
			'mode_switches' => 0,
			'text_chars' => 0,
			'tool' => 0,
			'tool_calls' => 0,
			'tool_errors' => 0,
			'tool_results' => 0,
			'total' => 0,
			'types' => [],
			'user' => 0,
		];

		foreach ($conversation->messages as $message) {
			$result['total']++;
			$role = $message->role;

			if ($role === 'user') {
				$result['user']++;
			} elseif ($role === 'assistant') {
				$result['assistant']++;
			} elseif ($role === 'tool') {
				$result['tool']++;
			}

			$type = $message->type;
			$result['types'][$type] = (int)($result['types'][$type] ?? 0) + 1;

			if ($type === Action::TYPE_TOOL_CALL) {
				$result['tool_calls']++;
			} elseif ($type === Action::TYPE_TOOL_RESULT) {
				$result['tool_results']++;

				if (($message->content['ok'] ?? null) === false) {
					$result['tool_errors']++;
				}
			} elseif ($type === Action::TYPE_SWITCH_MODE) {
				$result['mode_switches']++;
			} elseif ($type === Action::TYPE_ERROR) {
				$result['errors']++;
			}

			$text = $message->content['text'] ?? null;

			if (is_string($text)) {
				$result['text_chars'] += mb_strlen($text);
			}

			$images = $message->content['images'] ?? null;

			if (is_array($images)) {
				$result['images'] += count($images);
			}

			$result['content_bytes'] += strlen(Json::encode($message->content));
			$createdAt = $message->createdAt;

			if ($createdAt !== null && $createdAt !== '') {
				$result['first_at'] ??= $createdAt;
				$result['last_at'] = $createdAt;
			}
		}

		$result['duration_seconds'] = $this->duration($result['first_at'], $result['last_at']);

		return $result;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function providerStats(int $conversationId): array
	{
		$rows = ProviderLogTable::query()
			->setSelect(['CREATED_AT', 'ERROR', 'INSTANCE_ID', 'RESPONSE', 'TOKENS'])
			->setFilter(['=CONVERSATION_ID' => $conversationId])
			->setOrder(['ID' => 'ASC'])
			->fetchAll();

		$instanceRequests = [];
		$instanceTokens = [];
		$result = [
			'by_instance' => [],
			'context_tokens' => 0,
			'errors' => 0,
			'first_at' => null,
			'last_at' => null,
			'requests' => count($rows),
			'tokens_average' => 0,
			'tokens_billable' => 0,
			'tokens_cached' => 0,
			'tokens_input' => 0,
			'tokens_output' => 0,
			'tokens_total' => 0,
		];

		foreach ($rows as $row) {
			$createdAt = $this->dateString($row['CREATED_AT'] ?? null);

			if ($createdAt !== null) {
				$result['first_at'] ??= $createdAt;
				$result['last_at'] = $createdAt;
			}

			$error = trim((string)($row['ERROR'] ?? ''));

			if ($error !== '') {
				$result['errors']++;
			}

			$instanceId = (string)($row['INSTANCE_ID'] ?? '');
			$instanceKey = $instanceId === '' ? 'default' : $instanceId;
			$instanceRequests[$instanceKey] = (int)($instanceRequests[$instanceKey] ?? 0) + 1;

			$response = Json::tryDecode((string)($row['RESPONSE'] ?? ''));

			if (!is_array($response)) {
				continue;
			}

			$usage = is_array($response['usage'] ?? null) ? $response['usage'] : [];
			$input = (int)($usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0);
			$output = (int)($usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0);
			$total = (int)($usage['total_tokens'] ?? 0);
			$cached = (int)(
				$usage['prompt_tokens_details']['cached_tokens']
					?? $usage['prompt_cache_hit_tokens']
					?? 0
			);

			if ($total <= 0) {
				$total = $input + $output;
			}

			$result['tokens_input'] += $input;
			$result['tokens_output'] += $output;
			$result['tokens_total'] += $total;
			$result['tokens_cached'] += $cached;
			$result['tokens_billable'] += max(0, $input - $cached) + $output;
			$result['context_tokens'] = $input;
			$instanceTokens[$instanceKey] = (int)($instanceTokens[$instanceKey] ?? 0) + $total;
		}

		foreach ($instanceRequests as $instanceId => $requests) {
			$result['by_instance'][$instanceId] = [
				'requests' => $requests,
				'tokens' => (int)($instanceTokens[$instanceId] ?? 0),
			];
		}

		if ($result['requests'] > 0) {
			$result['tokens_average'] = (int)round(
				$result['tokens_total'] / $result['requests']
			);
		}

		return $result;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function changeStats(int $conversationId): array
	{
		$changes = ChangeTable::query()
			->setSelect(['COMMAND_ID', 'ID', 'REVERTED_AT', 'REVERTIBLE', 'STATUS'])
			->setFilter(['=CONVERSATION_ID' => $conversationId])
			->fetchAll();

		$result = [
			'bytes_after' => 0,
			'bytes_before' => 0,
			'bytes_delta' => 0,
			'commands' => [],
			'files' => 0,
			'files_binary' => 0,
			'revertible' => 0,
			'reverted' => 0,
			'statuses' => [],
			'total' => count($changes),
		];
		$changeIds = [];
		$commands = [];

		foreach ($changes as $change) {
			$changeIds[] = (int)($change['ID'] ?? 0);
			$status = (string)($change['STATUS'] ?? '');
			$result['statuses'][$status] = (int)($result['statuses'][$status] ?? 0) + 1;

			$commandId = (string)($change['COMMAND_ID'] ?? '');

			if ($commandId !== '') {
				$commands[$commandId] = true;
			}

			if (($change['REVERTED_AT'] ?? null) !== null) {
				$result['reverted']++;
			}

			if (($change['REVERTIBLE'] ?? '') === 'Y') {
				$result['revertible']++;
			}
		}

		$result['commands'] = array_keys($commands);

		if ($changeIds !== []) {
			$revisions = FileRevisionTable::query()
				->setSelect(['AFTER_SIZE', 'BEFORE_SIZE', 'IS_BINARY'])
				->setFilter(['@CHANGE_ID' => $changeIds])
				->fetchAll();

			foreach ($revisions as $revision) {
				$result['files']++;
				$result['bytes_before'] += (int)($revision['BEFORE_SIZE'] ?? 0);
				$result['bytes_after'] += (int)($revision['AFTER_SIZE'] ?? 0);

				if (($revision['IS_BINARY'] ?? '') === 'Y') {
					$result['files_binary']++;
				}
			}
		}

		$result['bytes_delta'] = $result['bytes_after'] - $result['bytes_before'];

		return $result;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function auditStats(int $conversationId): array
	{
		$rows = AuditTable::query()
			->setSelect(['CREATED_AT', 'EVENT', 'STATUS'])
			->setFilter(['=CONVERSATION_ID' => $conversationId])
			->setOrder(['ID' => 'ASC'])
			->fetchAll();

		$result = [
			'events' => [],
			'first_at' => null,
			'last_at' => null,
			'statuses' => [],
			'total' => count($rows),
		];

		foreach ($rows as $row) {
			$status = (string)($row['STATUS'] ?? '');
			$event = (string)($row['EVENT'] ?? '');
			$result['statuses'][$status] = (int)($result['statuses'][$status] ?? 0) + 1;
			$result['events'][$event] = (int)($result['events'][$event] ?? 0) + 1;
			$createdAt = $this->dateString($row['CREATED_AT'] ?? null);

			if ($createdAt !== null) {
				$result['first_at'] ??= $createdAt;
				$result['last_at'] = $createdAt;
			}
		}

		return $result;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function taskStats(int $conversationId): array
	{
		$rows = TaskTable::query()
			->setSelect(['STATUS', 'STEP_COUNT'])
			->setFilter(['=CONVERSATION_ID' => $conversationId])
			->fetchAll();

		$result = [
			'statuses' => [],
			'steps_max' => 0,
			'steps_total' => 0,
			'total' => count($rows),
		];

		foreach ($rows as $row) {
			$status = (string)($row['STATUS'] ?? '');
			$steps = (int)($row['STEP_COUNT'] ?? 0);
			$result['statuses'][$status] = (int)($result['statuses'][$status] ?? 0) + 1;
			$result['steps_total'] += $steps;
			$result['steps_max'] = max($result['steps_max'], $steps);
		}

		return $result;
	}

	private function duration(?string $from, ?string $to): int
	{
		if ($from === null || $to === null || $from === '' || $to === '') {
			return 0;
		}

		$start = strtotime($from);
		$end = strtotime($to);

		return $start !== false && $end !== false ? max(0, $end - $start) : 0;
	}

	private function dateString(mixed $value): ?string
	{
		if ($value instanceof BxDateTime) {
			return $value->format('Y-m-d H:i:s');
		}

		return is_string($value) && $value !== '' ? $value : null;
	}
}
