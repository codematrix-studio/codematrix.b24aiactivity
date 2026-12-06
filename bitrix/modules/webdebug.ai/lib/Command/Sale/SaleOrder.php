<?php

declare(strict_types=1);

namespace WD\AI\Command\Sale;

use Bitrix\Sale\Internals\PaymentTable as BxPaymentTable;
use Bitrix\Sale\Internals\ShipmentTable as BxShipmentTable;
use Bitrix\Sale\Order as BxOrder;
use Bitrix\Sale\Payment as BxPayment;
use Bitrix\Sale\Shipment as BxShipment;

use WD\AI\Command\CommandException;

/**
 * Loads an order with one of its payments or shipments.
 */
final class SaleOrder
{
	private function __construct()
	{
	}

	/**
	 * @return BxOrder|null
	 */
	public static function load(int $orderId): ?BxOrder
	{
		if ($orderId <= 0) {
			return null;
		}

		$order = BxOrder::load($orderId);

		return $order instanceof BxOrder ? $order : null;
	}

	/**
	 * @return array{0: BxOrder, 1: BxPayment}|null
	 */
	public static function payment(int $paymentId): ?array
	{
		$row = BxPaymentTable::getList([
			'filter' => ['=ID' => $paymentId],
			'limit' => 1,
			'select' => ['ORDER_ID'],
		])->fetch();

		if (!is_array($row)) {
			return null;
		}

		$order = self::load((int)($row['ORDER_ID'] ?? 0));

		if ($order === null) {
			return null;
		}

		$payment = $order->getPaymentCollection()->getItemById($paymentId);

		return $payment instanceof BxPayment ? [$order, $payment] : null;
	}

	/**
	 * @return array{0: BxOrder, 1: BxShipment}|null
	 */
	public static function shipment(int $shipmentId): ?array
	{
		$row = BxShipmentTable::getList([
			'filter' => ['=ID' => $shipmentId],
			'limit' => 1,
			'select' => ['ORDER_ID'],
		])->fetch();

		if (!is_array($row)) {
			return null;
		}

		$order = self::load((int)($row['ORDER_ID'] ?? 0));

		if ($order === null) {
			return null;
		}

		$shipment = $order->getShipmentCollection()->getItemById($shipmentId);

		return $shipment instanceof BxShipment ? [$order, $shipment] : null;
	}

	/**
	 * Throw a command error when a Bitrix result is not successful.
	 *
	 * @throws CommandException
	 * @return void
	 */
	public static function apply(mixed $result, string $error): void
	{
		if (!is_object($result) || !method_exists($result, 'isSuccess')) {
			return;
		}

		if ($result->isSuccess()) {
			return;
		}

		$messages = method_exists($result, 'getErrorMessages')
			? implode('; ', $result->getErrorMessages())
			: '';

		throw new CommandException($messages !== '' ? $messages : $error);
	}
}
