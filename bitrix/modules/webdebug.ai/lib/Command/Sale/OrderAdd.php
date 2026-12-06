<?php

declare(strict_types=1);

namespace WD\AI\Command\Sale;

use Throwable;

use Bitrix\Catalog\Product\Basket as BxCatalogBasket;
use Bitrix\Main\Loader as BxLoader;
use Bitrix\Sale\Basket as BxBasket;
use Bitrix\Sale\BasketBase as BxBasketBase;
use Bitrix\Sale\Internals\OrderTable as BxOrderTable;
use Bitrix\Sale\Order as BxOrder;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Bitrix\Site as SiteHelper;

#[MutatingCommand(id: 'sale:order.add')]
final class OrderAdd extends AbstractCommand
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
				'user_id' => [
					'description' => $this->loc('PARAM_USER_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'person_type_id' => [
					'description' => $this->loc('PARAM_PERSON_TYPE_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'items' => [
					'description' => $this->loc('PARAM_ITEMS'),
					'items' => [
						'additionalProperties' => false,
						'properties' => [
							'product_id' => [
								'description' => $this->loc('PARAM_PRODUCT_ID'),
								'minimum' => 1,
								'type' => 'integer',
							],
							'quantity' => [
								'description' => $this->loc('PARAM_QUANTITY'),
								'minimum' => 0,
								'type' => 'number',
							],
						],
						'required' => ['product_id', 'quantity'],
						'type' => 'object',
					],
					'type' => 'array',
				],
				'site_id' => [
					'description' => $this->loc('PARAM_SITE_ID'),
					'type' => 'string',
				],
				'currency' => [
					'description' => $this->loc('PARAM_CURRENCY'),
					'type' => 'string',
				],
				'status_id' => [
					'description' => $this->loc('PARAM_STATUS_ID'),
					'type' => 'string',
				],
				'comments' => [
					'description' => $this->loc('PARAM_COMMENTS'),
					'type' => 'string',
				],
				'properties' => [
					'additionalProperties' => ['type' => 'string'],
					'description' => $this->loc('PARAM_PROPERTIES'),
					'type' => 'object',
				],
			],
			'required' => ['user_id', 'person_type_id', 'items'],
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
			$this->loc('HINT_ITEMS'),
			$this->loc('HINT_USER'),
			$this->loc('HINT_PERSON_TYPE'),
			$this->loc('HINT_CURRENCY'),
			$this->loc('HINT_SEPARATE'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'user_id' => 1,
			'person_type_id' => 1,
			'items' => [
				['product_id' => 1811, 'quantity' => 1],
			],
		];
	}

	protected function doExecute(array $params): array
	{
		if (!BxLoader::includeModule('sale') || !BxLoader::includeModule('catalog')) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canUpdate('sale')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$userId = (int)($params['user_id'] ?? 0);
		$personTypeId = (int)($params['person_type_id'] ?? 0);
		$siteId = $this->siteId((string)($params['site_id'] ?? ''));

		if ($userId <= 0) {
			throw new CommandException($this->loc('ERROR_USER_REQUIRED'));
		}

		if ($personTypeId <= 0) {
			throw new CommandException($this->loc('ERROR_PERSON_TYPE_REQUIRED'));
		}

		$currency = trim((string)($params['currency'] ?? ''));
		$items = is_array($params['items'] ?? null) ? array_values($params['items']) : [];

		if ($items === []) {
			throw new CommandException($this->loc('ERROR_ITEMS_REQUIRED'));
		}

		try {
			$basket = $this->buildBasket($siteId, $items);
			$order = BxOrder::create($siteId);
			$this->apply($order->setField('USER_ID', $userId));

			if ($currency !== '') {
				$this->apply($order->setField('CURRENCY', $currency));
			}

			$this->apply($order->setPersonTypeId($personTypeId));

			$basketResult = $order->setBasket($basket);
			$this->apply($basketResult);

			$properties = is_array($params['properties'] ?? null) ? $params['properties'] : [];
			$this->applyProperties($order, $properties);

			$statusId = trim((string)($params['status_id'] ?? ''));

			if ($statusId !== '') {
				$this->apply($order->setField('STATUS_ID', $statusId));
			}

			if (array_key_exists('comments', $params)) {
				$this->apply($order->setField('COMMENTS', (string)$params['comments']));
			}

			$this->apply($order->doFinalAction(true));
			$saveResult = $order->save();
			$this->apply($saveResult);
			$orderId = (int)$saveResult->getId();
		} catch (CommandException $error) {
			throw $error;
		} catch (Throwable $error) {
			throw new CommandException(
				trim($error->getMessage()) !== '' ? $error->getMessage() : $this->loc('ERROR_SAVE')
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

	/**
	 * Get the site ID from the parameter or the default site.
	 *
	 * @throws CommandException
	 * @return string
	 */
	private function siteId(string $siteId): string
	{
		$siteId = trim($siteId);

		if ($siteId !== '') {
			if (SiteHelper::getById($siteId) === null) {
				throw new CommandException($this->loc('ERROR_SITE_NOT_FOUND', ['#ID#' => $siteId]));
			}

			return $siteId;
		}

		$site = SiteHelper::getDefaultSite();

		if ($site === null) {
			throw new CommandException($this->loc('ERROR_SITE_DEFAULT'));
		}

		return (string)$site['LID'];
	}

	/**
	 * Build an orderable basket from the requested items.
	 *
	 * @param list<mixed> $items
	 * @throws CommandException
	 * @return BxBasketBase
	 */
	private function buildBasket(string $siteId, array $items): BxBasketBase
	{
		$basket = BxBasket::create($siteId);

		foreach ($items as $item) {
			$productId = is_array($item) ? (int)($item['product_id'] ?? 0) : 0;
			$quantity = is_array($item) ? (float)($item['quantity'] ?? 0) : 0;

			if ($productId <= 0 || $quantity <= 0) {
				throw new CommandException($this->loc('ERROR_ITEM_INVALID'));
			}

			$basketItem = $basket->createItem('catalog', $productId);
			$setResult = $basketItem->setFields([
				'PRODUCT_PROVIDER_CLASS' => BxCatalogBasket::getDefaultProviderName(),
				'QUANTITY' => $quantity,
			]);
			$this->apply($setResult);
		}

		$this->apply($basket->refresh());
		$orderable = $basket->getOrderableItems();

		if ($orderable->isEmpty()) {
			throw new CommandException($this->loc('ERROR_ITEMS_UNAVAILABLE'));
		}

		return $orderable;
	}

	/**
	 * Set order properties by their codes.
	 *
	 * @param array<mixed> $properties
	 * @throws CommandException
	 * @return void
	 */
	private function applyProperties(BxOrder $order, array $properties): void
	{
		if ($properties === []) {
			return;
		}

		$collection = $order->getPropertyCollection();

		foreach ($properties as $code => $value) {
			$code = (string)$code;
			$property = $collection->getItemByOrderPropertyCode($code);

			if ($property === null) {
				throw new CommandException($this->loc('ERROR_PROPERTY_NOT_FOUND', ['#CODE#' => $code]));
			}

			$this->apply($property->setValue((string)$value));
		}
	}

	/**
	 * Throw a command error when a Bitrix result is not successful.
	 *
	 * @throws CommandException
	 * @return void
	 */
	private function apply(mixed $result): void
	{
		if (!is_object($result) || !method_exists($result, 'isSuccess')) {
			return;
		}

		if (!$result->isSuccess()) {
			$messages = method_exists($result, 'getErrorMessages')
				? implode('; ', $result->getErrorMessages())
				: '';

			throw new CommandException($messages !== '' ? $messages : $this->loc('ERROR_SAVE'));
		}
	}
}
