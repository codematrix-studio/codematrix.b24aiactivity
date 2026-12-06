<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use InvalidArgumentException;

/**
 * Builds relative links to Bitrix admin pages.
 */
final class AdminLinkData
{
	private const ADMIN_PREFIX = '/bitrix/admin/';

	private function __construct()
	{
	}

	/**
	 * Module settings page.
	 *
	 * @return string
	 */
	public static function moduleSettings(string $moduleId, string $lang): string
	{
		return self::build('settings.php', [
			'lang' => $lang,
			'mid' => $moduleId,
		]);
	}

	/**
	 * Arbitrary admin page.
	 *
	 * @throws InvalidArgumentException
	 * @return string
	 */
	public static function adminPage(string $path, string $lang): string
	{
		$path = ltrim(trim($path), '/');

		if (
			$path === ''
			|| str_contains($path, '..')
			|| preg_match('#^[a-z0-9_./-]+\.php$#i', $path) !== 1
		) {
			throw new InvalidArgumentException('Invalid admin page path');
		}

		return '/bitrix/admin/' . $path . '?' . http_build_query(['lang' => $lang]);
	}

	/**
	 * Agent edit page.
	 *
	 * @return string
	 */
	public static function agent(int $id, string $lang): string
	{
		return self::build('agent_edit.php', [
			'ID' => $id,
			'lang' => $lang,
		]);
	}

	/**
	 * Delivery service edit page.
	 *
	 * @return string
	 */
	public static function delivery(int $id, string $lang): string
	{
		return self::build('sale_delivery_service_edit.php', [
			'lang' => $lang,
			'PARENT_ID' => '',
			'ID' => $id,
		]);
	}

	/**
	 * Catalog extra charge edit page.
	 *
	 * @return string
	 */
	public static function extra(int $id, string $lang): string
	{
		return self::build('cat_extra_edit.php', [
			'ID' => $id,
			'lang' => $lang,
		]);
	}

	/**
	 * User group edit page.
	 *
	 * @return string
	 */
	public static function group(int $id, string $lang): string
	{
		return self::build('group_edit.php', [
			'lang' => $lang,
			'ID' => $id,
		]);
	}

	/**
	 * Iblock edit page.
	 *
	 * @return string
	 */
	public static function iblock(int $id, string $type, string $lang): string
	{
		return self::build('iblock_edit.php', [
			'type' => $type,
			'lang' => $lang,
			'ID' => $id,
			'admin' => 'Y',
		]);
	}

	/**
	 * Iblock type edit page.
	 *
	 * @return string
	 */
	public static function iblockType(string $id, string $lang): string
	{
		return self::build('iblock_type_edit.php', [
			'lang' => $lang,
			'ID' => $id,
		]);
	}

	/**
	 * Measurement unit edit page.
	 *
	 * @return string
	 */
	public static function measure(int $id, string $lang): string
	{
		return self::build('cat_measure_edit.php', [
			'ID' => $id,
			'lang' => $lang,
		]);
	}

	/**
	 * Order view page.
	 *
	 * @return string
	 */
	public static function order(int $id, string $lang): string
	{
		return self::build('sale_order_view.php', [
			'ID' => $id,
			'lang' => $lang,
		]);
	}

	/**
	 * Order status edit page.
	 *
	 * @return string
	 */
	public static function orderStatus(string $id, string $lang): string
	{
		return self::build('sale_status_edit.php', [
			'ID' => $id,
			'lang' => $lang,
		]);
	}

	/**
	 * Payment system edit page.
	 *
	 * @return string
	 */
	public static function paySystem(int $id): string
	{
		return self::build('sale_pay_system_edit.php', [
			'ID' => $id,
		]);
	}

	/**
	 * Order payment edit page.
	 *
	 * @return string
	 */
	public static function payment(int $orderId, int $paymentId, string $lang): string
	{
		return self::build('sale_order_payment_edit.php', [
			'order_id' => $orderId,
			'payment_id' => $paymentId,
			'lang' => $lang,
			'filter' => 'Y',
			'set_filter' => 'Y',
		]);
	}

	/**
	 * Payer type edit page.
	 *
	 * @return string
	 */
	public static function personType(int $id, string $lang): string
	{
		return self::build('sale_person_type_edit.php', [
			'ID' => $id,
			'lang' => $lang,
		]);
	}

	/**
	 * Price type edit page.
	 *
	 * @return string
	 */
	public static function priceType(int $id, string $lang): string
	{
		return self::build('cat_group_edit.php', [
			'ID' => $id,
			'lang' => $lang,
		]);
	}

	/**
	 * Rounding rule edit page.
	 *
	 * @return string
	 */
	public static function rounding(int $id, string $lang): string
	{
		return self::build('cat_round_edit.php', [
			'ID' => $id,
			'lang' => $lang,
		]);
	}

	/**
	 * Order shipment edit page.
	 *
	 * @return string
	 */
	public static function shipment(int $orderId, int $shipmentId, string $lang): string
	{
		return self::build('sale_order_shipment_edit.php', [
			'order_id' => $orderId,
			'shipment_id' => $shipmentId,
			'lang' => $lang,
			'filter' => 'Y',
			'set_filter' => 'Y',
		]);
	}

	/**
	 * Site edit page.
	 *
	 * @return string
	 */
	public static function site(string $id, string $lang): string
	{
		return self::build('site_edit.php', [
			'LID' => $id,
			'lang' => $lang,
		]);
	}

	/**
	 * Store edit page.
	 *
	 * @return string
	 */
	public static function store(int $id): string
	{
		return self::build('cat_store_edit.php', [
			'ID' => $id,
		]);
	}

	/**
	 * Site template edit page.
	 *
	 * @return string
	 */
	public static function template(string $id, string $lang): string
	{
		return self::build('template_edit.php', [
			'ID' => $id,
			'lang' => $lang,
		]);
	}

	/**
	 * User edit page.
	 *
	 * @return string
	 */
	public static function user(int $id, string $lang): string
	{
		return self::build('user_edit.php', [
			'lang' => $lang,
			'ID' => $id,
		]);
	}

	/**
	 * VAT rate edit page.
	 *
	 * @return string
	 */
	public static function vat(int $id, string $lang): string
	{
		return self::build('cat_vat_edit.php', [
			'ID' => $id,
			'lang' => $lang,
		]);
	}

	/**
	 * Build an admin URI with query parameters.
	 *
	 * @param array<string, string|int> $params
	 * @return string
	 */
	private static function build(string $page, array $params): string
	{
		return self::ADMIN_PREFIX . $page . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
	}
}
