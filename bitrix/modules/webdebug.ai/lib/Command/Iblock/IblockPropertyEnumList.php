<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlockProperty;
use CIBlockPropertyEnum;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\IBlock;

#[ReadCommand(id: 'iblock:property-enum.list')]
final class IblockPropertyEnumList extends AbstractCommand
{
	/**
	 * @var array<string, string>
	 */
	private const FIELDS = [
		'ID' => 'int',
		'PROPERTY_ID' => 'int',
		'VALUE' => 'string',
		'DEF' => 'bool',
		'SORT' => 'int',
		'XML_ID' => 'string',
		'EXTERNAL_ID' => 'string',
		'PROPERTY_NAME' => 'string',
		'PROPERTY_CODE' => 'string',
		'PROPERTY_SORT' => 'int',
		'TMP_ID' => 'string',
	];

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
				'iblock_id' => [
					'description' => $this->loc('PARAM_IBLOCK_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'property_id' => [
					'description' => $this->loc('PARAM_PROPERTY_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'property_code' => [
					'description' => $this->loc('PARAM_PROPERTY_CODE'),
					'type' => 'string',
				],
			],
			'required' => ['iblock_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'properties' => RowSchema::schema(self::FIELDS),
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
			$this->loc('HINT_FILTER'),
			$this->loc('HINT_USAGE'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['iblock_id' => 2, 'property_code' => 'COLOR'];
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$iblockId = (int)($params['iblock_id'] ?? 0);

		if ($iblockId <= 0 || !IblockAccess::canReadIblock($iblockId)) {
			throw new CommandException($this->loc('ERROR_IBLOCK_NOT_FOUND', ['#ID#' => $iblockId]));
		}

		$filter = ['IBLOCK_ID' => $iblockId];
		$propertyId = (int)($params['property_id'] ?? 0);

		if ($propertyId > 0) {
			$filter['PROPERTY_ID'] = $propertyId;
		} else {
			$propertyCode = trim((string)($params['property_code'] ?? ''));

			if ($propertyCode !== '') {
				$propertyId = $this->getPropertyId($iblockId, $propertyCode);

				if ($propertyId <= 0) {
					return ['items' => []];
				}

				$filter['PROPERTY_ID'] = $propertyId;
			}
		}

		$items = [];
		$result = CIBlockPropertyEnum::GetList(
			['SORT' => 'ASC', 'ID' => 'ASC'],
			$filter
		);

		while ($row = $result->Fetch()) {
			$items[] = RowSchema::normalize($row, self::FIELDS);
		}

		return ['items' => $items];
	}

	/**
	 * Resolve a property code to its ID.
	 */
	private function getPropertyId(int $iblockId, string $code): int
	{
		$result = CIBlockProperty::GetList(
			[],
			[
				'IBLOCK_ID' => $iblockId,
				'CODE' => $code,
			]
		);

		$row = $result->Fetch();

		return is_array($row) ? (int)($row['ID'] ?? 0) : 0;
	}
}
