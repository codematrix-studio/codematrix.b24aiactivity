<?php

declare(strict_types=1);

namespace WD\AI\Http;

use Bitrix\Main\Event;
use Bitrix\Main\EventManager;

use WD\AI\Bitrix\Site;
use WD\AI\Http\Exception\HttpException;
use WD\AI\Localization\Loc;
use WD\AI\Provider\Registry as ProviderRegistry;
use WD\AI\Setting\OptionRegistry;
use WD\AI\Setting\Options;

/**
 * Outbound URL policy: allowlist plus an extension event.
 *
 * Handlers of `OnCheckOutboundUrl` may return `allowed => true` to bypass all
 * host checks, or `allowed => false` to deny the request.
 */
final class UrlPolicy
{
	public const CONTEXT_HTTP_PROBE = 'http_probe';

	public const CONTEXT_HTTP_TEXT = 'http_text';

	public const CONTEXT_PROVIDER = 'provider';

	public const EVENT = 'OnCheckOutboundUrl';

	/** @var list<string>|null */
	private ?array $allowedHosts = null;

	/** @var array<string, bool|null> */
	private array $decisions = [];

	/** @var list<string>|null */
	private ?array $projectDomains = null;

	/**
	 * @param list<string>|null $hosts Explicit patterns for tests and custom wiring
	 */
	public function __construct(
		private readonly ?Options $options = null,
		private readonly ?ProviderRegistry $adapters = null,
		private readonly ?array $hosts = null,
	) {
	}

	/**
	 * Assert the URL is allowed by the policy.
	 *
	 * @throws HttpException
	 * @return void
	 */
	public function assertAllowed(string $url, string $context): void
	{
		$host = UrlGuard::normalizeHost(self::host($url));
		$decision = $this->decide($host, $url, $context);

		if ($decision === true) {
			return;
		}

		if ($decision === false) {
			throw new HttpException((string)Loc::getMessage(
				'HOST_NOT_ALLOWED',
				['#HOST#' => $host],
				class: static::class
			));
		}

		if ($context === self::CONTEXT_PROVIDER && self::isLocalProviderEndpoint($host)) {
			return;
		}

		UrlGuard::assertHostName($host);

		if ($context === self::CONTEXT_HTTP_PROBE && self::matches($host, $this->projectDomains())) {
			return;
		}

		$isAllowed = self::matches($host, $this->projectDomains())
			|| self::matches($host, $this->allowedHosts());

		if (!$isAllowed) {
			throw new HttpException((string)Loc::getMessage(
				'HOST_NOT_ALLOWED',
				['#HOST#' => $host],
				class: static::class
			));
		}

		UrlGuard::assertResolvedHost($host);
	}

	/**
	 * Check whether the URL may connect to a private address.
	 *
	 * Transport clients must disable their own private IP restrictions for
	 * such URLs, otherwise the decision cannot take effect.
	 *
	 * @return bool
	 */
	public function allowsPrivate(string $url, string $context): bool
	{
		$host = UrlGuard::normalizeHost(self::host($url));

		if ($this->decide($host, $url, $context) === false) {
			return false;
		}

		if ($context === self::CONTEXT_PROVIDER && self::isLocalProviderEndpoint($host)) {
			return true;
		}

		if ($context === self::CONTEXT_HTTP_PROBE && self::matches($host, $this->projectDomains())) {
			return true;
		}

		return $this->decide($host, $url, $context) === true;
	}

	/**
	 * Assert the address used by the established connection is public.
	 *
	 * @throws HttpException
	 * @return void
	 */
	public function assertPublicPeer(string $url, string $context, string $ip): void
	{
		$host = UrlGuard::normalizeHost(self::host($url));

		if ($this->decide($host, $url, $context) === true) {
			return;
		}

		if ($context === self::CONTEXT_PROVIDER && self::isLocalProviderEndpoint($host)) {
			return;
		}

		if ($context === self::CONTEXT_HTTP_PROBE && self::matches($host, $this->projectDomains())) {
			return;
		}

		UrlGuard::assertPublicIp($ip);
	}

