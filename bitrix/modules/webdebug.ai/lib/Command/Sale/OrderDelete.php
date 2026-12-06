<?php

declare(strict_types=1);

namespace WD\AI\Command\Sale;

use Throwable;

use Bitrix\Main\Loader as BxLoader;
use Bitrix\Sale\Order as BxOrder;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'sale:order.delete')]
final class OrderDelete extends AbstractCommand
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
				'force' => [
					'default' => false,
					'description' => $this->loc('PARAM_FORCE'),
					'type' => 'boolean',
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
				'deleted' => ['type' => 'boolean'],
				'order_id' => ['type' => 'integer'],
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
			$this->loc('HINT_DELETE'),
			$this->loc('HINT_FORCE'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['order_id' => 13];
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

		$force = ($params['force'] ?? false) === true;

		if (
			!$force
			&& (
				(string)$order->getField('PAYED') === 'Y'
				|| (string)$order->getField('DEDUCTED') === 'Y'
			)
		) {
			throw new CommandException($this->loc('ERROR_PROTECTED'));
		}

		try {
			$result = BxOrder::delete($orderId);

			if (!$result->isSuccess()) {
				throw new CommandException(implode('; ', $result->getErrorMessages()));
			}
		} catch (CommandException $error) {
			throw $error;
		} catch (Throwable $error) {
			throw new CommandException(
				trim($error->getMessage()) !== '' ? $error->getMessage() : $this->loc('ERROR_DELETE')
			);
		}

		return [
			'deleted' => true,
			'order_id' => $orderId,
		];
	}
}
