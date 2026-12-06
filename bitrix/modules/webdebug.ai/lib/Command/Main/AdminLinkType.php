<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

/**
 * Objects that can be linked to an admin page.
 */
enum AdminLinkType: string
{
	case AdminPage = 'admin_page';
	case Agent = 'agent';
	case Delivery = 'delivery';
	case Directory = 'directory';
	case Element = 'element';
	case File = 'file';
	case Extra = 'extra';
	case Group = 'group';
	case Iblock = 'iblock';
	case IblockType = 'iblock_type';
	case Measure = 'measure';
	case ModuleSettings = 'module_settings';
	case Order = 'order';
	case OrderStatus = 'order_status';
	case PaySystem = 'pay_system';
	case Payment = 'payment';
	case PersonType = 'person_type';
	case PriceType = 'price_type';
	case Product = 'product';
	case Rounding = 'rounding';
	case Section = 'section';
	case Shipment = 'shipment';
	case Site = 'site';
	case Store = 'store';
	case Template = 'template';
	case User = 'user';
	case Vat = 'vat';

	/**
	 * Get the parameter that identifies the object.
	 *
	 * @return string
	 */
	public function identifier(): string
	{
		return $this->usesCode() ? 'code' : 'id';
	}

	/**
	 * Check the object is identified by a string code.
	 *
	 * @return bool
	 */
	public function usesCode(): bool
	{
		return match ($this) {
			self::AdminPage, self::IblockType, self::ModuleSettings, self::OrderStatus, self::Site,
			self::Template => true,
			default => false,
		};
	}

	/**
	 * Check the object requires the parent order ID.
	 *
	 * @return bool
	 */
	public function requiresOrderId(): bool
	{
		return match ($this) {
			self::Payment, self::Shipment => true,
			default => false,
		};
	}

	/**
	 * Get the Bitrix module that owns the admin page.
	 *
	 * @return string|null Null when the object has its own access check.
	 */
	public function moduleId(): ?string
	{
		return match ($this) {
			self::Agent, self::Site, self::Template => 'main',
			self::Element, self::Iblock, self::IblockType, self::Section => 'iblock',
			self::Delivery, self::Order, self::OrderStatus, self::PaySystem,
			self::Payment, self::PersonType, self::Shipment => 'sale',
			self::Extra, self::Measure, self::PriceType, self::Product,
			self::Rounding, self::Store, self::Vat => 'catalog',
			self::AdminPage, self::Directory, self::File, self::Group,
			self::ModuleSettings, self::User => null,
		};
	}
}
