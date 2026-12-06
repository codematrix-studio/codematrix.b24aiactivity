<?php

declare(strict_types=1);

namespace WD\AI\Command\Sale;

use Bitrix\Main\Loader as BxLoader;
use Bitrix\Sale\Internals\OrderTable as BxOrderTable;
use Bitrix\Sale\Order as BxOrder;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'sale:order.get')]
final class OrderGet extends AbstractCommand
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
			],
			'required' => ['id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'order' => [
					'additionalProperties' => true,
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
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['id' => 13];
	}

	protected function doExecute(array $params): array
	{
		if (!BxLoader::includeModule('sale')) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canRead('sale')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$orderId = (int)($params['id'] ?? 0);
		$order = false;

		if ($orderId > 0) {
			$order = BxOrder::getList([
				'filter' => ['=ID' => $orderId],
				'limit' => 1,
				'select' => ['*'],
			])->fetch();
		}

		if (!is_array($order)) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $orderId]));
		}

		return ['order' => SaleData::normalize($order, BxOrderTable::getEntity())];
	}
}
