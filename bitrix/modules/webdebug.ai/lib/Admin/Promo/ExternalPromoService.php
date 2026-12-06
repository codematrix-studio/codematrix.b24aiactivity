<?php

declare(strict_types=1);

namespace WD\AI\Admin\Promo;

/**
 * Promo service not backed by a provider adapter.
 */
final class ExternalPromoService implements PromoServiceInterface
{
	public function __construct(
		private readonly string $id,
		private readonly string $url,
	) {
	}

	public function getId(): string
	{
		return $this->id;
	}

	public function getUrl(): string
	{
		return $this->url;
	}

	public function getProviderClass(): ?string
	{
		return null;
	}
}
