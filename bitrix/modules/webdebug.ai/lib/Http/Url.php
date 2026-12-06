<?php

declare(strict_types=1);

namespace WD\AI\Http;

use Bitrix\Main\Context as BxContext;
use Bitrix\Main\HttpRequest as BxHttpRequest;

use WD\AI\Bitrix\EventHandler;
use WD\AI\Provider\Proxy;

class Url
{
	/**
	 * Check URL starts with http:// or https://
	 * @return bool
	 */
	public static function isUrlAbsolute(string $url): bool
	{
		return !!preg_match('#^https?://#i', $url);
	}

	/**
	 * Build absolute URL from relative one (using proto and current domain)
	 * Already absolute URLs are returned as is
	 * @return string
	 */
	public static function getAbsoluteUrl(string $url): string
	{
		if (static::isUrlAbsolute($url)) {
			return $url;
		}

		$domain = static::getDomain();
		if (!$domain) {
			return $url;
		}

		if (mb_substr($url, 0, 1) !== '/') {
			$url = '/' . $url;
		}

		$proto = static::isHttps() ? 'https' : 'http';

		return "{$proto}://{$domain}{$url}";
	}

	/**
	 * Get current domain (without port)
	 * @return ?string
	 */
	public static function getDomain(bool $deletePort = false): ?string
	{
		$host = BxContext::getCurrent()->getServer()->getHttpHost();
		if (is_null($host)) {
			return null;
		}

		if ($deletePort) {
			$host = preg_replace('#:(\d+)$#', '', $host);
		}

		return $host;
	}

	/**
	 * Check HTTPS mode
	 * @return bool
	 */
	public static function isHttps(): bool
	{
		if (php_sapi_name() === 'cli') {
			return false;
		}

		/** @var BxHttpRequest $request */
		$request = \Bitrix\Main\Context::getCurrent()->getRequest();

		return $request->isHttps();
	}

	/**
	 * Get current user IP address
	 * @return ?string
	 */
	public static function getRemoteIp(): ?string
	{
		$result = $_SERVER['REMOTE_ADDR'] ?: null;

		foreach (EventHandler::getHandlers('onGetIp') as $handler) {
			EventHandler::executeHandler($handler, [&$result]);
		}

		if (!is_string($result)) {
			$result = null;
		}

		return $result;
	}

	/**
	 * Get current site WAN IP
	 * @return ?string
	 */
	public static function getWanIp(): ?string
	{
		static $ipCache = null;

		if (!is_null($ipCache)) {
			return $ipCache;
		}

		$services = ['https://2ip.io'];

		// It's important to set `curl` in User-Agent:
		// 2ip.io (and similar) returns just string with IP
		$proxy = new Proxy();
		$http = $proxy->createClient()
			->setHeader('User-agent', 'curl/8.17.0')
			->setTimeout(3);

		foreach ($services as $url) {
			$response = $http->get($url);
			if (!$response || !is_string($response)) {
				continue;
			}

			$response = trim($response);
			if (!preg_match('#^[\d]{1,3}\.[\d]{1,3}\.[\d]{1,3}\.[\d]{1,3}$#', $response)) {
				continue;
			}

			return $response;
		}

		return null;
	}
}
