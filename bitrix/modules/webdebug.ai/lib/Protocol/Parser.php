<?php

declare(strict_types=1);

namespace WD\AI\Protocol;

use WD\AI\Localization\Loc;
use WD\AI\Provider\Response;

/**
 * Parses a provider response into structured actions.
 *
 * Native tool calls take priority; a plain text answer or a JSON protocol in
 * the message content is the fallback for providers without tool calling.
 */
final class Parser
{
	public function __construct(
		private readonly ToolMapper $mapper,
	) {
	}

	/**
	 * Parse the response.
	 *
	 * @return list<Action>
	 */
	public function parse(Response $response): array
	{
		if ($response->toolCalls !== []) {
			$actions = [];

			foreach ($response->toolCalls as $call) {
				if ($call['name'] === ToolMapper::NOOP_TOOL) {
					continue;
				}

				if ($call['name'] === ToolMapper::MODE_TOOL) {
					$arguments = $call['arguments'];
					$comment = $this->extractComment($arguments);
					$title = $this->extractTitle($arguments);
					$actions[] = new Action(
						Action::TYPE_SWITCH_MODE,
						is_string($arguments['message'] ?? null)
							? trim($arguments['message'])
							: '',
						'',
						[],
						[],
						'',
						is_string($arguments['mode'] ?? null)
							? trim($arguments['mode'])
							: '',
						$comment,
						$title
					);
					continue;
				}

				$command = $this->mapper->resolve($call['name']);
				$arguments = $call['arguments'];
				$comment = $this->extractComment($arguments);
				$title = $this->extractTitle($arguments);

				/*
				 * An unknown tool name is kept as a tool call so the executor
				 * returns the error to the model instead of failing the task.
				 */
				$actions[] = new Action(
					Action::TYPE_TOOL_CALL,
					'',
					$command ?? $call['name'],
					$arguments,
					[],
					$call['id'],
					'',
					$comment,
					$title
				);
			}

			if ($actions !== []) {
				return $actions;
			}
		}

		return [$this->parseText($response->text, $response->finishReason)];
	}

	/**
	 * Parse a text answer: a JSON action or a plain message.
	 * @return Action
	 */
	private function parseText(string $text, string $finishReason = ''): Action
	{
		$text = trim($text);
		$data = $this->decodeJson($text);

		if (!is_array($data) || !is_string($data['type'] ?? null)) {
			if ($finishReason === 'length') {
				return new Action(
					Action::TYPE_ERROR,
					(string)Loc::getMessage('ERROR_ANSWER_TRUNCATED', class: self::class)
				);
			}

			return new Action(Action::TYPE_MESSAGE, $text);
		}

		$type = $data['type'];
		$message = is_string($data['message'] ?? null) ? trim($data['message']) : '';
		$title = is_string($data['title'] ?? null) ? trim($data['title']) : '';

		return match ($type) {
			Action::TYPE_PLAN => new Action(
				Action::TYPE_PLAN,
				$message,
				'',
				[],
				$this->parseSteps($data['steps'] ?? null),
				'',
				is_string($data['mode'] ?? null) ? $data['mode'] : '',
				title: $title
			),
			Action::TYPE_MESSAGE => new Action(Action::TYPE_MESSAGE, $message, title: $title),
			Action::TYPE_QUESTION => new Action(Action::TYPE_QUESTION, $message, title: $title),
			Action::TYPE_FINAL => new Action(
				Action::TYPE_FINAL,
				$message,
				title: $title
			),
			Action::TYPE_ERROR => new Action(Action::TYPE_ERROR, $message, title: $title),
			Action::TYPE_SWITCH_MODE => new Action(
				Action::TYPE_SWITCH_MODE,
				$message,
				'',
				[],
				[],
				'',
				is_string($data['mode'] ?? null) ? $data['mode'] : '',
				title: $title
			),
			Action::TYPE_TOOL_CALL => $this->parseToolCall($data),
			default => new Action(Action::TYPE_MESSAGE, $text),
		};
	}

	/**
	 * @param array<string, mixed> $data
	 * @return Action
	 */
	private function parseToolCall(array $data): Action
	{
		$command = is_string($data['command'] ?? null) ? $data['command'] : '';
		$arguments = is_array($data['arguments'] ?? null) ? $data['arguments'] : [];
		$comment = $this->extractComment($arguments, $data['comment'] ?? null);
		$title = $this->extractTitle($arguments, $data['title'] ?? null);
		$callId = is_string($data['tool_call_id'] ?? null)
			? trim($data['tool_call_id'])
			: '';

		if ($callId === '') {
			$callId = 'call_' . bin2hex(random_bytes(8));
		}

		return new Action(
			Action::TYPE_TOOL_CALL,
			'',
			$command,
			$arguments,
			[],
			$callId,
			'',
			$comment,
			$title
		);
	}

	/**
	 * Remove the model comment from the command arguments.
	 *
	 * @param array<mixed> $arguments
	 */
	private function extractComment(array &$arguments, mixed $fallback = null): string
	{
		$comment = is_string($arguments['comment'] ?? null)
			? trim($arguments['comment'])
			: '';

		unset($arguments['comment']);

		if ($comment === '' && is_string($fallback)) {
			$comment = trim($fallback);
		}

		return mb_substr($comment, 0, 120);
	}

	/**
	 * Remove the model title from the command arguments.
	 *
	 * @param array<mixed> $arguments
	 */
	private function extractTitle(array &$arguments, mixed $fallback = null): string
	{
		$title = is_string($arguments['title'] ?? null)
			? trim($arguments['title'])
			: '';

		unset($arguments['title']);

		if ($title === '' && is_string($fallback)) {
			$title = trim($fallback);
		}

		$title = preg_replace('/\s+/u', ' ', $title) ?? $title;

		return mb_substr($title, 0, 120);
	}

	/**
	 * Decode a JSON action, tolerating a surrounding Markdown code fence.
	 *
	 * @return array<string, mixed>|null
	 */
	private function decodeJson(string $text): ?array
	{
		$candidates = [$text];
		$unwrapped = $this->unwrapCodeFence($text);

		if ($unwrapped !== $text) {
			$candidates[] = $unwrapped;
		}

		foreach ($candidates as $candidate) {
			$data = json_decode($candidate, true);

			if (is_array($data)) {
				return $data;
			}
		}

		if (!str_starts_with($unwrapped, '{')) {
			return null;
		}

		$end = strrpos($unwrapped, '}');

		if ($end === false || $end === 0) {
			return null;
		}

		$data = json_decode(substr($unwrapped, 0, $end + 1), true);

		return is_array($data) ? $data : null;
	}

	/**
	 * Remove a surrounding Markdown code fence.
	 */
	private function unwrapCodeFence(string $text): string
	{
		if (preg_match('/^```[a-zA-Z0-9_-]*\s*(.*?)\s*```$/s', $text, $matches) === 1) {
			return trim($matches[1]);
		}

		if (preg_match('/^```[a-zA-Z0-9_-]*\s*(.*)$/s', $text, $matches) === 1) {
			return trim($matches[1]);
		}

		if (preg_match('/```[a-zA-Z0-9_-]*\s*(\{.*\})\s*```/s', $text, $matches) === 1) {
			return trim($matches[1]);
		}

		return $text;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function parseSteps(mixed $steps): array
	{
		if (!is_array($steps)) {
			return [];
		}

		$result = [];

		foreach ($steps as $step) {
			if (is_array($step)) {
				$result[] = $step;
			}
		}

		return $result;
	}
}
