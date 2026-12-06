<?php

declare(strict_types=1);

namespace WD\AI\Protocol;

use InvalidArgumentException;

use WD\AI\Conversation\Store;
use WD\AI\Provider\Exception\ProviderException;
use WD\AI\Provider\Manager;
use WD\AI\Provider\ModelCatalog;

/**
 * Fits conversation history into the model context window.
 *
 * The system prompt, tool schemas and the response budget are reserved first.
 * History is then kept by complete turns, from newest to oldest.
 */
final class ContextBudget
{
	private const CHARS_PER_TOKEN = 3;

	private const DEFAULT_CONTEXT_WINDOW = 32768;

	private const LAST_TURN_FIELD_LIMITS = [16000, 6000, 2000, 500];

	private const MIN_OUTPUT_TOKENS = 1024;

	private const SAFETY_TOKENS = 2048;

	public function __construct(
		private readonly Manager $providers,
		private readonly ModelCatalog $catalog,
	) {
	}

	/**
	 * Trim stored conversation messages to the available context budget.
	 *
	 * @param list<array<string, mixed>> $messages
	 * @param list<array<string, mixed>> $tools
	 * @return list<array<string, mixed>>
	 */
	public function fit(
		array $messages,
		string $instanceId,
		string $model,
		string $systemPrompt,
		array $tools = [],
	): array {
		return self::trimToBudget(
			$messages,
			$this->getTokenBudget($instanceId, $model, $systemPrompt, $tools)
		);
	}

	/**
	 * Keep complete turns, newest first, within the token budget.
	 *
	 * @param list<array<string, mixed>> $messages
	 * @return list<array<string, mixed>>
	 */
	public static function trimToBudget(array $messages, int $budget): array
	{
		if ($messages === []) {
			return [];
		}

		$groups = self::groupByTurns($messages);
		$last = array_pop($groups);

		if ($last === null) {
			return [];
		}

		if (self::estimateMessages($last) > $budget) {
			foreach (self::LAST_TURN_FIELD_LIMITS as $limit) {
				$last = self::limitStrings($last, $limit);

				if (self::estimateMessages($last) <= $budget) {
					break;
				}
			}
		}

		$selected = [$last];
		$used = self::estimateMessages($last);

		foreach (array_reverse($groups) as $group) {
			$size = self::estimateMessages($group);

			if ($used + $size > $budget) {
				break;
			}

			array_unshift($selected, $group);
			$used += $size;
		}

		$result = [];

		foreach ($selected as $group) {
			array_push($result, ...$group);
		}

		return $result;
	}

	/**
	 * @param list<array<string, mixed>> $messages
	 * @return list<list<array<string, mixed>>>
	 */
	private static function groupByTurns(array $messages): array
	{
		$groups = [];
		$current = [];

		foreach ($messages as $message) {
			$role = (string)($message['role'] ?? '');

			if ($role === Store::ROLE_USER && $current !== []) {
				$groups[] = $current;
				$current = [];
			}

			$current[] = $message;
		}

		if ($current !== []) {
			$groups[] = $current;
		}

		return $groups;
	}

	/**
	 * @param list<array<string, mixed>> $messages
	 */
	private static function estimateMessages(array $messages): int
	{
		$tokens = 0;

		foreach ($messages as $message) {
			$tokens += 4 + self::estimateValue($message);
		}

		return $tokens;
	}

	private static function estimateValue(mixed $value): int
	{
		if (is_string($value)) {
			if (str_starts_with($value, 'data:image/')) {
				return 1200;
			}

			return max(1, (int)ceil(mb_strlen($value) / self::CHARS_PER_TOKEN));
		}

		if (is_int($value) || is_float($value) || is_bool($value)) {
			return 4;
		}

		if (is_array($value)) {
			$tokens = 0;

			foreach ($value as $key => $item) {
				$tokens += is_string($key) ? self::estimateValue($key) : 0;
				$tokens += self::estimateValue($item);
			}

			return $tokens + 4;
		}

		return 0;
	}

	/**
	 * Truncate long strings inside the messages without changing their shape.
	 *
	 * @param list<array<string, mixed>> $messages
	 * @return list<array<string, mixed>>
	 */
	private static function limitStrings(array $messages, int $limit): array
	{
		$result = [];

		foreach ($messages as $message) {
			$result[] = self::limitValue($message, $limit);
		}

		return $result;
	}

	private static function limitValue(mixed $value, int $limit): mixed
	{
		if (is_string($value)) {
			if (mb_strlen($value) <= $limit) {
				return $value;
			}

			return mb_substr($value, 0, max(1, $limit - 1)) . '…';
		}

		if (is_array($value)) {
			$result = [];

			foreach ($value as $key => $item) {
				$result[$key] = self::limitValue($item, $limit);
			}

			return $result;
		}

		return $value;
	}

	/**
	 * @param list<array<string, mixed>> $tools
	 */
	private function getTokenBudget(
		string $instanceId,
		string $model,
		string $systemPrompt,
		array $tools,
	): int {
		$window = self::DEFAULT_CONTEXT_WINDOW;
		$maxOutput = 0;

		$settings = null;

		try {
			$settings = $instanceId === '' ? null : $this->providers->getInstance($instanceId);
		} catch (InvalidArgumentException) {
			$settings = null;
		}

		$maxTokens = is_array($settings) && is_int($settings['max_tokens'] ?? null)
			? $settings['max_tokens']
			: 16384;

		try {
			foreach ($this->catalog->get($instanceId) as $item) {
				if (($item['id'] ?? null) !== $model) {
					continue;
				}

				if (is_int($item['context_window'] ?? null) && $item['context_window'] > 0) {
					$window = $item['context_window'];
				}

				if (is_int($item['max_output_tokens'] ?? null) && $item['max_output_tokens'] > 0) {
					$maxOutput = $item['max_output_tokens'];
				}

				break;
			}
		} catch (InvalidArgumentException | ProviderException) {
			$window = self::DEFAULT_CONTEXT_WINDOW;
		}

		$output = max(self::MIN_OUTPUT_TOKENS, $maxTokens);

		if ($maxOutput > 0) {
			$output = min($output, $maxOutput);
		}

		$output = min($output, max(self::MIN_OUTPUT_TOKENS, (int)floor($window / 2)));
		$overhead = self::estimateValue($systemPrompt) + self::estimateValue($tools) + self::SAFETY_TOKENS;

		return max(512, $window - $output - $overhead);
	}
}
