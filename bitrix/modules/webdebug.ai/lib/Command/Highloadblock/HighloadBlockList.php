<?php

declare(strict_types=1);

namespace WD\AI\Command\Highloadblock;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'highloadblock:block.list')]
final class HighloadBlockList extends AbstractCommand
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
							'FIELDS_COUNT' => ['type' => 'integer'],
							'ID' => ['type' => 'integer'],
							'NAME' => ['type' => 'string'],
							'TABLE_NAME' => ['type' => 'string'],
							'TITLE' => ['type' => 'string'],
						],
						'type' => 'object',
					],
					'type' => 'array',
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		unset($params);

		if (!HighloadData::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canRead('highloadblock')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		return ['items' => HighloadData::getBlocks()];
	}
}
