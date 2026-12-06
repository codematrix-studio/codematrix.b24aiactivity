<?php

declare(strict_types=1);

namespace WD\AI\Command\Catalog;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\ReadCommand;
use WD\AI\Bitrix\Catalog as CatalogHelper;

#[ReadCommand(id: 'catalog:price-type.list')]
final class PriceTypeList extends AbstractCommand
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
		unset($params);

		if (!ModuleAccess::canRead('catalog')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		return ['items' => array_values(CatalogHelper::getPriceTypes())];
	}
}
