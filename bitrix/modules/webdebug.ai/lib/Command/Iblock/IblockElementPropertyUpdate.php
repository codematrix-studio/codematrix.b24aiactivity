<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Bitrix\IBlock;

/**
 * Sets several element properties in one call with type-aware normalization.
 */
#[MutatingCommand(id: 'iblock:element.property.update')]
final class IblockElementPropertyUpdate extends AbstractCommand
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
				'property' => [
					'additionalProperties' => true,
					'description' => $this->loc('PARAM_PROPERTY'),
					'type' => 'object',
				],
			],
			'required' => ['element_id', 'property'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'properties' => [
					'additionalProperties' => [
						'properties' => [
							'code' => ['type' => 'string'],
							'items' => [
								'additionalProperties' => true,
								'items' => ['type' => 'object'],
								'type' => 'array',
							],
						],
						'type' => 'object',
					],
					'type' => 'object',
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
			$this->loc('HINT_READ'),
			$this->loc('HINT_VALUES'),
			$this->loc('HINT_REFERENCES'),
			$this->loc('HINT_HTML'),
			$this->loc('HINT_MONEY'),
			$this->loc('HINT_DESCRIPTION'),
			$this->loc('HINT_CLEAR'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'element_id' => 123,
			'properties' => [
				'TITLE' => [$this->loc('TEXT_EXAMPLE_VALUE')],
				'COLOR' => [1],
			],
		];
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$elementId = (int)($params['element_id'] ?? 0);

		if ($elementId <= 0) {
			throw new CommandException($this->loc('ERROR_ELEMENT_ID'));
		}

		$iblockId = IblockData::getElementIblockId($elementId);

		if ($iblockId === null || !IblockAccess::canWriteElement($iblockId, $elementId)) {
			throw new CommandException($this->loc('ERROR_ELEMENT_NOT_FOUND', ['#ID#' => $elementId]));
		}

		$prepared = PropertyValues::prepare($iblockId, $params['property'] ?? null);

		if ($prepared === []) {
			throw new CommandException($this->loc('ERROR_NO_PROPERTIES'));
		}

		PropertyValues::write($iblockId, $elementId, $prepared);

		return [
			'properties' => PropertyValues::read($iblockId, $elementId, array_keys($prepared)),
		];
	}
}
