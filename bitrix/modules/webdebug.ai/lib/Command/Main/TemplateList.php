<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CSiteTemplate as BxSiteTemplate;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'main:template.list')]
final class TemplateList extends AbstractCommand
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
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'properties' => [
							'DESCRIPTION' => ['type' => 'string'],
							'ID' => ['type' => 'string'],
							'NAME' => ['type' => 'string'],
							'PATH' => ['type' => 'string'],
							'SORT' => ['type' => 'integer'],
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
			$this->loc('HINT_PATH'),
			$this->loc('HINT_SOURCE'),
		];
	}

	protected function doExecute(array $params): array
	{
		unset($params);

		$result = BxSiteTemplate::GetList(
			['name' => 'asc', 'sort' => 'asc'],
			[],
			['DESCRIPTION', 'ID', 'NAME', 'SORT']
		);
		$items = [];

		while ($row = $result->Fetch()) {
			$items[] = [
				'DESCRIPTION' => (string)($row['DESCRIPTION'] ?? ''),
				'ID' => (string)($row['ID'] ?? ''),
				'NAME' => (string)($row['NAME'] ?? ''),
				'PATH' => (string)($row['PATH'] ?? ''),
				'SORT' => (int)($row['SORT'] ?? 0),
			];
		}

		return ['items' => $items];
	}
}
