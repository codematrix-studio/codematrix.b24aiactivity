<?php

declare(strict_types=1);

namespace WD\AI\Command\Sale;

use Throwable;

use Bitrix\Main\Loader as BxLoader;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'sale:order-shipment.delete')]
final class OrderShipmentDelete extends AbstractCommand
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
				'shipment_id' => [
					'description' => $this->loc('PARAM_SHIPMENT_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['shipment_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'deleted' => ['type' => 'boolean'],
				'shipment_id' => ['type' => 'integer'],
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
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['shipment_id' => 7];
	}

	protected function doExecute(array $params): array
	{
		if (!BxLoader::includeModule('sale')) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canUpdate('sale')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$shipmentId = (int)($params['shipment_id'] ?? 0);
		$loaded = SaleOrder::shipment($shipmentId);

		if ($loaded === null) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $shipmentId]));
		}

		[$order, $shipment] = $loaded;

		if ($shipment->isSystem()) {
			throw new CommandException($this->loc('ERROR_SYSTEM'));
		}

		if ($shipment->isShipped()) {
			throw new CommandException($this->loc('ERROR_SHIPPED'));
		}

		try {
			SaleOrder::apply($shipment->delete(), $this->loc('ERROR_DELETE'));
			SaleOrder::apply($order->doFinalAction(true), $this->loc('ERROR_SAVE'));
			SaleOrder::apply($order->save(), $this->loc('ERROR_SAVE'));
		} catch (CommandException $error) {
			throw $error;
		} catch (Throwable $error) {
			throw new CommandException(
				trim($error->getMessage()) !== '' ? $error->getMessage() : $this->loc('ERROR_DELETE')
			);
		}

		return [
			'deleted' => true,
			'shipment_id' => $shipmentId,
		];
	}
}
