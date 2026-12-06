<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\IBlock;

#[ReadCommand(id: 'iblock:element.sections')]
final class IblockElementSections extends AbstractCommand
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
				'element_id' => [
					'description' => $this->loc('PARAM_ELEMENT_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['element_id'],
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
							...RowSchema::schema(IblockData::SECTION_FIELDS),
							'path' => [
								'items' => [
									'properties' => [
										'ID' => ['type' => 'integer'],
										'NAME' => ['type' => 'string'],
									],
									'type' => 'object',
								],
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

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$elementId = (int)($params['element_id'] ?? 0);
		$iblockId = $elementId > 0 ? IblockData::getElementIblockId($elementId) : null;

		if ($iblockId === null || !IblockAccess::canReadElement($iblockId, $elementId)) {
			throw new CommandException($this->loc('ERROR_ELEMENT_NOT_FOUND_READ', ['#ID#' => $elementId]));
		}

		return ['items' => IblockData::getSections($iblockId, $elementId)];
	}
}
