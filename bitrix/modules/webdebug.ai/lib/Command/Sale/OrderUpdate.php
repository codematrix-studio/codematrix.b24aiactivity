<?php

declare(strict_types=1);

namespace WD\AI\Command\Sale;

use Throwable;

use Bitrix\Main\Loader as BxLoader;
use Bitrix\Sale\Internals\OrderTable as BxOrderTable;
use Bitrix\Sale\Order as BxOrder;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'sale:order.update')]
final class OrderUpdate extends AbstractCommand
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
				'order_id' => [
					'description' => $this->loc('PARAM_ORDER_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'status_id' => [
					'description' => $this->loc('PARAM_STATUS_ID'),
					'type' => 'string',
				],
				'comments' => [
					'description' => $this->loc('PARAM_COMMENTS'),
					'type' => 'string',
				],
				'canceled' => [
					'description' => $this->loc('PARAM_CANCELED'),
					'type' => 'boolean',
				],
				'reason_canceled' => [
					'description' => $this->loc('PARAM_REASON_CANCELED'),
					'type' => 'string',
				],
			],
			'required' => ['order_id'],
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
			$this->loc('HINT_CANCEL'),
			$this->loc('HINT_STATUS'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['order_id' => 13, 'status_id' => 'P'];
	}

	protected function doExecute(array $params): array
	{
		if (!BxLoader::includeModule('sale')) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canUpdate('sale')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$orderId = (int)($params['order_id'] ?? 0);

		if ($orderId <= 0) {
			throw new CommandException($this->loc('ERROR_ORDER_REQUIRED'));
		}

		$order = BxOrder::load($orderId);

		if (!($order instanceof BxOrder)) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $orderId]));
		}

		$changes = 0;

		if (array_key_exists('status_id', $params)) {
			$order->setField('STATUS_ID', (string)$params['status_id']);
			$changes++;
		}

		if (array_key_exists('comments', $params)) {
			$order->setField('COMMENTS', (string)$params['comments']);
			$changes++;
		}

		if (array_key_exists('canceled', $params)) {
			$order->setField('CANCELED', $params['canceled'] === true ? 'Y' : 'N');
			$changes++;
		}

		if (array_key_exists('reason_canceled', $params)) {
			$order->setField('REASON_CANCELED', (string)$params['reason_canceled']);
			$changes++;
		}

		if ($changes === 0) {
			throw new CommandException($this->loc('ERROR_EMPTY'));
		}

		try {
			$result = $order->save();

			if (!$result->isSuccess()) {
				throw new CommandException(implode('; ', $result->getErrorMessages()));
			}
		} catch (CommandException $error) {
			throw $error;
		} catch (Throwable $error) {
			throw new CommandException(
				trim($error->getMessage()) !== ''
					? $error->getMessage()
					: $this->loc('ERROR_SAVE')
			);
		}

		$row = BxOrder::getList([
			'filter' => ['=ID' => $orderId],
			'limit' => 1,
			'select' => ['*'],
		])->fetch();

		if (!is_array($row)) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return ['order' => SaleData::normalize($row, BxOrderTable::getEntity())];
	}
}
