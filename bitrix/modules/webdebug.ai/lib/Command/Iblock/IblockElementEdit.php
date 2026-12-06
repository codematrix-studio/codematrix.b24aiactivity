<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Command\RowSchema;

#[MutatingCommand(id: 'iblock:element.edit')]
final class IblockElementEdit extends AbstractCommand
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
				'section_id' => [
					'description' => $this->loc('PARAM_SECTION_ID'),
					'minimum' => 0,
					'type' => 'integer',
				],
				'section_ids' => [
					'description' => $this->loc('PARAM_SECTION_IDS'),
					'items' => ['minimum' => 1, 'type' => 'integer'],
					'type' => 'array',
				],
				'parent_id' => [
					'description' => $this->loc('PARAM_PARENT_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'fields' => [
					'additionalProperties' => false,
					'description' => $this->loc('PARAM_FIELDS'),
					'properties' => [
						'active' => [
							'description' => $this->loc('PARAM_ACTIVE'),
							'type' => 'boolean',
						],
						'active_from' => [
							'description' => $this->loc('PARAM_ACTIVE_FROM'),
							'type' => ['null', 'string'],
						],
						'active_to' => [
							'description' => $this->loc('PARAM_ACTIVE_TO'),
							'type' => ['null', 'string'],
						],
						'code' => [
							'description' => $this->loc('PARAM_CODE'),
							'type' => 'string',
						],
						'detail_picture' => [
							'description' => $this->loc('PARAM_DETAIL_PICTURE'),
							'minimum' => 0,
							'type' => 'integer',
						],
						'detail_text' => [
							'description' => $this->loc('PARAM_DETAIL_TEXT'),
							'type' => 'string',
						],
						'detail_text_type' => [
							'description' => $this->loc('PARAM_TEXT_TYPE'),
							'enum' => ['html', 'text'],
							'type' => 'string',
						],
						'name' => [
							'description' => $this->loc('PARAM_NAME'),
							'minLength' => 1,
							'type' => 'string',
						],
						'preview_picture' => [
							'description' => $this->loc('PARAM_PREVIEW_PICTURE'),
							'minimum' => 0,
							'type' => 'integer',
						],
						'preview_text' => [
							'description' => $this->loc('PARAM_PREVIEW_TEXT'),
							'type' => 'string',
						],
						'preview_text_type' => [
							'description' => $this->loc('PARAM_TEXT_TYPE'),
							'enum' => ['html', 'text'],
							'type' => 'string',
						],
						'sort' => [
							'description' => $this->loc('PARAM_SORT'),
							'maximum' => 1000000,
							'minimum' => 0,
							'type' => 'integer',
						],
						'tags' => [
							'description' => $this->loc('PARAM_TAGS'),
							'type' => 'string',
						],
						'xml_id' => [
							'description' => $this->loc('PARAM_XML_ID'),
							'type' => 'string',
						],
					],
					'type' => 'object',
				],
				'properties' => [
					'additionalProperties' => true,
					'description' => $this->loc('PARAM_PROPERTIES'),
					'type' => 'object',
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
				'element' => [
					'properties' => RowSchema::schema(IblockData::ELEMENT_FIELDS),
					'type' => 'object',
				],
				'properties' => [
					'additionalProperties' => true,
					'description' => $this->loc('TEXT_UPDATED_PROPERTIES'),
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
			$this->loc('HINT_FIELDS'),
			$this->loc('HINT_SEPARATE'),
			$this->loc('HINT_PROPERTIES'),
			$this->loc('HINT_SECTIONS'),
			$this->loc('HINT_PARENT'),
			$this->loc('HINT_READ'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['element_id' => 123, 'fields' => ['active' => false]];
	}

	protected function doExecute(array $params): array
	{
		$elementId = (int)($params['element_id'] ?? 0);

		if ($elementId <= 0) {
			throw new CommandException($this->loc('ERROR_ELEMENT_ID'));
		}

		$iblockId = IblockData::getElementIblockId($elementId);

		if ($iblockId === null || !IblockAccess::canWriteElement($iblockId, $elementId)) {
			throw new CommandException($this->loc('ERROR_ELEMENT_NOT_FOUND', ['#ID#' => $elementId]));
		}

		$current = IblockData::getElement($elementId);

		if ($current === null) {
			throw new CommandException($this->loc('ERROR_ELEMENT_NOT_FOUND', ['#ID#' => $elementId]));
		}

		$fields = $this->buildFields($iblockId, $current, $params);
		$propertyMap = $this->buildPropertyMap($iblockId, $params);
		$prepared = PropertyValues::prepare($iblockId, $propertyMap);

		if ($fields === [] && $prepared === []) {
			throw new CommandException($this->loc('ERROR_NO_CHANGES'));
		}

		if ($fields !== []) {
			IblockElementUpdater::update($elementId, $fields);
		}

		PropertyValues::write($iblockId, $elementId, $prepared);

		$updated = IblockData::getElement($elementId);

		if ($updated === null) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return [
			'element' => $updated,
			'properties' => PropertyValues::read($iblockId, $elementId, array_keys($prepared)),
		];
	}

	/**
	 * Build element fields from the command parameters.
	 *
	 * @param array<string, mixed> $current
	 * @param array<string, mixed> $params
	 * @throws CommandException
	 * @return array<string, mixed>
	 */
	private function buildFields(int $iblockId, array $current, array $params): array
	{
		$inputFields = $params['fields'] ?? null;

		if ($inputFields !== null && !is_array($inputFields)) {
			throw new CommandException($this->loc('ERROR_FIELDS'));
		}

		$fields = is_array($inputFields) ? ElementFields::normalize($inputFields) : [];

		if (array_key_exists('CODE', $fields)) {
			$fields['CODE'] = IblockCode::prepare(
				$iblockId,
				'CODE',
				(string)($fields['NAME'] ?? $current['NAME'] ?? ''),
				(string)$fields['CODE'],
				false,
				(int)($current['ID'] ?? 0)
			);
		}

		return $fields + $this->buildSectionFields($iblockId, $current, $params);
	}

	/**
	 * Build section links when the section parameters are passed.
	 *
	 * @param array<string, mixed> $current
	 * @param array<string, mixed> $params
	 * @throws CommandException
	 * @return array<string, mixed>
	 */
	private function buildSectionFields(int $iblockId, array $current, array $params): array
	{
		$mainProvided = array_key_exists('section_id', $params);
		$additionalProvided = array_key_exists('section_ids', $params);

		if (!$mainProvided && !$additionalProvided) {
			return [];
		}

		$mainSectionId = $mainProvided
			? (int)$params['section_id']
			: (int)($current['IBLOCK_SECTION_ID'] ?? 0);

		if ($mainSectionId < 0) {
			throw new CommandException($this->loc('ERROR_FIELD', ['#FIELD#' => 'section_id']));
		}

		$additionalIds = $additionalProvided
			? ElementFields::normalizeIds($params['section_ids'])
			: $this->currentAdditionalSections($iblockId, (int)($current['ID'] ?? 0), $mainSectionId);

		$sectionIds = array_values(array_unique(array_filter([$mainSectionId, ...$additionalIds])));

		foreach ($sectionIds !== [] ? $sectionIds : [$mainSectionId] as $sectionId) {
			if (!IblockAccess::canAddElement($iblockId, $sectionId)) {
				throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
			}
		}

		return [
			'IBLOCK_SECTION' => $sectionIds,
			'IBLOCK_SECTION_ID' => $mainSectionId > 0 ? $mainSectionId : false,
		];
	}

	/**
	 * Get additional section IDs excluding the main section.
	 *
	 * @throws CommandException
	 * @return list<int>
	 */
	private function currentAdditionalSections(int $iblockId, int $elementId, int $mainSectionId): array
	{
		$result = [];

		foreach (IblockData::getSections($iblockId, $elementId) as $section) {
			$sectionId = (int)($section['ID'] ?? 0);

			if ($sectionId <= 0 || $sectionId === $mainSectionId) {
				continue;
			}

			$result[] = $sectionId;
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $params
	 * @throws CommandException
	 * @return array<string, mixed>
	 */
	private function buildPropertyMap(int $iblockId, array $params): array
	{
		$properties = $params['properties'] ?? null;

		if ($properties !== null && !is_array($properties)) {
			throw new CommandException($this->loc('ERROR_PROPERTIES'));
		}

		$propertyMap = is_array($properties) ? $properties : [];
		$parentId = (int)($params['parent_id'] ?? 0);

		if ($parentId <= 0) {
			return $propertyMap;
		}

		$code = OfferParent::resolvePropertyCode($iblockId, $parentId);

		foreach (array_keys($propertyMap) as $propertyCode) {
			if (strtoupper(trim((string)$propertyCode)) === strtoupper($code)) {
				throw new CommandException($this->loc('ERROR_PARENT_CONFLICT', ['#CODE#' => $code]));
			}
		}

		$propertyMap[$code] = $parentId;

		return $propertyMap;
	}
}
