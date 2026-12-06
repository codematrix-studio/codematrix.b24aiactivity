<?php

declare(strict_types=1);

namespace WD\AI\Audit;

use RuntimeException;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Support\Json;

/**
 * Writes provider request diagnostics.
 */
final class ProviderLog
{
	/**
	 * @param array<string, mixed> $payload
	 * @param array<string, mixed>|null $response
	 * @throws RuntimeException
	 * @return int
	 */
	public function request(
		ExecutionContext $context,
		string $instanceId,
		array $payload,
		?array $response,
		int $tokens,
		?string $error,
	): int {
		$result = ProviderLogTable::add([
			'CONVERSATION_ID' => $context->conversationId,
			'CREATED_AT' => new BxDateTime(),
			'ERROR' => $error,
			'INSTANCE_ID' => $instanceId,
			'REQUEST' => Json::encode(PayloadSanitizer::sanitize($payload)),
			'RESPONSE' => $response === null
				? null
				: Json::encode(PayloadSanitizer::sanitize($response)),
			'SOURCE' => $context->source->value,
			'TASK_ID' => $context->taskId,
			'TOKENS' => $tokens,
			'TOOL_CALL_ID' => $context->toolCallId,
			'USER_ID' => $context->userId,
		]);

		if (!$result->isSuccess()) {
			throw new RuntimeException(
				'Failed to write provider log: ' . implode('; ', $result->getErrorMessages())
			);
		}

		return (int)$result->getId();
	}

	/**
	 * Get the total number of tokens spent in a conversation.
	 * @return int
	 */
	public function getConversationTokens(int $conversationId): int
	{
		if ($conversationId <= 0) {
			return 0;
		}

		$rows = ProviderLogTable::query()
			->setSelect(['TOKENS'])
			->setFilter(['=CONVERSATION_ID' => $conversationId])
			->fetchAll();
		$total = 0;

		foreach ($rows as $row) {
			$total += (int)($row['TOKENS'] ?? 0);
		}

		return $total;
	}

	/**
	 * Get token usage of a conversation.
	 *
	 * Providers include cached prompt tokens into `total_tokens`, so the raw sum
	 * is higher than the actual spend. Cached tokens are billed at a lower rate,
	 * therefore they are separated from the billable amount.
	 *
	 * @param int $conversationId
	 * @return array{total: int, cached: int, billable: int, context: int}
	 */
	public function getConversationUsage(int $conversationId): array
	{
		$usage = [
			'total' => 0,
			'cached' => 0,
			'billable' => 0,
			'context' => 0,
		];

		if ($conversationId <= 0) {
			return $usage;
		}

		$rows = ProviderLogTable::query()
			->setSelect(['RESPONSE'])
			->setFilter(['=CONVERSATION_ID' => $conversationId])
			->setOrder(['ID' => 'ASC'])
			->fetchAll();

		foreach ($rows as $row) {
			$response = Json::tryDecode((string)($row['RESPONSE'] ?? ''));

			if (!is_array($response)) {
				continue;
			}

			$data = is_array($response['usage'] ?? null) ? $response['usage'] : [];
			$input = (int)($data['prompt_tokens'] ?? $data['input_tokens'] ?? 0);
			$output = (int)($data['completion_tokens'] ?? $data['output_tokens'] ?? 0);
			$total = (int)($data['total_tokens'] ?? 0);
			$cached = (int)(
				$data['prompt_tokens_details']['cached_tokens']
					?? $data['prompt_cache_hit_tokens']
					?? 0
			);

			if ($total <= 0) {
				$total = $input + $output;
			}

			$usage['total'] += $total;
			$usage['cached'] += $cached;
			$usage['billable'] += max(0, $input - $cached) + $output;
			$usage['context'] = $input;
		}

		return $usage;
	}
}
