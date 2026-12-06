<?php

declare(strict_types=1);

namespace WD\AI\Provider;

use InvalidArgumentException;
use Throwable;

use Bitrix\Main\NotSupportedException as BxNotSupportedException;
use Bitrix\Main\Security\Cipher;
use Bitrix\Main\Web\HttpClient as BxHttpClient;

use WD\AI\Setting\OptionRegistry;
use WD\AI\Setting\Options;

/**
 * Global HTTP/HTTPS/SOCKS5 proxy.
 *
 * Used for requests that are not bound to a configured integration, for
 * example `http:text`. Each integration has its own proxy settings.
 */
final class Proxy
{
	public const TYPE_HTTP = 'http';

	public const TYPE_HTTPS = 'https';

	public const TYPE_SOCKS5 = 'socks5';

	private const TYPES = [self::TYPE_HTTP, self::TYPE_HTTPS, self::TYPE_SOCKS5];

	private const CHECK_URL = 'https://api.ipify.org';

	private static ?Cipher $cipher = null;

	public function __construct(
		private readonly Options $options = new Options(),
	) {
	}

	/**
	 * Get safe proxy settings.
	 *
	 * @return array<string, mixed>
	 */
	public function get(): array
	{
		$password = $this->password();

		$type = (string)$this->options->getGlobal(OptionRegistry::PROXY_TYPE, self::TYPE_HTTP);

		return [
			'enabled' => (bool)$this->options->getGlobal(OptionRegistry::PROXY_ENABLED, false),
			'has_password' => $password !== '',
			'host' => (string)$this->options->getGlobal(OptionRegistry::PROXY_HOST, ''),
			'port' => (int)$this->options->getGlobal(OptionRegistry::PROXY_PORT, 8080),
			'type' => in_array($type, self::TYPES, true) ? $type : self::TYPE_HTTP,
			'user' => (string)$this->options->getGlobal(OptionRegistry::PROXY_USER, ''),
		];
	}

	/**
	 * Save proxy settings.
	 *
	 * An empty password keeps the current one; `clear_password` removes it.
	 *
	 * @param array<string, mixed> $data
	 * @throws InvalidArgumentException
	 * @throws BxNotSupportedException
	 * @return array<string, mixed>
	 */
	public function save(array $data): array
	{
		$settings = $this->normalize($data);

		$this->options->setGlobalMany([
			OptionRegistry::PROXY_ENABLED => $settings['enabled'],
			OptionRegistry::PROXY_TYPE => $settings['type'],
			OptionRegistry::PROXY_HOST => $settings['host'],
			OptionRegistry::PROXY_PORT => $settings['port'],
			OptionRegistry::PROXY_USER => $settings['user'],
		]);

		if ($settings['clear_password']) {
			$this->options->setGlobal(OptionRegistry::PROXY_PASSWORD, '');
		} elseif ($settings['password'] !== '') {
			$this->options->setGlobal(OptionRegistry::PROXY_PASSWORD, $this->encrypt($settings['password']));
		}

		return $this->get();
	}

	/**
	 * Check an outbound request through the given proxy settings.
	 *
	 * The password is optional: when omitted, the saved global proxy password
	 * is used. This allows checking unsaved form values without writing them.
	 *
	 * @param array<string, mixed> $data
	 * @throws InvalidArgumentException
	 * @return array{ok: bool, status?: int, error?: string}
	 */
	public function check(array $data, ?string $password = null): array
	{
		$settings = $this->normalize($data, true);
		$password = $settings['password'] !== ''
			? $settings['password']
			: ($password ?? $this->password());
		$config = new ProxyConfig(
			true,
			$settings['type'],
			$settings['host'],
			$settings['port'],
			$settings['user'],
			$password
		);

		$http = $config->createClient([
			'redirect' => false,
			'socketTimeout' => 5,
			'streamTimeout' => 5,
		]);
		$http->get(self::CHECK_URL);

		$errors = $http->getError();

		if ($errors !== []) {
			return [
				'error' => implode('; ', array_values($errors)),
				'ok' => false,
			];
		}

		$status = (int)$http->getStatus();

		return $status >= 200 && $status < 300
			? ['ok' => true, 'status' => $status]
			: ['error' => 'HTTP ' . $status, 'ok' => false, 'status' => $status];
	}

