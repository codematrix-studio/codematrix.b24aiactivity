<?php

declare(strict_types=1);

namespace WD\AI\Command\Docs;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Docs\Repository;

#[ReadCommand(id: 'docs:get')]
final class DocsGet extends AbstractCommand
{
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
				'id' => [
					'description' => $this->loc('PARAM_ID'),
					'type' => 'string',
				],
				'limit' => [
					'default' => 50_000,
					'description' => $this->loc('PARAM_LIMIT'),
					'maximum' => 50_000,
					'minimum' => 1,
					'type' => 'integer',
				],
				'offset' => [
					'default' => 0,
					'description' => $this->loc('PARAM_OFFSET'),
					'minimum' => 0,
					'type' => 'integer',
				],
			],
			'required' => ['id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'content' => ['type' => 'string'],
				'id' => ['type' => 'string'],
				'path' => ['type' => 'string'],
				'section' => ['type' => 'string'],
				'title' => ['type' => 'string'],
				'total' => ['type' => 'integer'],
				'truncated' => ['type' => 'boolean'],
				'version' => ['type' => 'string'],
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
			$this->loc('HINT_ONE_TWO'),
			$this->loc('HINT_TRUNCATED'),
			$this->loc('HINT_NO_INVENT'),
		];
	}

	protected function doExecute(array $params): array
	{
		$repository = new Repository();

		if (!$repository->isAvailable()) {
			throw new CommandException($this->loc('ERROR_NOT_INSTALLED'));
		}

		$id = is_string($params['id'] ?? null) ? trim($params['id']) : '';

		if ($id === '') {
			throw new CommandException($this->loc('ERROR_ID'));
		}

		$article = $repository->getArticle(
			$id,
			(int)($params['offset'] ?? 0),
			(int)($params['limit'] ?? 50_000)
		);

		if ($article === null) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $id]));
		}

		return $article;
	}
}
