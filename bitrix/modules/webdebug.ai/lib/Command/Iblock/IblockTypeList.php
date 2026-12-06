<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Bitrix\IBlock;

#[ReadCommand(id: 'iblock:type.list')]
final class IblockTypeList extends AbstractCommand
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
						'additionalProperties' => true,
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

		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		return ['items' => array_values(IBlock::getTypes())];
	}
}
