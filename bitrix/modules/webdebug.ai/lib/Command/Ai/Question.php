<?php

declare(strict_types=1);

namespace WD\AI\Command\Ai;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Conversation\PendingQuestion;
use WD\AI\Localization\Loc;

#[ReadCommand(id: 'ai:question')]
final class Question extends AbstractCommand
{
	public const ID = 'ai:question';

	private const ID_PATTERN = '#^[a-z0-9][a-z0-9_-]{0,31}$#';

	private const MAX_ANSWER_LENGTH = 1000;

	private const MAX_OPTIONS = 100;

	private const MAX_QUESTIONS = 5;

	private const MAX_QUESTION_LENGTH = 1000;

	/**
	 * Validate the command arguments and normalize the questions.
	 *
	 * @param array<mixed> $arguments
	 * @throws CommandException
	 * @return list<array<string, mixed>>
	 */
	public static function normalize(array $arguments): array
	{
		$items = $arguments['questions'] ?? null;

		if (!is_array($items) || $items === []) {
			throw new CommandException(self::message('ERROR_QUESTIONS'));
		}

		if (count($items) > self::MAX_QUESTIONS) {
			throw new CommandException(self::message('ERROR_QUESTION_LIMIT', [
				'#MAX#' => self::MAX_QUESTIONS,
			]));
		}

		$questions = [];
		$ids = [];

		foreach (array_values($items) as $item) {
			if (!is_array($item)) {
				throw new CommandException(self::message('ERROR_QUESTIONS'));
			}

			$id = trim((string)($item['id'] ?? ''));

			if (!preg_match(self::ID_PATTERN, $id)) {
				throw new CommandException(self::message('ERROR_QUESTION_ID'));
			}

			if (isset($ids[$id])) {
				throw new CommandException(self::message('ERROR_QUESTION_DUPLICATE', [
					'#ID#' => $id,
				]));
			}

			$ids[$id] = true;
			$text = trim((string)($item['question'] ?? ''));

			if ($text === '') {
				throw new CommandException(self::message('ERROR_QUESTION_TEXT'));
			}

			$display = strtolower(trim((string)($item['display'] ?? 'options')));

			if (!in_array($display, ['options', 'select'], true)) {
				throw new CommandException(self::message('ERROR_DISPLAY'));
			}

			$questions[] = [
				'custom' => ($item['custom'] ?? false) === true,
				'display' => $display,
				'header' => self::line((string)($item['header'] ?? ''), 80),
				'id' => $id,
				'multiple' => ($item['multiple'] ?? false) === true,
				'options' => self::normalizeOptions($item['options'] ?? null),
				'question' => mb_substr($text, 0, self::MAX_QUESTION_LENGTH),
			];
		}

		return $questions;
	}

	/**
	 * Validate the user answers against the pending question.
	 *
	 * @param array<mixed> $answers
	 * @throws CommandException
	 * @return list<array{id: string, values: list<string>}>
	 */
	public static function resolveAnswers(PendingQuestion $question, array $answers): array
	{
		$questions = [];

		foreach ($question->questions as $item) {
			if (is_string($item['id'] ?? null)) {
				$questions[$item['id']] = $item;
			}
		}

		$submitted = [];

		foreach ($answers as $answer) {
			if (!is_array($answer)) {
				continue;
			}

			$id = is_string($answer['id'] ?? null) ? $answer['id'] : '';

			if ($id === '' || !isset($questions[$id])) {
				throw new CommandException(self::message('ERROR_ANSWER_UNKNOWN', [
					'#ID#' => $id,
				]));
			}

			if (isset($submitted[$id])) {
				throw new CommandException(self::message('ERROR_ANSWER_DUPLICATE', [
					'#ID#' => $id,
				]));
			}

			$values = $answer['values'] ?? null;

			if (!is_array($values)) {
				throw new CommandException(self::message('ERROR_ANSWER_REQUIRED', [
					'#ID#' => $id,
				]));
			}

			$submitted[$id] = $values;
		}

		$result = [];

		foreach ($questions as $id => $item) {
			if (!isset($submitted[$id])) {
				throw new CommandException(self::message('ERROR_ANSWER_REQUIRED', [
					'#ID#' => $id,
				]));
			}

			$values = array_values(array_unique(array_filter(
				array_map(
					static fn(mixed $value): string => trim((string)$value),
					$submitted[$id]
				),
				static fn(string $value): bool => $value !== ''
			)));

			if ($values === []) {
				throw new CommandException(self::message('ERROR_ANSWER_REQUIRED', [
					'#ID#' => $id,
				]));
			}

			if (($item['multiple'] ?? false) !== true && count($values) > 1) {
				throw new CommandException(self::message('ERROR_ANSWER_SINGLE', [
					'#ID#' => $id,
				]));
			}

			if (count($values) > self::MAX_OPTIONS + 1) {
				throw new CommandException(self::message('ERROR_ANSWER_LIMIT', [
					'#MAX#' => self::MAX_OPTIONS,
				]));
			}

			$labels = [];

			foreach ($item['options'] as $option) {
				if (is_array($option) && is_string($option['label'] ?? null)) {
					$labels[] = $option['label'];
				}
			}

			foreach ($values as $index => $value) {
				if (($item['custom'] ?? false) !== true && !in_array($value, $labels, true)) {
					throw new CommandException(self::message('ERROR_ANSWER_OPTION', [
						'#ID#' => $id,
					]));
				}

				$values[$index] = mb_substr($value, 0, self::MAX_ANSWER_LENGTH);
			}

			$result[] = [
				'id' => $id,
				'values' => $values,
			];
		}

		return $result;
	}

