<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlockElement;
use CIBlockResult;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\IBlock;

#[ReadCommand(id: 'iblock:element.get')]
final class IblockElementGet extends AbstractCommand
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
					'description' => $this->loc('TEXT_ELEMENT_FIELDS'),
					'properties' => RowSchema::schema(IblockData::ELEMENT_FIELDS),
					'type' => 'object',
				],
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
				'properties' => [
					'description' => $this->loc('TEXT_PROPERTIES'),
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
			$this->loc('HINT_USAGE'),
			$this->loc('HINT_ID'),
			$this->loc('HINT_SEARCH'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['id' => 123];
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$elementId = (int)($params['id'] ?? 0);

		if ($elementId <= 0) {
			throw new CommandException($this->loc('ERROR_ID'));
		}

		$result = CIBlockElement::GetList(
			[],
			[
				'CHECK_PERMISSIONS' => 'Y',
				'ID' => $elementId,
			],
			false,
			false,
			array_keys(IblockData::ELEMENT_FIELDS)
		);

		$row = false;

		if ($result instanceof CIBlockResult) {
			$row = $result->Fetch();
		}

		if (!is_array($row)) {
			throw new CommandException($this->loc('ERROR_ELEMENT_NOT_FOUND_READ', ['#ID#' => $elementId]));
		}

		$iblockId = (int)($row['IBLOCK_ID'] ?? 0);

		if ($iblockId <= 0 || !IblockAccess::canReadElement($iblockId, $elementId)) {
			throw new CommandException($this->loc('ERROR_ELEMENT_NOT_FOUND_READ', ['#ID#' => $elementId]));
		}

		return [
			'element' => RowSchema::normalize($row, IblockData::ELEMENT_FIELDS),
			'iproperty' => [
				'templates' => IblockData::getIpropertyTemplates($iblockId, $elementId),
			],
			'properties' => IblockData::getProperties($iblockId, $elementId),
		];
	}
}
