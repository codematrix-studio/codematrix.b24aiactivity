<?php

declare(strict_types=1);

namespace WD\AI\Bitrix;

use Bitrix\Main\Config\Option as BxOption;
use Bitrix\Main\SiteDomainTable as BxSiteDomain;
use Bitrix\Main\SiteTable as BxSite;

class Site
{
	/**
	 * Check the site is a development server.
	 *
	 * Bitrix stores this flag in the main module option `update_devsrv`.
	 */
	public static function isDevelopment(): bool
	{
		if (!class_exists(BxOption::class)) {
			return false;
		}

		return BxOption::get('main', 'update_devsrv', 'N') === 'Y';
	}

	/**
	 * Get bitrix default site id
	 * @param array<mixed> $filter
	 * @param array<string,string> $order
	 * @return array<string, array<string, mixed>>
	 */
	public static function getList(
		array $filter = [],
		array $order = ['SORT' => 'ASC'],
	): array {
		// Using cache
		static $cache = [];
		$cacheKey = md5(serialize($filter) . serialize($order));
		$result = &$cache[$cacheKey];
		if (!is_null($result)) {
			return $result;
		}

		// If no cache
		$result = [];
		$queryResult = BxSite::getList([
			'filter' => $filter,
			'order' => $order
		]);
		while ($siteRaw = $queryResult->fetch()) {
			$site = [
				'SITE_ID' => $siteRaw['LID'],
				'NAME_FORMATTED' => static::formatSiteName($siteRaw),
				...$siteRaw
			];

			// Normalize
			self::normalizeSite($site);

			$result[$site['LID']] = $site;
		}

		return $result;
	}

	/**
	 * Normalize site fields
	 * @param array<string,mixed> $site
	 * @return void
	 */
	private static function normalizeSite(array &$site): void
	{
		// Int
		foreach (['SORT', 'CULTURE_ID'] as $field) {
			if (array_key_exists($field, $site)) {
				$site[$field] = (int)$site[$field];
			}
		}

		// Bool
		foreach (['ACTIVE', 'DEF', 'DOMAIN_LIMITED'] as $field) {
			if (array_key_exists($field, $site)) {
				$site[$field] = $site[$field] === 'Y';
			}
		}
	}

	/**
	 * Get configured domains of all sites and their aliases.
	 *
	 * The HTTP Host header is not used: it is controlled by the client.
	 *
	 * @return list<string>
	 */
	public static function getDomains(): array
	{
		if (!class_exists(BxSite::class)) {
			return [];
		}

		$domains = [];

		foreach (static::getList() as $site) {
			$domain = self::normalizeDomain((string)($site['SERVER_NAME'] ?? ''));

			if ($domain !== '') {
				$domains[$domain] = $domain;
			}
		}

		if (class_exists(BxSiteDomain::class)) {
			$rows = BxSiteDomain::getList(['select' => ['DOMAIN']])->fetchAll();

			foreach ($rows as $row) {
				$domain = self::normalizeDomain((string)($row['DOMAIN'] ?? ''));

				if ($domain !== '') {
					$domains[$domain] = $domain;
				}
			}
		}

		return array_values($domains);
	}

	/**
	 * Normalize a site domain or host name.
	 *
	 * @param string $value
	 * @return string
	 */
	private static function normalizeDomain(string $value): string
	{
		$value = trim($value);

		if ($value === '') {
			return '';
		}

		if (!str_contains($value, '://')) {
			$value = 'http://' . $value;
		}

		$host = parse_url($value, PHP_URL_HOST);

		return is_string($host) ? strtolower(rtrim($host, '.')) : '';
	}

	/**
	 * Resolve the site domain: SERVER_NAME or the first configured domain.
	 *
	 * @param array<string, mixed> $site
	 * @return string
	 */
	public static function getDomain(array $site): string
	{
		$domain = self::normalizeDomain((string)($site['SERVER_NAME'] ?? ''));

		if ($domain !== '') {
			return $domain;
		}

		$siteId = (string)($site['LID'] ?? '');

		if ($siteId === '' || !class_exists(BxSiteDomain::class)) {
			return '';
		}

		$row = BxSiteDomain::getList([
			'filter' => ['=LID' => $siteId],
			'limit' => 1,
			'order' => ['DOMAIN' => 'ASC'],
			'select' => ['DOMAIN'],
		])->fetch();

		return is_array($row) ? self::normalizeDomain((string)($row['DOMAIN'] ?? '')) : '';
	}

	/**
	 * Get bitrix default site id
	 * @return array<string,string|int>|null
	 */
	public static function getDefaultSite(): ?array
	{
		$filter = ['=DEF' => 'Y'];

		$sites = static::getList($filter);

		return reset($sites) ?: null;
	}

	/**
	 * Get bitrix site by id
	 * @return array<string,mixed>
	 */
	public static function getById(string $siteId): ?array
	{
		// Get full sites list
		$list = static::getList(order: ['SORT' => 'ASC']);

		// Get default site
		$site = array_filter($list, fn($site) => $site['LID'] === $siteId);
		if (!$site) {
			return null;
		}

		// Duplicate SITE_ID from LID
		$result = reset($site);
		$result = ['SITE_ID' => $result['LID'], ...$result];

		// Convert integer
		$integerKeys = ['SORT', 'CULTURE_ID'];
		foreach ($integerKeys as $key) {
			if (!array_key_exists($key, $result)) {
				continue;
			}
			$result[$key] = (int)$result[$key];
		}

		return $result;
	}

	/**
	 * Format site name
	 * @param array<string,mixed> $site
	 * @return string
	 */
	public static function formatSiteName(array $site): string
	{
		return "[{$site['LID']}] {$site['NAME']} - {$site['SERVER_NAME']}";
	}

	/**
	 * Get bitrix version (25.100.300)
	 * @return string
	 */
	public static function getBitrixVersion(): string
	{
		return SM_VERSION;
	}

	/**
	 * Get bitrix version date (2025-03-21 14:47:03)
	 * @return string
	 */
	public static function getBitrixVersionDate(): string
	{
		return SM_VERSION_DATE;
	}

	/**
	 * Get bitrix license hash (secret)
	 * @return string
	 */
	public static function getBitrixLicense(): string
	{
		return (new \Bitrix\Main\License())->getKey();
	}

	/**
	 * Get bitrix license hash (c73f024b8842aff9d9f74c1f9d678ea9)
	 * @return string
	 */
	public static function getBitrixLicenseHash(): string
	{
		$license = static::getBitrixLicense();

		return md5("BITRIX{$license}LICENCE");
	}
}
