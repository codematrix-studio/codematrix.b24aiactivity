<?php

declare(strict_types=1);

namespace WD\AI\Command\Highloadblock;

use WD\AI\Access\HighloadBlock as HighloadAccess;
use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'highloadblock:element.list')]
final class HighloadElementList extends AbstractCommand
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
				'block_id' => [
					'description' => $this->loc('PARAM_BLOCK_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'limit' => [
					'default' => 50,
					'description' => $this->loc('PARAM_LIMIT'),
					'maximum' => 500,
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['block_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'additionalProperties' => true,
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
			$this->loc('HINT_BLOCK'),
			$this->loc('HINT_FIELDS'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['block_id' => 147, 'limit' => 20];
	}

	protected function doExecute(array $params): array
	{
		$blockId = (int)($params['block_id'] ?? 0);

		if (!HighloadData::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canRead('highloadblock') || !HighloadAccess::canRead($blockId)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$limit = max(1, min((int)($params['limit'] ?? 50), 500));
		$dataClass = HighloadData::getDataClass($blockId);
		$items = $dataClass::getList([
			'limit' => $limit,
			'order' => ['ID' => 'ASC'],
			'select' => ['*'],
		])->fetchAll();

		return ['items' => $items];
	}
}
