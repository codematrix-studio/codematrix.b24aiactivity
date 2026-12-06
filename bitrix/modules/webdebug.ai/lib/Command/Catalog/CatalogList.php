<?php

declare(strict_types=1);

namespace WD\AI\Command\Catalog;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Bitrix\Catalog as CatalogHelper;

#[ReadCommand(id: 'catalog:catalog.list')]
final class CatalogList extends AbstractCommand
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
			],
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
			$this->loc('HINT_IBLOCK'),
			$this->loc('HINT_USE'),
		];
	}

	protected function doExecute(array $params): array
	{
		$iblockId = (int)($params['iblock_id'] ?? 0);

		if (!ModuleAccess::canRead('catalog')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		if ($iblockId > 0) {
			if (!IblockAccess::canReadIblock($iblockId)) {
				throw new CommandException((string)$this->loc('ERROR_IBLOCK_NOT_FOUND', ['#ID#' => $iblockId]));
			}

			$catalog = CatalogHelper::getCatalog($iblockId);

			return [
				'items' => $catalog === null ? [] : [['IBLOCK_ID' => $iblockId] + $catalog],
			];
		}

		$items = [];

		foreach (CatalogHelper::getCatalogs() as $catalogIblockId => $catalog) {
			if (!IblockAccess::canReadIblock((int)$catalogIblockId)) {
				continue;
			}

			$items[] = ['IBLOCK_ID' => (int)$catalogIblockId] + $catalog;
		}

		return ['items' => $items];
	}
}