	/**
	 * Check the host is an explicitly allowed local provider endpoint.
	 *
	 * Hostnames are limited to the Docker/loopback aliases. IP literals are
	 * accepted only for loopback and private ranges, so link-local metadata
	 * addresses and public IPs stay blocked.
	 */
	private static function isLocalProviderEndpoint(string $host): bool
	{
		if (in_array($host, ['localhost', 'host.docker.internal'], true)) {
			return true;
		}

		if (filter_var($host, FILTER_VALIDATE_IP) === false) {
			return false;
		}

		if ($host === '::1' || str_starts_with($host, '127.')) {
			return true;
		}

		$isPrivate = filter_var(
			$host,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_NO_PRIV_RANGE
		) === false;
		$isReserved = filter_var(
			$host,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_NO_RES_RANGE
		) === false;

		return $isPrivate && !$isReserved;
	}

	/**
	 * Check a host against allowlist patterns.
	 *
	 * @param list<string> $patterns
	 * @return bool
	 */
	public static function matches(string $host, array $patterns): bool
	{
		$host = UrlGuard::normalizeHost($host);

		foreach ($patterns as $pattern) {
			$pattern = UrlGuard::normalizeHost($pattern);

			if ($pattern === '') {
				continue;
			}

			if (str_starts_with($pattern, '*.')) {
				$pattern = substr($pattern, 2);
			}

			if ($pattern === '') {
				continue;
			}

			if ($host === $pattern || str_ends_with($host, '.' . $pattern)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Dispatch the extension event.
	 *
	 * @return bool|null True to allow, false to deny, null for the default policy
	 */
	private function decide(string $host, string $url, string $context): ?bool
	{
		$key = $context . '|' . $url;

		if (array_key_exists($key, $this->decisions)) {
			return $this->decisions[$key];
		}

		if (!class_exists(EventManager::class)) {
			return $this->decisions[$key] = null;
		}

		$moduleId = defined('WD_AI') ? (string)WD_AI : basename(dirname(__DIR__, 2));
		$event = new Event($moduleId, self::EVENT, [
			'context' => $context,
			'host' => $host,
			'url' => $url,
		]);
		EventManager::getInstance()->send($event);
		$decision = null;

		foreach ($event->getResults() as $result) {
			$allowed = $result->getParameters()['allowed'] ?? null;

			if ($allowed === false) {
				return false;
			}

			if ($allowed === true) {
				$decision = true;
			}
		}

		return $this->decisions[$key] = $decision;
	}

	/**
	 * Build the effective allowlist.
	 *
	 * @return list<string>
	 */
	private function allowedHosts(): array
	{
		if ($this->allowedHosts !== null) {
			return $this->allowedHosts;
		}

		if ($this->hosts !== null) {
			$hosts = $this->hosts;
		} else {
			$options = $this->options ?? new Options();
			$value = $options->getGlobal(OptionRegistry::OUTBOUND_ALLOWED_HOSTS);
			$hosts = [];

			if (is_array($value)) {
				foreach ($value as $item) {
					if (is_string($item)) {
						$hosts[] = $item;
					}
				}
			}
		}

		foreach (BuiltInHosts::getPatterns() as $host) {
			$hosts[] = $host;
		}

		if ($this->adapters !== null) {
			foreach ($this->adapters->getAll() as $class) {
				$defaults = $class::getDefaults();
				$baseUrl = is_string($defaults['base_url'] ?? null) ? $defaults['base_url'] : '';
				$host = parse_url($baseUrl, PHP_URL_HOST);

				if (is_string($host) && $host !== '') {
					$hosts[] = UrlGuard::normalizeHost($host);
				}
			}
		}

		$result = [];

		foreach ($hosts as $host) {
			$host = UrlGuard::normalizeHost($host);

			if ($host !== '') {
				$result[$host] = $host;
			}
		}

		return $this->allowedHosts = array_values($result);
	}

	/**
	 * Get domains of the current project.
	 *
	 * @return list<string>
	 */
	private function projectDomains(): array
	{
		return $this->projectDomains ??= Site::getDomains();
	}

	/**
	 * Extract the host from a URL.
	 *
	 * @param string $url
	 * @return string
	 */
	private static function host(string $url): string
	{
		$host = parse_url($url, PHP_URL_HOST);

		return is_string($host) ? $host : '';
	}
}