	public function getTitle(): string
	{
		return $this->loc('TITLE');
	}

	public function getDescription(): string
	{
		return $this->loc('DESCRIPTION');
	}

	public function getParameters(): array
	{
		return [
			'additionalProperties' => false,
			'properties' => [
				'questions' => [
					'items' => [
						'additionalProperties' => false,
						'properties' => [
							'custom' => [
								'description' => $this->loc('PARAM_CUSTOM'),
								'type' => 'boolean',
							],
							'display' => [
								'default' => 'options',
								'description' => $this->loc('PARAM_DISPLAY'),
								'enum' => ['options', 'select'],
								'type' => 'string',
							],
							'header' => [
								'description' => $this->loc('PARAM_HEADER'),
								'maxLength' => 80,
								'type' => 'string',
							],
							'id' => [
								'description' => $this->loc('PARAM_ID'),
								'pattern' => self::ID_PATTERN,
								'type' => 'string',
							],
							'multiple' => [
								'description' => $this->loc('PARAM_MULTIPLE'),
								'type' => 'boolean',
							],
							'options' => [
								'items' => [
									'additionalProperties' => false,
									'properties' => [
										'description' => [
											'maxLength' => 300,
											'type' => 'string',
										],
										'label' => [
											'maxLength' => 100,
											'minLength' => 1,
											'type' => 'string',
										],
									],
									'required' => ['label'],
									'type' => 'object',
								],
								'maxItems' => self::MAX_OPTIONS,
								'minItems' => 2,
								'type' => 'array',
							],
							'question' => [
								'maxLength' => self::MAX_QUESTION_LENGTH,
								'minLength' => 1,
								'type' => 'string',
							],
						],
						'required' => ['id', 'question', 'options'],
						'type' => 'object',
					],
					'maxItems' => self::MAX_QUESTIONS,
					'minItems' => 1,
					'type' => 'array',
				],
			],
			'required' => ['questions'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'answers' => [
					'items' => [
						'properties' => [
							'id' => ['type' => 'string'],
							'values' => [
								'items' => ['type' => 'string'],
								'type' => 'array',
							],
						],
						'type' => 'object',
					],
					'type' => 'array',
				],
			],
			'type' => 'object',
		];
	}

	/**
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [
			$this->loc('HINT_ALONE'),
			$this->loc('HINT_OPTIONS'),
			$this->loc('HINT_SELECT'),
			$this->loc('HINT_CUSTOM'),
			$this->loc('HINT_TEXT'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'questions' => [
				[
					'custom' => true,
					'header' => 'Инфоблок',
					'id' => 'iblock',
					'options' => [
						['label' => 'Новости'],
						['label' => 'Каталог'],
					],
					'question' => 'Какой инфоблок использовать?',
				],
			],
		];
	}

	protected function doExecute(array $params): array
	{
		self::normalize($params);

		throw new CommandException($this->loc('ERROR_ALONE'));
	}

	/**
	 * @param mixed $value
	 * @throws CommandException
	 * @return list<array{label: string, description: string}>
	 */
	private static function normalizeOptions(mixed $value): array
	{
		if (!is_array($value) || count($value) < 2) {
			throw new CommandException(self::message('ERROR_OPTIONS'));
		}

		if (count($value) > self::MAX_OPTIONS) {
			throw new CommandException(self::message('ERROR_OPTION_LIMIT', [
				'#MAX#' => self::MAX_OPTIONS,
			]));
		}

		$options = [];
		$labels = [];

		foreach (array_values($value) as $option) {
			if (!is_array($option)) {
				throw new CommandException(self::message('ERROR_OPTIONS'));
			}

			$label = trim((string)($option['label'] ?? ''));

			if ($label === '') {
				throw new CommandException(self::message('ERROR_OPTION_LABEL'));
			}

			$label = mb_substr($label, 0, 100);

			if (isset($labels[$label])) {
				throw new CommandException(self::message('ERROR_OPTION_DUPLICATE', [
					'#LABEL#' => $label,
				]));
			}

			$labels[$label] = true;
			$options[] = [
				'description' => mb_substr(trim((string)($option['description'] ?? '')), 0, 300),
				'label' => $label,
			];
		}

		return $options;
	}

	private static function line(string $value, int $limit): string
	{
		$value = preg_replace('/\s+/u', ' ', trim($value)) ?? $value;

		return mb_substr($value, 0, $limit);
	}

	/**
	 * @param array<string, scalar|null>|null $replace
	 */
	private static function message(string $key, ?array $replace = null): string
	{
		return (string)Loc::getMessage($key, $replace, class: self::class);
	}
}
