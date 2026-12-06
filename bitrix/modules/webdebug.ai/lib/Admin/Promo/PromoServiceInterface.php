<?php

declare(strict_types=1);

namespace WD\AI\Admin\Promo;

/**
 * External service link exposed through the internal promo redirect.
 */
interface PromoServiceInterface
{
	public function getId(): string;

	public function getUrl(): ?string;

	/**
	 * @return class-string<\WD\AI\Provider\Adapter\AbstractAdapter>|null
	 */
	public function getProviderClass(): ?string;
}
