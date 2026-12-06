<?php

declare(strict_types=1);

namespace WD\AI\Provider;

use Bitrix\Main\Web\HttpClient as BxHttpClient;

/**
 * HTTP/HTTPS/SOCKS5 proxy applied to outbound requests.
 */
final class ProxyConfig
{
	public function __construct(
		private readonly bool $enabled,
		private readonly string $type,
		private readonly string $host,
		private readonly int $port,
		private readonly string $user,
		private readonly string $password,
	) {
	}

	/**
	 * Build a proxy config from normalized settings.
	 *
	 * @param array<string, mixed> $settings
	 * @return self
	 */
	public static function fromSettings(array $settings, string $password): self
	{
		$type = is_string($settings['proxy_type'] ?? null)
			? $settings['proxy_type']
			: 'http';

		return new self(
			(bool)($settings['proxy_enabled'] ?? false),
			in_array($type, ['http', 'https', 'socks5'], true) ? $type : 'http',
			is_string($settings['proxy_host'] ?? null) ? $settings['proxy_host'] : '',
			(int)($settings['proxy_port'] ?? 8080),
			is_string($settings['proxy_user'] ?? null) ? $settings['proxy_user'] : '',
			$password,
		);
	}

	/**
	 * Create an HTTP client with this proxy applied.
	 *
	 * @param array<string, mixed> $options
	 * @return BxHttpClient
	 */
	public function createClient(array $options = []): BxHttpClient
	{
		$http = new BxHttpClient($options + $this->httpOptions());
		$this->apply($http);

		return $http;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function httpOptions(): array
	{
		if (!$this->enabled || $this->host === '') {
			return [];
		}

		return in_array($this->type, ['https', 'socks5'], true)
			? ['useCurl' => true]
			: [];
	}

	private function apply(BxHttpClient $http): void
	{
		if (!$this->enabled || $this->host === '') {
			return;
		}

		if ($this->type === 'http') {
			$http->setProxy($this->host, $this->port, $this->user, $this->password);

			return;
		}

		$auth = $this->user === ''
			? ''
			: rawurlencode($this->user) . ':' . rawurlencode($this->password) . '@';
		$scheme = $this->type === 'socks5' ? 'socks5h' : 'https';

		$http->setProxy("{$scheme}://{$auth}{$this->host}", $this->port);
	}
}
