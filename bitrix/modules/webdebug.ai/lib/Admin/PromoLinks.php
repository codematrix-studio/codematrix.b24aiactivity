<?php

declare(strict_types=1);

namespace WD\AI\Admin;

use WD\AI\Admin\Promo\PromoServiceRegistry;

/**
 * Resolves promo service codes through the promo service registry.
 */
final class PromoLinks
{
	/**
	 * Resolve a promo service code to the external URL.
	 *
	 * @return string|null
	 */
	public static function get(string $code): ?string
	{
		return (new PromoServiceRegistry())->getById($code)?->getUrl();
	}
}