	/**
	 * Normalize and validate proxy form values.
	 *
	 * @param array<string, mixed> $data
	 * @throws InvalidArgumentException
	 * @return array{
	 *     enabled: bool,
	 *     type: string,
	 *     host: string,
	 *     port: int,
	 *     user: string,
	 *     password: string,
	 *     clear_password: bool
	 * }
	 */
	private function normalize(array $data, bool $requireHost = false): array
	{
		$enabled = (bool)($data['enabled'] ?? false);
		$type = is_string($data['type'] ?? null) ? $data['type'] : self::TYPE_HTTP;
		$host = is_string($data['host'] ?? null) ? trim($data['host']) : '';
		$port = (int)($data['port'] ?? 0);
		$user = is_string($data['user'] ?? null) ? trim($data['user']) : '';
		$password = is_string($data['password'] ?? null) ? (string)$data['password'] : '';
		$clearPassword = (bool)($data['clear_password'] ?? false);

		if (!in_array($type, self::TYPES, true)) {
			throw new InvalidArgumentException('Unknown proxy type.');
		}

		if ($host !== '' && preg_match('#^[^\s/\\\\]+$#', $host) !== 1) {
			throw new InvalidArgumentException('Proxy host must not contain spaces or a scheme.');
		}

		if ($requireHost && $host === '') {
			throw new InvalidArgumentException('Proxy host is required.');
		}

		if ($port < 1 || $port > 65535) {
			throw new InvalidArgumentException('Proxy port must be between 1 and 65535.');
		}

		return [
			'clear_password' => $clearPassword,
			'enabled' => $enabled,
			'host' => $host,
			'password' => $password,
			'port' => $port,
			'type' => $type,
			'user' => $user,
		];
	}

	/**
	 * Create an HTTP client with the global proxy applied.
	 *
	 * @param array<string, mixed> $options
	 * @return BxHttpClient
	 */
	public function createClient(array $options = []): BxHttpClient
	{
		return $this->createConfig()->createClient($options);
	}

	/**
	 * Build a proxy config from the global settings.
	 *
	 * @return ProxyConfig
	 */
	public function createConfig(): ProxyConfig
	{
		$settings = $this->get();

		return new ProxyConfig(
			(bool)$settings['enabled'],
			(string)$settings['type'],
			(string)$settings['host'],
			(int)$settings['port'],
			(string)$settings['user'],
			$this->password(),
		);
	}

	/**
	 * Read and decrypt the password.
	 *
	 * @return string
	 */
	private function password(): string
	{
		$value = (string)$this->options->getGlobal(OptionRegistry::PROXY_PASSWORD, '');

		if ($value === '') {
			return '';
		}

		$key = $this->readKey();

		if ($key === '') {
			return '';
		}

		try {
			$decoded = base64_decode($value, true);

			return $decoded === false
				? ''
				: (string)self::cipher()->decrypt($decoded, $key);
		} catch (Throwable) {
			return '';
		}
	}

	/**
	 * @throws BxNotSupportedException
	 * @return string
	 */
	private function encrypt(string $value): string
	{
		return base64_encode(self::cipher()->encrypt($value, CryptoKey::get()));
	}

	/**
	 * Check crypto availability and read the key.
	 *
	 * @return string
	 */
	private function readKey(): string
	{
		try {
			return CryptoKey::get();
		} catch (Throwable) {
			return '';
		}
	}

	private static function cipher(): Cipher
	{
		return self::$cipher ??= new Cipher();
	}
}
