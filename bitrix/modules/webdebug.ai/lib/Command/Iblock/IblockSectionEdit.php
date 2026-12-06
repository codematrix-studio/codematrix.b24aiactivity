<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlockSection;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\IBlock;

#[MutatingCommand(id: 'iblock:section.edit')]
final class IblockSectionEdit extends AbstractCommand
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
				'fields' => [
					'additionalProperties' => false,
					'description' => $this->loc('PARAM_FIELDS'),
					'properties' => [
						'active' => [
							'description' => $this->loc('PARAM_ACTIVE'),
							'type' => 'boolean',
						],
						'code' => [
							'description' => $this->loc('PARAM_CODE'),
							'type' => 'string',
						],
						'description' => [
							'description' => $this->loc('PARAM_DESCRIPTION'),
							'type' => 'string',
						],
						'name' => [
							'description' => $this->loc('PARAM_NAME'),
							'minLength' => 1,
							'type' => 'string',
						],
						'sort' => [
							'description' => $this->loc('PARAM_SORT'),
							'minimum' => 0,
							'type' => 'integer',
						],
					],
					'type' => 'object',
				],
				'properties' => [
					'additionalProperties' => true,
					'description' => $this->loc('PARAM_PROPERTIES'),
					'type' => 'object',
				],
				'parent_id' => [
					'description' => $this->loc('PARAM_PARENT_ID'),
					'minimum' => 0,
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
				'section' => [
					'properties' => RowSchema::schema(IblockData::SECTION_FIELDS),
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
			$this->loc('HINT_PROPERTIES'),
			$this->loc('HINT_PARENT'),
		];
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$sectionId = (int)($params['id'] ?? 0);
		$section = $sectionId > 0 ? IblockData::getSectionById($sectionId) : null;
		$iblockId = (int)($section['IBLOCK_ID'] ?? 0);

		if (
			$section === null
			|| $iblockId <= 0
			|| !IblockAccess::canWriteSection($iblockId, $sectionId)
		) {
			throw new CommandException($this->loc('ERROR_SECTION_NOT_FOUND_WRITE', ['#ID#' => $sectionId]));
		}

		$fields = $this->buildFields($params['fields'] ?? null);
		$fields += SectionProperties::normalize($params['properties'] ?? null);

		if (array_key_exists('parent_id', $params)) {
			$fields += $this->buildParentFields(
				$iblockId,
				$sectionId,
				(int)$params['parent_id']
			);
		}

		if ($fields === []) {
			throw new CommandException($this->loc('ERROR_FIELDS'));
		}

		$sectionObject = new CIBlockSection();

		if (!$sectionObject->Update($sectionId, $fields)) {
			throw new CommandException(
				trim((string)$sectionObject->LAST_ERROR) !== ''
					? (string)$sectionObject->LAST_ERROR
					: $this->loc('ERROR_UPDATE')
			);
		}

		$updated = IblockData::getSection($iblockId, $sectionId);

		if ($updated === null) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return ['section' => $updated];
	}

	/**
	 * Move the section to a parent section or to the root.
	 *
	 * @throws CommandException
	 * @return array<string, mixed>
	 */
	private function buildParentFields(int $iblockId, int $sectionId, int $parentId): array
	{
		if ($parentId === $sectionId) {
			throw new CommandException($this->loc('ERROR_SELF'));
		}

		if ($parentId > 0) {
			$parent = IblockData::getSection($iblockId, $parentId);

			if (
				$parent === null
				|| !IblockAccess::canWriteSection($iblockId, $parentId)
			) {
				throw new CommandException($this->loc('ERROR_PARENT'));
			}
		}

		return [
			'IBLOCK_SECTION_ID' => $parentId > 0 ? $parentId : false,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function buildFields(mixed $fields): array
	{
		if (!is_array($fields)) {
			return [];
		}

		$result = [];

		if (array_key_exists('active', $fields)) {
			$result['ACTIVE'] = $fields['active'] === true ? 'Y' : 'N';
		}

		if (array_key_exists('sort', $fields)) {
			$result['SORT'] = max(0, (int)$fields['sort']);
		}

		foreach (['code' => 'CODE', 'description' => 'DESCRIPTION', 'name' => 'NAME'] as $name => $field) {
			if (!array_key_exists($name, $fields) || !is_string($fields[$name])) {
				continue;
			}

			$value = trim($fields[$name]);

			if ($name === 'name' && $value === '') {
				throw new CommandException($this->loc('ERROR_NAME_EMPTY'));
			}

			$result[$field] = $value;
		}

		return $result;
	}
}
