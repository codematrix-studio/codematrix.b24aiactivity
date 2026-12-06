<?php

declare(strict_types=1);

namespace WD\AI\Command\Highloadblock;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'highloadblock:block.get')]
final class HighloadBlockGet extends AbstractCommand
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
					'minimum' => 1,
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
				'block' => [
					'properties' => [
						'FIELDS_COUNT' => ['type' => 'integer'],
						'ID' => ['type' => 'integer'],
						'NAME' => ['type' => 'string'],
						'TABLE_NAME' => ['type' => 'string'],
						'TITLE' => ['type' => 'string'],
					],
					'type' => 'object',
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		$blockId = (int)($params['id'] ?? 0);

		if (!HighloadData::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canRead('highloadblock')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$block = $blockId > 0 ? HighloadData::getBlock($blockId) : null;

		if ($block === null) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $blockId]));
		}

		return ['block' => $block];
	}
}
