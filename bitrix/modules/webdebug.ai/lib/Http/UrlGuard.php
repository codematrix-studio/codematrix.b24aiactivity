<?php

declare(strict_types=1);

namespace WD\AI\Http;

use WD\AI\Http\Exception\HttpException;
use WD\AI\Localization\Loc;

/**
 * Rejects outbound requests to private and reserved networks.
 */
final class UrlGuard
{
	private const HOSTNAME_PATTERN = '#^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?'
		. '(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+\.?$#i';

	private const BLOCKED_NETWORKS = [
		'0.0.0.0/8',
		'10.0.0.0/8',
		'100.64.0.0/10',
		'127.0.0.0/8',
		'169.254.0.0/16',
		'172.16.0.0/12',
		'192.0.0.0/24',
		'192.0.2.0/24',
		'192.88.99.0/24',
		'192.168.0.0/16',
		'198.18.0.0/15',
		'198.51.100.0/24',
		'203.0.113.0/24',
		'224.0.0.0/4',
		'240.0.0.0/4',
		'255.255.255.255/32',
		'::/96',
		'::1/128',
		'::ffff:0:0/96',
		'64:ff9b::/96',
		'64:ff9b:1::/48',
		'100::/64',
		'2001::/32',
		'2001:10::/28',
		'2001:20::/28',
		'2001:db8::/32',
		'2002::/16',
		'3fff::/20',
		'fc00::/7',
		'fe80::/10',
		'ff00::/8',
	];

	/**
	 * Reject hosts that resolve to private or reserved addresses.
	 *
	 * Every resolved IPv4 and IPv6 address is checked, so a host with a
	 * public A record and a private AAAA record is rejected.
	 *
	 * @throws HttpException
	 * @return void
	 */
	public static function assertPublicHost(string $host): void
	{
		$host = self::normalizeHost($host);
		self::assertHostName($host);
		self::assertResolvedHost($host);
	}

	/**
	 * Normalize a host from a URL.
	 *
	 * @param string $host
	 * @return string
	 */
	public static function normalizeHost(string $host): string
	{
		return strtolower(rtrim(trim($host, '[]'), '.'));
	}

	/**
	 * Reject IP literals and malformed host names.
	 *
	 * @throws HttpException
	 * @return void
	 */
	public static function assertHostName(string $host): void
	{
		if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
			throw new HttpException((string)Loc::getMessage('IP_NOT_ALLOWED', class: static::class));
		}

		if (!self::isHostName($host)) {
			throw new HttpException((string)Loc::getMessage('HOST_INVALID', class: static::class));
		}
	}

	/**
	 * Check the value is a valid domain name.
	 *
	 * @param string $host
	 * @return bool
	 */
	public static function isHostName(string $host): bool
	{
		return preg_match(self::HOSTNAME_PATTERN, $host) === 1;
	}

	/**
	 * Reject hosts that resolve to private or reserved addresses.
	 *
	 * @throws HttpException
	 * @return void
	 */
	public static function assertResolvedHost(string $host): void
	{
		$ips = self::resolve($host);

		if ($ips === []) {
			throw new HttpException((string)Loc::getMessage('HOST_NOT_RESOLVED', class: static::class));
		}

		foreach ($ips as $ip) {
			self::assertPublicIp($ip);
		}
	}

	/**
	 * Reject a single IP address that is not globally routable.
	 *
	 * @throws HttpException
	 * @return void
	 */
	public static function assertPublicIp(string $ip): void
	{
		if (!self::isPublicIp($ip)) {
			throw new HttpException((string)Loc::getMessage('ADDRESS_NOT_ALLOWED', class: static::class));
		}
	}

	/**
	 * Resolve a host to its IPv4 and IPv6 addresses.
	 *
	 * @return list<string>
	 */
	private static function resolve(string $host): array
	{
		$ips = array_merge(
			gethostbynamel($host) ?: [],
			self::resolveIpv6($host)
		);

		return array_values(array_unique($ips));
	}

	/**
	 * @return list<string>
	 */
	private static function resolveIpv6(string $host): array
	{
		// A failed lookup returns false; resolver warnings are not actionable.
		set_error_handler(static fn(): bool => true);

		try {
			$records = dns_get_record($host, DNS_AAAA);
		} finally {
			restore_error_handler();
		}

		if (!is_array($records)) {
			return [];
		}

		$ips = [];

		foreach ($records as $record) {
			if (isset($record['ipv6']) && is_string($record['ipv6'])) {
				$ips[] = $record['ipv6'];
			}
		}

		return $ips;
	}

	/**
	 * Check an IP address is globally routable.
	 *
	 * @param string $ip
	 * @return bool
	 */
	private static function isPublicIp(string $ip): bool
	{
		$binary = inet_pton($ip);

		if ($binary === false) {
			return false;
		}

		foreach (self::BLOCKED_NETWORKS as $cidr) {
			if (self::inNetwork($binary, $cidr)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Check a binary address belongs to a CIDR network.
	 *
	 * @param string $binary
	 * @param string $cidr
	 * @return bool
	 */
	private static function inNetwork(string $binary, string $cidr): bool
	{
		[$network, $bits] = explode('/', $cidr, 2);
		$networkBinary = inet_pton($network);

		if ($networkBinary === false || strlen($networkBinary) !== strlen($binary)) {
			return false;
		}

		$bits = (int)$bits;
		$bytes = intdiv($bits, 8);

		if (strncmp($binary, $networkBinary, $bytes) !== 0) {
			return false;
		}

		$remainder = $bits % 8;

		if ($remainder === 0) {
			return true;
		}

		$mask = chr((0xFF << (8 - $remainder)) & 0xFF);

		return (substr($binary, $bytes, 1) & $mask) === (substr($networkBinary, $bytes, 1) & $mask);
	}
}
