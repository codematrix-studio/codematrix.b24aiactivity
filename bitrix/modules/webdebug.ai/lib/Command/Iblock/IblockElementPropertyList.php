<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Bitrix\IBlock;

#[ReadCommand(id: 'iblock:element.property.list')]
final class IblockElementPropertyList extends AbstractCommand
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
				'ids' => [
					'description' => $this->loc('PARAM_IDS'),
					'items' => [
						'minimum' => 1,
						'type' => 'integer',
					],
					'type' => 'array',
				],
				'codes' => [
					'description' => $this->loc('PARAM_CODES'),
					'items' => ['type' => 'string'],
					'type' => 'array',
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
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$elementId = (int)($params['element_id'] ?? 0);
		$iblockId = $elementId > 0 ? IblockData::getElementIblockId($elementId) : null;

		if ($iblockId === null || !IblockAccess::canReadElement($iblockId, $elementId)) {
			throw new CommandException($this->loc('ERROR_ELEMENT_NOT_FOUND_READ', ['#ID#' => $elementId]));
		}

		$ids = $this->getIds($params['ids'] ?? null);
		$codes = $this->getCodes($params['codes'] ?? null);

		return [
			'items' => IblockData::getProperties($iblockId, $elementId, $ids, $codes),
		];
	}

	/**
	 * @return list<int>
	 */
	private function getIds(mixed $ids): array
	{
		if (!is_array($ids)) {
			return [];
		}

		return array_values(array_filter(
			array_map(
				static fn(mixed $id): int => (int)$id,
				$ids
			),
			static fn(int $id): bool => $id > 0
		));
	}

	/**
	 * @return list<string>
	 */
	private function getCodes(mixed $codes): array
	{
		if (!is_array($codes)) {
			return [];
		}

		return array_values(array_filter(
			array_map(
				static fn(mixed $code): string => trim((string)$code),
				$codes
			),
			static fn(string $code): bool => $code !== ''
		));
	}
}
