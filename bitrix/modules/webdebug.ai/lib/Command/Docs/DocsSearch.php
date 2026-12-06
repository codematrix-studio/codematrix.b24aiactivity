<?php

declare(strict_types=1);

namespace WD\AI\Command\Docs;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Docs\Repository;

#[ReadCommand(id: 'docs:search')]
final class DocsSearch extends AbstractCommand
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
				'query' => [
					'description' => $this->loc('PARAM_QUERY'),
					'type' => 'string',
				],
				'limit' => [
					'default' => 10,
					'description' => $this->loc('PARAM_LIMIT'),
					'maximum' => 20,
					'minimum' => 1,
					'type' => 'integer',
				],
				'section' => [
					'description' => $this->loc('PARAM_SECTION'),
					'type' => 'string',
				],
			],
			'required' => ['query'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => ['type' => 'object'],
					'type' => 'array',
				],
				'query' => ['type' => 'string'],
				'section' => ['type' => 'string'],
				'total' => ['type' => 'integer'],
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
			$this->loc('HINT_SECTION'),
			$this->loc('HINT_CODE_ONLY'),
			$this->loc('HINT_TITLES'),
			$this->loc('HINT_GET'),
		];
	}

	protected function doExecute(array $params): array
	{
		$repository = new Repository();

		if (!$repository->isAvailable()) {
			throw new CommandException($this->loc('ERROR_NOT_INSTALLED'));
		}

		$section = is_string($params['section'] ?? null) ? trim($params['section']) : '';
		$query = is_string($params['query'] ?? null) ? trim($params['query']) : '';

		if ($query === '') {
			throw new CommandException($this->loc('ERROR_QUERY'));
		}

		$limit = (int)($params['limit'] ?? 10);
		$items = $repository->search($query, $section === '' ? null : $section, $limit);
		$manifest = $repository->getManifest();

		return [
			'items' => $items,
			'query' => $query,
			'section' => $section,
			'total' => count($items),
			'version' => (string)($manifest['commit'] ?? ''),
		];
	}
}
