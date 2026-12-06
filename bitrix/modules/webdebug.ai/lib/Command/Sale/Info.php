<?php

declare(strict_types=1);

namespace WD\AI\Command\Sale;

use Bitrix\Main\Loader as BxLoader;
use Bitrix\Sale\Delivery\Services\Manager as BxDeliveryManager;
use Bitrix\Sale\Internals\PersonTypeTable as BxPersonType;
use Bitrix\Sale\OrderStatus as BxOrderStatus;
use Bitrix\Sale\PaySystem\Manager as BxPaySystem;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Bitrix\Catalog as CatalogHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;

/**
 * Returns the current shop configuration: payers, payments, deliveries, prices,
 * stores and related catalog data.
 */
#[ReadCommand(id: 'sale:info')]
final class Info extends AbstractCommand
{
	private const SECTIONS = [
		'currencies',
		'deliveries',
		'measures',
		'order_statuses',
		'pay_systems',
		'person_types',
		'price_types',
		'stores',
		'vat_rates',
	];

	private const PAY_SYSTEM_FIELDS = [
		'ID' => 'int',
		'PAY_SYSTEM_ID' => 'int',
		'PERSON_TYPE_ID' => 'int',
		'NAME' => 'string',
		'CODE' => 'string',
		'ACTIVE' => 'bool',
	];

	private const DELIVERY_FIELDS = [
		'ID' => 'int',
		'CODE' => 'string',
		'NAME' => 'string',
		'ACTIVE' => 'bool',
		'CURRENCY' => 'string',
	];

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
				'sections' => [
					'description' => $this->loc('PARAM_SECTIONS'),
					'items' => [
						'enum' => self::SECTIONS,
						'type' => 'string',
					],
					'type' => 'array',
					'uniqueItems' => true,
				],
			],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'base_currency' => ['type' => ['string', 'null']],
				'base_price_type_id' => ['type' => ['integer', 'null']],
				'currencies' => $this->listSchema(),
				'deliveries' => $this->listSchema(),
				'measures' => $this->listSchema(),
				'order_statuses' => $this->listSchema(),
				'pay_systems' => $this->listSchema(),
				'person_types' => $this->listSchema(),
				'price_types' => $this->listSchema(),
				'stores' => $this->listSchema(),
				'vat_rates' => $this->listSchema(),
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		if (!BxLoader::includeModule('catalog') || !BxLoader::includeModule('sale')) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canRead('catalog') || !ModuleAccess::canRead('sale')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$sections = $this->resolveSections($params['sections'] ?? null);
		$result = [
			'base_currency' => CatalogHelper::getBaseCurrency(),
			'base_price_type_id' => CatalogHelper::getBasePriceTypeId(),
		];

		foreach ($sections as $section) {
			$result[$section] = match ($section) {
				'currencies' => $this->pick(
					array_values(CatalogHelper::getCurrencies()),
					['CURRENCY', 'NAME', 'TITLE', 'BASE']
				),
				'deliveries' => $this->getDeliveries(),
				'measures' => $this->pick(
					array_values(CatalogHelper::getMeasures()),
					['ID', 'CODE', 'MEASURE_TITLE', 'SYMBOL', 'SYMBOL_INTL', 'IS_DEFAULT']
				),
				'order_statuses' => $this->getOrderStatuses(),
				'pay_systems' => $this->getPaySystems(),
				'person_types' => $this->getPersonTypes(),
				'price_types' => $this->pick(
					array_values(CatalogHelper::getPriceTypes()),
					['ID', 'CODE', 'NAME_LANG', 'BASE']
				),
				'stores' => $this->pick(
					array_values(CatalogHelper::getStores()),
					['ID', 'TITLE', 'ADDRESS', 'PHONE', 'SCHEDULE', 'ACTIVE', 'IS_DEFAULT']
				),
				'vat_rates' => $this->pick(
					array_values(CatalogHelper::getVatRates()),
					['ID', 'NAME', 'RATE', 'ACTIVE']
				),
				default => [],
			};
		}

		return $result;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function getPersonTypes(): array
	{
		$entity = BxPersonType::getEntity();
		$items = [];

		$rows = BxPersonType::getList([
			'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
			'select' => ['ID', 'LID', 'NAME', 'CODE', 'ACTIVE'],
		])->fetchAll();

		foreach ($rows as $row) {
			$items[] = SaleData::normalize($row, $entity);
		}

		return $items;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function getPaySystems(): array
	{
		$items = [];
		$result = BxPaySystem::getList([
			'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
			'select' => array_keys(self::PAY_SYSTEM_FIELDS),
		]);

		while ($row = $result->fetch()) {
			$items[] = RowSchema::normalize($row, self::PAY_SYSTEM_FIELDS);
		}

		return $items;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function getDeliveries(): array
	{
		$items = [];
		$result = BxDeliveryManager::getList([
			'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
			'select' => array_keys(self::DELIVERY_FIELDS),
		]);

		while ($row = $result->fetch()) {
			$items[] = RowSchema::normalize($row, self::DELIVERY_FIELDS);
		}

		return $items;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function getOrderStatuses(): array
	{
		$names = BxOrderStatus::getAllStatusesNames();
		$items = [];
		$result = BxOrderStatus::getList([
			'filter' => ['=TYPE' => 'O'],
			'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
			'select' => ['ID'],
		]);

		while ($row = $result->fetch()) {
			$id = (string)($row['ID'] ?? '');
			$items[] = [
				'ID' => $id,
				'NAME' => (string)($names[$id] ?? $id),
			];
		}

		return $items;
	}

	/**
	 * Keep only the requested keys.
	 *
	 * @param list<array<string, mixed>> $items
	 * @param list<string> $fields
	 * @return list<array<string, mixed>>
	 */
	private function pick(array $items, array $fields): array
	{
		return array_map(
			static fn(array $item): array => array_intersect_key(
				$item,
				array_flip($fields)
			),
			$items
		);
	}

	/**
	 * @return list<string>
	 */
	private function resolveSections(mixed $value): array
	{
		if (!is_array($value)) {
			return self::SECTIONS;
		}

		$sections = [];

		foreach ($value as $section) {
			if (is_string($section) && in_array($section, self::SECTIONS, true)) {
				$sections[] = $section;
			}
		}

		return $sections === [] ? self::SECTIONS : $sections;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function listSchema(): array
	{
		return [
			'items' => [
				'additionalProperties' => true,
				'type' => 'object',
			],
			'type' => 'array',
		];
	}
}
