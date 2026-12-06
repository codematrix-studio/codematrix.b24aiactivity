<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlockSection;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\IBlock;

#[MutatingCommand(id: 'iblock:section.add')]
final class IblockSectionAdd extends AbstractCommand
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
				'name' => [
					'description' => $this->loc('PARAM_NAME'),
					'minLength' => 1,
					'type' => 'string',
				],
				'parent_id' => [
					'description' => $this->loc('PARAM_PARENT_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'code' => [
					'description' => $this->loc('PARAM_CODE'),
					'type' => 'string',
				],
				'active' => [
					'default' => true,
					'description' => $this->loc('PARAM_ACTIVE'),
					'type' => 'boolean',
				],
				'sort' => [
					'default' => self::DEFAULT_SORT,
					'description' => $this->loc('PARAM_SORT'),
					'maximum' => 1000000,
					'minimum' => 0,
					'type' => 'integer',
				],
				'description' => [
					'description' => $this->loc('PARAM_DESCRIPTION'),
					'type' => 'string',
				],
				'properties' => [
					'additionalProperties' => true,
					'description' => $this->loc('PARAM_PROPERTIES'),
					'type' => 'object',
				],
			],
			'required' => ['iblock_id', 'name'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'section' => [
					'description' => $this->loc('TEXT_CREATED_SECTION'),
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
			$this->loc('HINT_PARENT'),
			$this->loc('HINT_AFTER_CREATE'),
			$this->loc('HINT_PROPERTIES'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['iblock_id' => 2, 'name' => $this->loc('TEXT_EXAMPLE_NAME'), 'parent_id' => 0];
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$iblockId = (int)($params['iblock_id'] ?? 0);
		$name = trim((string)($params['name'] ?? ''));
		$parentId = (int)($params['parent_id'] ?? 0);

		if ($iblockId <= 0) {
			throw new CommandException($this->loc('ERROR_IBLOCK'));
		}

		if ($name === '') {
			throw new CommandException($this->loc('ERROR_NAME'));
		}

		if (!IblockAccess::canAddSection($iblockId, $parentId)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$fields = [
			'ACTIVE' => ($params['active'] ?? true) === true ? 'Y' : 'N',
			'IBLOCK_ID' => $iblockId,
			'NAME' => $name,
			'SORT' => max(0, min((int)($params['sort'] ?? self::DEFAULT_SORT), 1000000)),
		];

		if ($parentId > 0) {
			$fields['IBLOCK_SECTION_ID'] = $parentId;
		}

		$code = trim((string)($params['code'] ?? ''));
		$code = IblockCode::prepare($iblockId, 'SECTION_CODE', $name, $code, true);

		if ($code !== '') {
			$fields['CODE'] = $code;
		}

		$fields += SectionProperties::normalize($params['properties'] ?? null);

		$description = trim((string)($params['description'] ?? ''));

		if ($description !== '') {
			$fields['DESCRIPTION'] = $description;
		}

		$section = new CIBlockSection();
		$sectionId = (int)$section->Add($fields);

		if ($sectionId <= 0) {
			throw new CommandException(
				trim((string)$section->LAST_ERROR) !== ''
					? (string)$section->LAST_ERROR
					: $this->loc('ERROR_ADD')
			);
		}

		$created = IblockData::getSection($iblockId, $sectionId);

		if ($created === null) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return ['section' => $created];
	}
}
