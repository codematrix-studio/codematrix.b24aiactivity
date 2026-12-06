<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlockElement;
use Throwable;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\IBlock;

#[MutatingCommand(id: 'iblock:element.add')]
final class IblockElementAdd extends AbstractCommand
{
	private const DEFAULT_SORT = 500;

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
					'required' => ['name'],
					'type' => 'object',
				],
				'properties' => [
					'additionalProperties' => true,
					'description' => $this->loc('PARAM_PROPERTIES'),
					'type' => 'object',
				],
				'section_id' => [
					'description' => $this->loc('PARAM_SECTION_ID'),
					'minimum' => 1,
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
			],
			'required' => ['iblock_id', 'fields'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'element' => [
					'description' => $this->loc('TEXT_CREATED_ELEMENT'),
					'properties' => RowSchema::schema(IblockData::ELEMENT_FIELDS),
					'type' => 'object',
				],
				'properties' => [
					'additionalProperties' => true,
					'description' => $this->loc('TEXT_CREATED_PROPERTIES'),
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
			$this->loc('HINT_PROPERTIES'),
			$this->loc('HINT_SECTIONS'),
			$this->loc('HINT_PARENT'),
			$this->loc('HINT_ROLLBACK'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'iblock_id' => 2,
			'fields' => [
				'name' => $this->loc('TEXT_EXAMPLE_NAME'),
				'active' => true,
			],
		];
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$iblockId = (int)($params['iblock_id'] ?? 0);

		if ($iblockId <= 0) {
			throw new CommandException($this->loc('ERROR_IBLOCK'));
		}

		$inputFields = $params['fields'] ?? null;

		if (!is_array($inputFields)) {
			throw new CommandException($this->loc('ERROR_FIELDS'));
		}

		$fields = ElementFields::normalize($inputFields, true);

		if (trim((string)($fields['NAME'] ?? '')) === '') {
			throw new CommandException($this->loc('ERROR_NAME'));
		}

		$fields += [
			'ACTIVE' => 'Y',
			'SORT' => self::DEFAULT_SORT,
		];
		$fields['IBLOCK_ID'] = $iblockId;

		$mainSectionId = (int)($params['section_id'] ?? 0);
		$sectionIds = ElementFields::normalizeIds($params['section_ids'] ?? null);

		if ($mainSectionId > 0) {
			$sectionIds = array_values(array_unique([$mainSectionId, ...$sectionIds]));
		}

		$this->checkSectionAccess($iblockId, $sectionIds, $mainSectionId);

		if ($mainSectionId <= 0 && $sectionIds !== []) {
			$mainSectionId = $sectionIds[0];
		}

		if ($mainSectionId > 0) {
			$fields['IBLOCK_SECTION_ID'] = $mainSectionId;
		}

		if ($sectionIds !== []) {
			$fields['IBLOCK_SECTION'] = $sectionIds;
		}

		$propertyMap = $this->buildPropertyMap($iblockId, $params);

		$code = trim((string)($fields['CODE'] ?? ''));
		$code = IblockCode::prepare($iblockId, 'CODE', (string)$fields['NAME'], $code, false);

		if ($code !== '') {
			$fields['CODE'] = $code;
		}

		$prepared = PropertyValues::prepare($iblockId, $propertyMap);

		$element = new CIBlockElement();
		$elementId = (int)$element->Add($fields);

		if ($elementId <= 0) {
			throw new CommandException(
				trim((string)$element->LAST_ERROR) !== ''
					? (string)$element->LAST_ERROR
					: $this->loc('ERROR_ADD')
			);
		}

		try {
			PropertyValues::write($iblockId, $elementId, $prepared);
		} catch (Throwable $exception) {
			CIBlockElement::Delete($elementId);

			throw $exception;
		}

		$created = IblockData::getElement($elementId);

		if ($created === null) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return [
			'element' => $created,
			'properties' => PropertyValues::read($iblockId, $elementId, array_keys($prepared)),
		];
	}

	/**
	 * Build the property map with the offer parent link.
	 *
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

	/**
	 * @param list<int> $sectionIds
	 * @throws CommandAccessDeniedException
	 * @return void
	 */
	private function checkSectionAccess(int $iblockId, array $sectionIds, int $mainSectionId): void
	{
		if ($sectionIds === [] && $mainSectionId <= 0) {
			if (!IblockAccess::canAddElement($iblockId)) {
				throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
			}

			return;
		}

		foreach ($sectionIds !== [] ? $sectionIds : [$mainSectionId] as $sectionId) {
			if (!IblockAccess::canAddElement($iblockId, $sectionId)) {
				throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
			}
		}
	}
}
