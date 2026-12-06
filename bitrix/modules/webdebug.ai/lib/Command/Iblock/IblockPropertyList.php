<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlockProperty;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\IBlock;

#[ReadCommand(id: 'iblock:property.list')]
final class IblockPropertyList extends AbstractCommand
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
				'iblock_id' => [
					'description' => $this->loc('PARAM_IBLOCK_ID'),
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
			$this->loc('HINT_LIST'),
			$this->loc('HINT_CODES'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['iblock_id' => 2];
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

		$ids = $this->getIds($params['ids'] ?? null);
		$codes = array_map('strtoupper', $this->getCodes($params['codes'] ?? null));
		$items = [];

		$result = CIBlockProperty::GetList(
			['SORT' => 'ASC', 'ID' => 'ASC'],
			['IBLOCK_ID' => $iblockId]
		);

		while ($row = $result->Fetch()) {
			$property = RowSchema::normalize($row, IblockData::PROPERTY_FIELDS);

			$property['USER_TYPE_SETTINGS'] = self::normalizeSettings(
				$property['USER_TYPE_SETTINGS'] ?? null
			);

			if (!self::matches($property, $ids, $codes)) {
				continue;
			}

			$items[] = $property;
		}

		return ['items' => $items];
	}

	/**
	 * Convert user type settings to an array.
	 *
	 * @return array<mixed>|null
	 */
	private static function normalizeSettings(mixed $value): ?array
	{
		if (is_array($value)) {
			return $value;
		}

		if (!is_string($value) || $value === '') {
			return null;
		}

		$decoded = json_decode($value, true);

		if (is_array($decoded)) {
			return $decoded;
		}

		if (preg_match('/^[ais]:\d+:/', $value) !== 1) {
			return null;
		}

		set_error_handler(static fn(): bool => true);
		$decoded = unserialize($value, ['allowed_classes' => false]);
		restore_error_handler();

		return is_array($decoded) ? $decoded : null;
	}

	/**
	 * @param array<string, mixed> $property
	 * @param list<int> $ids
	 * @param list<string> $codes
	 */
	private static function matches(array $property, array $ids, array $codes): bool
	{
		if ($ids === [] && $codes === []) {
			return true;
		}

		$id = (int)($property['ID'] ?? 0);
		$code = strtoupper((string)($property['CODE'] ?? ''));

		return ($ids !== [] && in_array($id, $ids, true))
			|| ($codes !== [] && in_array($code, $codes, true));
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
			array_map(static fn(mixed $id): int => (int)$id, $ids),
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
			array_map(static fn(mixed $code): string => trim((string)$code), $codes),
			static fn(string $code): bool => $code !== ''
		));
	}
}
