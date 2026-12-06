<?php

declare(strict_types=1);

namespace WD\AI\Admin\Promo;

use WD\AI\Provider\Adapter\AbstractAdapter;
use WD\AI\Provider\Registry as ProviderRegistry;

/**
 * Promo services available through the internal admin redirect.
 */
final class PromoServiceRegistry
{
	/** @var array<string, PromoServiceInterface> */
	private array $services = [];

	public function __construct(?ProviderRegistry $providers = null)
	{
		$this->register(new ExternalPromoService(
			'platipomiru',
			'https://platipomiru.com/?utm_source=sondr_ru&utm_medium=cpa'
		));
		$this->register(new ExternalPromoService('shopproxy', 'https://ru.shopproxy.net'));

		foreach (($providers ?? new ProviderRegistry())->getAll() as $providerClass) {
			$url = $providerClass::getRegistrationUrl();

			if ($url === null || trim($url) === '') {
				continue;
			}

			$this->register(new ProviderPromoService($providerClass));
		}
	}

	public function register(PromoServiceInterface $service): void
	{
		$this->services[$service->getId()] = $service;
	}

	public function getById(string $id): ?PromoServiceInterface
	{
		return $this->services[$id] ?? null;
	}

	/**
	 * @param class-string<AbstractAdapter> $providerClass
	 */
	public function findByProviderClass(string $providerClass): ?PromoServiceInterface
	{
		foreach ($this->services as $service) {
			if ($service->getProviderClass() === $providerClass) {
				return $service;
			}
		}

		return null;
	}

	/**
	 * @return list<PromoServiceInterface>
	 */
	public function getAll(): array
	{
		return array_values($this->services);
	}
}
