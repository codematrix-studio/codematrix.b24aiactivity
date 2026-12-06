<?php

declare(strict_types=1);

namespace WD\AI\Command\Sale;

use Bitrix\Main\Loader as BxLoader;
use Bitrix\Sale\OrderStatus as BxOrderStatus;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'sale:order-status.list')]
final class OrderStatusList extends AbstractCommand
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

		if (!BxLoader::includeModule('sale')) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canRead('sale')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$names = BxOrderStatus::getAllStatusesNames();
		$items = [];
		$result = BxOrderStatus::getList([
			'filter' => ['=TYPE' => 'O'],
			'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
			'select' => ['ID', 'TYPE', 'SORT', 'NOTIFY', 'COLOR', 'XML_ID'],
		]);

		while ($row = $result->fetch()) {
			$id = (string)($row['ID'] ?? '');
			$items[] = [
				'COLOR' => (string)($row['COLOR'] ?? ''),
				'ID' => $id,
				'NAME' => (string)($names[$id] ?? $id),
				'NOTIFY' => (string)($row['NOTIFY'] ?? 'N') === 'Y',
				'SORT' => (int)($row['SORT'] ?? 0),
				'TYPE' => (string)($row['TYPE'] ?? ''),
				'XML_ID' => (string)($row['XML_ID'] ?? ''),
			];
		}

		return ['items' => $items];
	}
}
