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

#[MutatingCommand(id: 'sale:order-payment.delete')]
final class OrderPaymentDelete extends AbstractCommand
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
				'payment_id' => [
					'description' => $this->loc('PARAM_PAYMENT_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['payment_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'deleted' => ['type' => 'boolean'],
				'payment_id' => ['type' => 'integer'],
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
		return ['payment_id' => 5];
	}

	protected function doExecute(array $params): array
	{
		if (!BxLoader::includeModule('sale')) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canUpdate('sale')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$paymentId = (int)($params['payment_id'] ?? 0);
		$loaded = SaleOrder::payment($paymentId);

		if ($loaded === null) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $paymentId]));
		}

		[$order, $payment] = $loaded;

		if ($payment->isPaid()) {
			throw new CommandException($this->loc('ERROR_PAID'));
		}

		try {
			SaleOrder::apply($payment->delete(), $this->loc('ERROR_DELETE'));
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
			'payment_id' => $paymentId,
		];
	}
}
