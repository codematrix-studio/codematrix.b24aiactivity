<?php

declare(strict_types=1);

namespace WD\AI\Admin\Promo;

use WD\AI\Provider\Adapter\AbstractAdapter;

/**
 * Promo service backed by a provider adapter.
 */
final class ProviderPromoService implements PromoServiceInterface
{
	/**
	 * @param class-string<AbstractAdapter> $providerClass
	 */
	public function __construct(
		private readonly string $providerClass,
	) {
	}

	public function getId(): string
	{
		return $this->providerClass::getId();
	}

	public function getUrl(): ?string
	{
		return $this->providerClass::getRegistrationUrl();
	}

	/**
	 * @return class-string<AbstractAdapter>
	 */
	public function getProviderClass(): string
	{
		return $this->providerClass;
	}
}
