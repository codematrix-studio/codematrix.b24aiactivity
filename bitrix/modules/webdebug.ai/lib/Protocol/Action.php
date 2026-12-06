<?php

declare(strict_types=1);

namespace WD\AI\Protocol;

/**
 * One structured assistant action.
 */
final class Action
{
	public const TYPE_CANCELLED = 'cancelled';

	public const TYPE_ERROR = 'error';

	public const TYPE_FINAL = 'final';

	public const TYPE_MESSAGE = 'message';

	public const TYPE_PLAN = 'plan';

	public const TYPE_QUESTION = 'question';

	public const TYPE_SWITCH_MODE = 'switch_mode';

	public const TYPE_TOOL_CALL = 'tool_call';

	public const TYPE_TOOL_RESULT = 'tool_result';

	/**
	 * @param array<string, mixed> $arguments
	 * @param list<array<string, mixed>> $steps
	 */
	public function __construct(
		public readonly string $type,
		public readonly string $text = '',
		public readonly string $command = '',
		public readonly array $arguments = [],
		public readonly array $steps = [],
		public readonly string $toolCallId = '',
		public readonly string $mode = '',
		public readonly string $comment = '',
		public readonly string $title = '',
	) {
	}

	/**
	 * Get the action as an API and storage payload.
	 * @return array<string, mixed>
	 */
	public function toArray(): array
	{
		$result = ['type' => $this->type];

		if ($this->text !== '') {
			$result['text'] = $this->text;
		}

		if ($this->command !== '') {
			$result['command'] = $this->command;
		}

		if ($this->arguments !== []) {
			$result['arguments'] = $this->arguments;
		}

		if ($this->steps !== []) {
			$result['steps'] = $this->steps;
		}

		if ($this->toolCallId !== '') {
			$result['tool_call_id'] = $this->toolCallId;
		}

		if ($this->mode !== '') {
			$result['mode'] = $this->mode;
		}

		if ($this->comment !== '') {
			$result['comment'] = $this->comment;
		}

		if ($this->title !== '') {
			$result['title'] = $this->title;
		}

		return $result;
	}
}
