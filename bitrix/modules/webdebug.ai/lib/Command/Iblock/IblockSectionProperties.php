<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CUserTypeManager;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Bitrix\IBlock;

#[ReadCommand(id: 'iblock:section.properties')]
final class IblockSectionProperties extends AbstractCommand
{
	/**
	 * Boolean user field flags.
	 *
	 * @var list<string>
	 */
	private const BOOL_FIELDS = [
		'EDIT_IN_LIST',
		'IS_SEARCHABLE',
		'MANDATORY',
		'MULTIPLE',
		'SHOW_IN_LIST',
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
				'section_id' => [
					'description' => $this->loc('PARAM_SECTION_ID'),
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
			'required' => ['section_id'],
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

		$sectionId = (int)($params['section_id'] ?? 0);
		$section = $sectionId > 0 ? IblockData::getSectionById($sectionId) : null;
		$iblockId = (int)($section['IBLOCK_ID'] ?? 0);

		if (
			$section === null
			|| $iblockId <= 0
			|| !IblockAccess::canReadSection($iblockId, $sectionId)
		) {
			throw new CommandException($this->loc('ERROR_SECTION_NOT_FOUND', ['#ID#' => $sectionId]));
		}

		$ids = $this->getIds($params['ids'] ?? null);
		$codes = array_map('strtoupper', $this->getCodes($params['codes'] ?? null));

		/** @var CUserTypeManager $USER_FIELD_MANAGER */
		global $USER_FIELD_MANAGER;

		$fields = $USER_FIELD_MANAGER->GetUserFields(
			'IBLOCK_' . $iblockId . '_SECTION',
			$sectionId,
			LANGUAGE_ID
		);
		$items = [];

		foreach ($fields as $name => $field) {
			$property = $this->normalize($field, (string)$name);

			if (!self::matches($property, $ids, $codes)) {
				continue;
			}

			$items[] = $property;
		}

		return ['items' => $items];
	}

	/**
	 * @param array<string, mixed> $field
	 * @return array<string, mixed>
	 */
	private function normalize(array $field, string $name): array
	{
		$field['FIELD_NAME'] = (string)($field['FIELD_NAME'] ?? $name);
		$field['ID'] = (int)($field['ID'] ?? 0);
		$field['SORT'] = (int)($field['SORT'] ?? 0);

		foreach (self::BOOL_FIELDS as $boolField) {
			if (array_key_exists($boolField, $field)) {
				$field[$boolField] = (string)$field[$boolField] === 'Y';
			}
		}

		return $field;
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
		$code = strtoupper((string)($property['FIELD_NAME'] ?? ''));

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
