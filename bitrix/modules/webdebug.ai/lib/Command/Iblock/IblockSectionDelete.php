<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlockElement;
use CIBlockResult;
use CIBlockSection;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Bitrix\IBlock;

#[MutatingCommand(id: 'iblock:section.delete')]
final class IblockSectionDelete extends AbstractCommand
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
				'recursive' => [
					'default' => false,
					'description' => $this->loc('PARAM_RECURSIVE'),
					'type' => 'boolean',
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
					'properties' => [
						'DELETED' => ['type' => 'boolean'],
						'ID' => ['type' => 'integer'],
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
			$this->loc('HINT_EMPTY'),
			$this->loc('HINT_RECURSIVE'),
			$this->loc('HINT_CHECK'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['id' => 456, 'recursive' => false];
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
			|| !IblockAccess::canDeleteSection($iblockId, $sectionId)
		) {
			throw new CommandException($this->loc('ERROR_SECTION_NOT_FOUND_DELETE', ['#ID#' => $sectionId]));
		}

		if (($params['recursive'] ?? false) !== true && !$this->isEmpty($iblockId, $sectionId)) {
			throw new CommandException(
				$this->loc('ERROR_NOT_EMPTY')
			);
		}

		if (!CIBlockSection::Delete($sectionId)) {
			throw new CommandException($this->loc('ERROR_DELETE'));
		}

		return [
			'section' => [
				'DELETED' => true,
				'ID' => $sectionId,
			],
		];
	}

	/**
	 * Check the section has no child sections and direct elements.
	 */
	private function isEmpty(int $iblockId, int $sectionId): bool
	{
		$childResult = CIBlockSection::GetList(
			[],
			[
				'IBLOCK_ID' => $iblockId,
				'SECTION_ID' => $sectionId,
			],
			false,
			['ID'],
			['nTopCount' => 1]
		);
		$child = $childResult->Fetch();

		if (is_array($child)) {
			return false;
		}

		$elementResult = CIBlockElement::GetList(
			[],
			[
				'CHECK_PERMISSIONS' => 'Y',
				'IBLOCK_ID' => $iblockId,
				'SECTION_ID' => $sectionId,
			],
			false,
			['nTopCount' => 1],
			['ID']
		);
		$element = $elementResult instanceof CIBlockResult ? $elementResult->Fetch() : false;

		return !is_array($element);
	}
}
