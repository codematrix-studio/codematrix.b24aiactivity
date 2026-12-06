<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\IBlock;

#[ReadCommand(id: 'iblock:section.get')]
final class IblockSectionGet extends AbstractCommand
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
				'iproperty' => [
					'description' => $this->loc('TEXT_IPROPERTY'),
					'properties' => [
						'templates' => [
							'items' => [
								'properties' => [
									'CODE' => ['type' => 'string'],
									'INHERITED' => ['type' => 'boolean'],
									'TEMPLATE' => ['type' => 'string'],
								],
								'type' => 'object',
							],
							'type' => 'array',
						],
					],
					'type' => 'object',
				],
				'section' => [
					'description' => $this->loc('TEXT_SECTION_FIELDS'),
					'properties' => RowSchema::schema(IblockData::SECTION_FIELDS),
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

		$sectionId = (int)($params['id'] ?? 0);

		if ($sectionId <= 0) {
			throw new CommandException($this->loc('ERROR_ID'));
		}

		$section = IblockData::getSectionById($sectionId);
		$iblockId = (int)($section['IBLOCK_ID'] ?? 0);

		if (
			$section === null
			|| $iblockId <= 0
			|| !IblockAccess::canReadSection($iblockId, $sectionId)
		) {
			throw new CommandException($this->loc('ERROR_SECTION_NOT_FOUND', ['#ID#' => $sectionId]));
		}

		return [
			'iproperty' => [
				'templates' => IblockData::getSectionIpropertyTemplates($iblockId, $sectionId),
			],
			'section' => $section,
		];
	}
}
