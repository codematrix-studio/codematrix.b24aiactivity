<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlockElement;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Bitrix\IBlock;

#[MutatingCommand(id: 'iblock:element.delete')]
final class IblockElementDelete extends AbstractCommand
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
				'element' => [
					'properties' => [
						'DELETED' => ['type' => 'boolean'],
						'ID' => ['type' => 'integer'],
					],
					'type' => 'object',
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$elementId = (int)($params['id'] ?? 0);
		$iblockId = $elementId > 0 ? IblockData::getElementIblockId($elementId) : null;

		if ($iblockId === null || !IblockAccess::canDeleteElement($iblockId, $elementId)) {
			throw new CommandException($this->loc('ERROR_ELEMENT_NOT_FOUND_DELETE', ['#ID#' => $elementId]));
		}

		if (!CIBlockElement::Delete($elementId)) {
			throw new CommandException($this->loc('ERROR_DELETE'));
		}

		return [
			'element' => [
				'DELETED' => true,
				'ID' => $elementId,
			],
		];
	}
}
