<?php

declare(strict_types=1);

namespace WD\AI\Command\File;

use JsonException;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\Json\Jq\Evaluator;
use WD\AI\Command\Json\Jq\Formatter;
use WD\AI\Command\Json\Jq\Lexer;
use WD\AI\Command\Json\Jq\Parser;

#[ReadCommand(id: 'file:json.query')]
final class FileJsonQuery extends AbstractCommand
{
	private const MAX_SIZE = 5242880;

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
				'filter' => [
					'description' => $this->loc('PARAM_FILTER'),
					'minLength' => 1,
					'type' => 'string',
				],
				'path' => [
					'description' => $this->loc('PARAM_PATH'),
					'type' => 'string',
				],
				'content' => [
					'description' => $this->loc('PARAM_CONTENT'),
					'type' => 'string',
				],
				'raw' => [
					'default' => false,
					'description' => $this->loc('PARAM_RAW'),
					'type' => 'boolean',
				],
				'compact' => [
					'default' => false,
					'description' => $this->loc('PARAM_COMPACT'),
					'type' => 'boolean',
				],
				'sort_keys' => [
					'default' => false,
					'description' => $this->loc('PARAM_SORT_KEYS'),
					'type' => 'boolean',
				],
				'indent' => [
					'default' => 2,
					'description' => $this->loc('PARAM_INDENT'),
					'maximum' => 8,
					'minimum' => 0,
					'type' => 'integer',
				],
				'lines' => [
					'default' => false,
					'description' => $this->loc('PARAM_LINES'),
					'type' => 'boolean',
				],
			],
			'required' => ['filter'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'result' => [
					'properties' => [
						'output' => ['type' => ['array', 'string']],
					],
					'type' => 'object',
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
			$this->loc('HINT_SUBSET'),
			$this->loc('HINT_INPUT'),
			$this->loc('HINT_RAW'),
			$this->loc('HINT_OUTPUT'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'filter' => '.items[] | select(.active) | {id, name}',
			'content' => '{"items":[{"id":1,"name":"One","active":true}]}',
		];
	}

	protected function doExecute(array $params): array
	{
		$filter = trim((string)($params['filter'] ?? ''));

		if ($filter === '') {
			throw new CommandException($this->loc('ERROR_FILTER'));
		}

		$source = $this->loadInput($params);
		$tokens = (new Lexer())->tokenize($filter);
		$ast = (new Parser($tokens))->parse();

		try {
			$input = json_decode(
				$source,
				false,
				512,
				JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING
			);
		} catch (JsonException $exception) {
			throw new CommandException($this->loc('ERROR_JSON', ['#MESSAGE#' => $exception->getMessage()]));
		}

		$values = (new Evaluator())->evaluate($ast, $input);
		$raw = ($params['raw'] ?? false) === true;
		$compact = ($params['compact'] ?? false) === true;
		$sortKeys = ($params['sort_keys'] ?? false) === true;
		$indent = max(0, min((int)($params['indent'] ?? 2), 8));
		$formatter = new Formatter();
		$output = [];

		foreach ($values as $value) {
			$output[] = $raw && is_string($value)
				? $value
				: $formatter->format($value, $indent, $compact, $sortKeys);
		}

		$text = implode("\n", $output);

		if (($params['lines'] ?? false) === true) {
			return ['result' => ['output' => $text === '' ? [] : explode("\n", $text)]];
		}

		return ['result' => ['output' => $text]];
	}

	/**
	 * @param array<string, mixed> $params
	 * @throws CommandException
	 */
	private function loadInput(array $params): string
	{
		$content = $params['content'] ?? null;
		$path = trim((string)($params['path'] ?? ''));

		if (is_string($content)) {
			return $content;
		}

		if ($path === '') {
			throw new CommandException($this->loc('ERROR_INPUT'));
		}

		try {
			$absolute = FileData::resolveExisting($path);
		} catch (CommandException) {
			throw new CommandException($this->loc('ERROR_INPUT'));
		}

		FileData::assertReadAllowed($absolute);

		if (!is_file($absolute) || !FileData::can('fm_view_file', $absolute) || !is_readable($absolute)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_RIGHTS'));
		}

		if ((int)filesize($absolute) > self::MAX_SIZE) {
			throw new CommandException($this->loc('ERROR_TOO_LARGE'));
		}

		return (string)file_get_contents($absolute);
	}
}
