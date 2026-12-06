<?php

declare(strict_types=1);

namespace WD\AI\Command\Diag;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Bitrix\Site as SiteHelper;
use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\ReadCommand;
use WD\AI\Support\File;

#[ReadCommand(id: 'diag:system.info')]
final class SystemInfo extends AbstractCommand
{
	private const INI_KEYS = [
		'allow_url_fopen',
		'allow_url_include',
		'curl.cainfo',
		'date.timezone',
		'default_charset',
		'disable_functions',
		'display_errors',
		'error_log',
		'error_reporting',
		'log_errors',
		'max_execution_time',
		'max_file_uploads',
		'max_input_nesting_level',
		'max_input_time',
		'max_input_vars',
		'max_multipart_body_parts',
		'memory_limit',
		'opcache.enable',
		'opcache.max_accelerated_files',
		'opcache.memory_consumption',
		'opcache.revalidate_freq',
		'opcache.validate_timestamps',
		'open_basedir',
		'openssl.cafile',
		'output_buffering',
		'post_max_size',
		'realpath_cache_size',
		'realpath_cache_ttl',
		'session.cookie_httponly',
		'session.cookie_secure',
		'session.save_handler',
		'session.save_path',
		'session.use_strict_mode',
		'short_open_tag',
		'sys_temp_dir',
		'upload_max_filesize',
		'upload_tmp_dir',
	];

	public function getTitle(): string
	{
		return $this->loc('TITLE');
	}

	public function getDescription(): string
	{
		return $this->loc('DESCRIPTION');
	}

	public function getParameters(): array
	{
		return [
			'additionalProperties' => false,
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'system' => [
					'additionalProperties' => true,
					'type' => 'object',
				],
			],
			'type' => 'object',
		];
	}

	/**
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [
			$this->loc('HINT_QUOTA'),
			$this->loc('HINT_ROOT'),
			$this->loc('HINT_DOMAIN'),
			$this->loc('HINT_PHP'),
			$this->loc('HINT_SSL'),
		];
	}

	protected function doExecute(array $params): array
	{
		unset($params);

		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$documentRoot = File::documentRoot();
		$diskTotal = disk_total_space($documentRoot);
		$diskFree = disk_free_space($documentRoot);

		return [
			'system' => [
				'DISK_QUOTA' => $this->diskQuota($diskFree, $diskTotal),
				'DOCUMENT_ROOT' => $documentRoot,
				'DOMAIN' => $this->domainInfo(),
				'GID' => getmygid() === false ? null : getmygid(),
				'HOSTNAME' => gethostname() === false ? null : gethostname(),
				'IS_DEV' => SiteHelper::isDevelopment(),
				'MEMORY_LIMIT' => (string)ini_get('memory_limit'),
				'PHP' => [
					'EXTENSIONS' => $this->extensions(),
					'INI' => $this->ini(),
					'OPCACHE' => $this->opcache(),
				],
				'PHP_OS_FAMILY' => PHP_OS_FAMILY,
				'PHP_SAPI' => PHP_SAPI,
				'PHP_UNAME' => php_uname(),
				'PHP_VERSION' => PHP_VERSION,
				'SSL' => $this->ssl(),
				'TEMP_DIR' => sys_get_temp_dir(),
				'TIMEZONE' => date_default_timezone_get(),
				'UID' => getmyuid() === false ? null : getmyuid(),
			],
		];
	}

	/**
	 * Get the current domain registration details.
	 *
	 * @return array<string, mixed>
	 */
	private function domainInfo(): array
	{
		$domain = $this->currentDomain();

		if ($domain === '') {
			return [
				'DAYS_LEFT' => null,
				'ERROR' => $this->loc('ERROR_DOMAIN'),
				'EXPIRES' => null,
				'NAME' => null,
			];
		}

		$expiry = $this->domainExpiry($domain);

		return [
			'DAYS_LEFT' => $expiry['DAYS_LEFT'],
			'ERROR' => $expiry['ERROR'],
			'EXPIRES' => $expiry['EXPIRES'],
			'NAME' => $domain,
		];
	}

	/**
	 * Resolve the domain expiration date via WHOIS or RDAP.
	 *
	 * @param string $domain
	 * @return array{DAYS_LEFT: int|null, ERROR: string|null, EXPIRES: string|null}
	 */
	private function domainExpiry(string $domain): array
	{
		$tld = strtolower((string)strrchr($domain, '.'));
		$tld = ltrim($tld, '.');
		$whoisServer = $this->whoisServer($tld);
		$whoisFirst = in_array($tld, ['ru', 'su', 'xn--p1ai', 'рф'], true);
		$error = null;

		if ($whoisFirst && $whoisServer !== null) {
			$result = $this->whoisLookup($domain, $whoisServer);

			if ($result['EXPIRES'] !== null) {
				return $result;
			}

			$error = $result['ERROR'];
		}

		$result = $this->rdapLookup($domain);

		if ($result['EXPIRES'] !== null) {
			return $result;
		}

		$error ??= $result['ERROR'];

		if (!$whoisFirst && $whoisServer !== null) {
			$result = $this->whoisLookup($domain, $whoisServer);

			if ($result['EXPIRES'] !== null) {
				return $result;
			}

			$error ??= $result['ERROR'];
		}

		return [
			'DAYS_LEFT' => null,
			'ERROR' => $error ?? $this->loc('ERROR_DOMAIN_EXPIRY'),
			'EXPIRES' => null,
		];
	}

	/**
	 * @param string $tld
	 * @return string|null
	 */
	private function whoisServer(string $tld): ?string
	{
		return match ($tld) {
			'by' => 'whois.cctld.by',
			'com', 'net' => 'whois.verisign-grs.com',
			'kz' => 'whois.nic.kz',
			'org' => 'whois.pir.org',
			'ru', 'su', 'xn--p1ai', 'рф' => 'whois.tcinet.ru',
			'ua' => 'whois.ua',
			default => null,
		};
	}

	/**
	 * @param string $domain
	 * @param string $server
	 * @return array{DAYS_LEFT: int|null, ERROR: string|null, EXPIRES: string|null}
	 */
	private function whoisLookup(string $domain, string $server): array
	{
		$errorMessage = '';
		$errorNumber = 0;
		$errorText = '';
		$connected = false;
		$response = null;
		$socket = false;

		set_error_handler(
			static function (int $severity, string $message) use (&$errorMessage): bool {
				if ($severity > 0) {
					$errorMessage = $message;
				}

				return true;
			}
		);

		try {
			$socket = stream_socket_client(
				'tcp://' . $server . ':43',
				$errorNumber,
				$errorText,
				5
			);

			if (is_resource($socket)) {
				$connected = true;
				fwrite($socket, $domain . "\r\n");
				stream_set_timeout($socket, 5);
				$response = stream_get_contents($socket);
			}
		} finally {
			restore_error_handler();

			if (is_resource($socket)) {
				fclose($socket);
			}
		}

		if (!$connected || !is_string($response)) {
			$error = $errorMessage !== '' ? $errorMessage : $errorText;

			return [
				'DAYS_LEFT' => null,
				'ERROR' => $error !== ''
					? $error
					: $this->loc('ERROR_DOMAIN_CONNECT') . ' (' . $server . ')',
				'EXPIRES' => null,
			];
		}

		$pattern = '/(?:paid-till|free-date|registry expiry date|expiration date|'
			. 'expiry date|expires?|expired)\s*:\s*([^\r\n]+)/i';

		if (preg_match($pattern, $response, $matches) !== 1) {
			return [
				'DAYS_LEFT' => null,
				'ERROR' => $this->loc('ERROR_DOMAIN_EXPIRY'),
				'EXPIRES' => null,
			];
		}

		return $this->expiryResult(trim($matches[1]));
	}

	/**
	 * Resolve the expiration date via RDAP.
	 *
	 * @param string $domain
	 * @return array{DAYS_LEFT: int|null, ERROR: string|null, EXPIRES: string|null}
	 */
	private function rdapLookup(string $domain): array
	{
		$response = $this->httpGet('https://rdap.org/domain/' . rawurlencode($domain));

		if ($response['body'] === null) {
			return [
				'DAYS_LEFT' => null,
				'ERROR' => $response['error'],
				'EXPIRES' => null,
			];
		}

		$data = json_decode($response['body'], true);

		if (!is_array($data)) {
			return [
				'DAYS_LEFT' => null,
				'ERROR' => $this->loc('ERROR_DOMAIN_EXPIRY'),
				'EXPIRES' => null,
			];
		}

		$events = is_array($data['events'] ?? null) ? $data['events'] : [];

		foreach ($events as $event) {
			if (!is_array($event) || ($event['eventAction'] ?? '') !== 'expiration') {
				continue;
			}

			$date = trim((string)($event['eventDate'] ?? ''));

			if ($date !== '') {
				return $this->expiryResult($date);
			}
		}

		return [
			'DAYS_LEFT' => null,
			'ERROR' => $this->loc('ERROR_DOMAIN_EXPIRY'),
			'EXPIRES' => null,
		];
	}

	/**
	 * @param string $value
	 * @return array{DAYS_LEFT: int|null, ERROR: string|null, EXPIRES: string|null}
	 */
	private function expiryResult(string $value): array
	{
		$timestamp = strtotime($value);

		if ($timestamp === false) {
			return [
				'DAYS_LEFT' => null,
				'ERROR' => $this->loc('ERROR_DOMAIN_EXPIRY'),
				'EXPIRES' => null,
			];
		}

		return [
			'DAYS_LEFT' => (int)floor(($timestamp - time()) / 86400),
			'ERROR' => null,
			'EXPIRES' => BxDateTime::createFromTimestamp($timestamp)->toString(),
		];
	}

	/**
	 * @param string $url
	 * @return array{body: string|null, error: string|null}
	 */
	private function httpGet(string $url): array
	{
		if (!function_exists('curl_init')) {
			return [
				'body' => null,
				'error' => $this->loc('ERROR_DOMAIN_HTTP'),
			];
		}

		$curl = curl_init($url);

		if ($curl === false) {
			return [
				'body' => null,
				'error' => $this->loc('ERROR_DOMAIN_HTTP'),
			];
		}

		curl_setopt_array($curl, [
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS => 3,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 5,
			CURLOPT_USERAGENT => 'webdebug.ai diagnostics',
		]);
		$body = curl_exec($curl);
		$error = curl_error($curl);
		curl_close($curl);

		return [
			'body' => is_string($body) ? $body : null,
			'error' => is_string($body)
				? null
				: ($error !== '' ? $error : $this->loc('ERROR_DOMAIN_HTTP')),
		];
	}

	/**
	 * Check the HTTPS certificate of the current site.
	 *
	 * @return array<string, mixed>
	 */
	private function ssl(): array
	{
		$domain = $this->currentDomain();

		if ($domain === '') {
			return [
				'DOMAIN' => null,
				'ERROR' => $this->loc('ERROR_SSL_DOMAIN'),
				'VALID' => false,
			];
		}

		if (!function_exists('openssl_x509_parse')) {
			return [
				'DOMAIN' => $domain,
				'ERROR' => $this->loc('ERROR_SSL_OPENSSL'),
				'VALID' => false,
			];
		}

		$verified = $this->fetchCertificate($domain, true);
		$certificate = $verified['certificate'];

		if ($certificate === null) {
			$unverified = $this->fetchCertificate($domain, false);
			$certificate = $unverified['certificate'];
		}

		$parsed = $certificate === null
			? false
			: openssl_x509_parse($certificate);
		$validTo = is_array($parsed)
			? (int)($parsed['validTo_time_t'] ?? 0)
			: 0;
		$daysLeft = $validTo > 0
			? (int)floor(($validTo - time()) / 86400)
			: null;

		return [
			'DAYS_LEFT' => $daysLeft,
			'DOMAIN' => $domain,
			'ERROR' => $verified['error'],
			'ISSUER' => $this->certificateName($parsed, 'issuer'),
			'SUBJECT' => $this->certificateName($parsed, 'subject'),
			'VALID' => $verified['certificate'] !== null
				&& $validTo > time(),
			'VALID_FROM' => $this->certificateDate($parsed, 'validFrom_time_t'),
			'VALID_TO' => $this->certificateDate($parsed, 'validTo_time_t'),
		];
	}

	/**
	 * Open a TLS connection and return the peer certificate.
	 *
	 * @param string $domain
	 * @param bool $verify
	 * @return array{certificate: mixed, error: string|null}
	 */
	private function fetchCertificate(string $domain, bool $verify): array
	{
		$context = stream_context_create([
			'ssl' => [
				'allow_self_signed' => false,
				'capture_peer_cert' => true,
				'peer_name' => $domain,
				'SNI_enabled' => true,
				'verify_peer' => $verify,
				'verify_peer_name' => $verify,
			],
		]);
		$errorMessage = '';
		$errorNumber = 0;
		$errorText = '';
		$socket = false;

		set_error_handler(
			static function (int $severity, string $message) use (&$errorMessage): bool {
				if ($severity > 0) {
					$errorMessage = $message;
				}

				return true;
			}
		);

		try {
			$socket = stream_socket_client(
				'ssl://' . $domain . ':443',
				$errorNumber,
				$errorText,
				5,
				STREAM_CLIENT_CONNECT,
				$context
			);
		} finally {
			restore_error_handler();
		}

		if (!is_resource($socket)) {
			$error = $errorMessage !== '' ? $errorMessage : $errorText;

			return [
				'certificate' => null,
				'error' => $error !== ''
					? $error
					: $this->loc('ERROR_SSL_CONNECT') . ' (' . $errorNumber . ')',
			];
		}

		$params = stream_context_get_params($socket);
		fclose($socket);
		$certificate = $params['options']['ssl']['peer_certificate'] ?? null;

		return [
			'certificate' => $certificate,
			'error' => $certificate === null
				? $this->loc('ERROR_SSL_CERTIFICATE')
				: null,
		];
	}

	/**
	 * @param mixed $parsed
	 * @param string $field
	 * @return string|null
	 */
	private function certificateName(mixed $parsed, string $field): ?string
	{
		if (!is_array($parsed)) {
			return null;
		}

		$values = is_array($parsed[$field] ?? null) ? $parsed[$field] : [];

		foreach (['CN', 'O'] as $key) {
			$value = trim((string)($values[$key] ?? ''));

			if ($value !== '') {
				return $value;
			}
		}

		return null;
	}

	/**
	 * @param mixed $parsed
	 * @param string $field
	 * @return string|null
	 */
	private function certificateDate(mixed $parsed, string $field): ?string
	{
		if (!is_array($parsed)) {
			return null;
		}

		$timestamp = (int)($parsed[$field] ?? 0);

		return $timestamp > 0
			? BxDateTime::createFromTimestamp($timestamp)->toString()
			: null;
	}

	/**
	 * Resolve the domain of the current site.
	 *
	 * @return string
	 */
	private function currentDomain(): string
	{
		$site = defined('SITE_ID')
			? SiteHelper::getById((string)constant('SITE_ID'))
			: null;
		$site ??= SiteHelper::getDefaultSite();

		return $site === null ? '' : SiteHelper::getDomain($site);
	}

	/**
	 * @return list<string>
	 */
	private function extensions(): array
	{
		$extensions = get_loaded_extensions();
		sort($extensions);

		return $extensions;
	}

	/**
	 * @return array<string, string|null>
	 */
	private function ini(): array
	{
		$result = [];

		foreach (self::INI_KEYS as $key) {
			$value = ini_get($key);
			$result[$key] = $value === false ? null : $value;
		}

		return $result;
	}

	/**
	 * @return array<string, int|bool>
	 */
	private function opcache(): array
	{
		if (!function_exists('opcache_get_status')) {
			return ['ENABLED' => false];
		}

		$status = opcache_get_status(false);

		if (!is_array($status)) {
			return ['ENABLED' => false];
		}

		$memory = is_array($status['memory_usage'] ?? null) ? $status['memory_usage'] : [];
		$statistics = is_array($status['opcache_statistics'] ?? null)
			? $status['opcache_statistics']
			: [];

		return [
			'CACHED_SCRIPTS' => (int)($statistics['num_cached_scripts'] ?? 0),
			'ENABLED' => ($status['opcache_enabled'] ?? false) === true,
			'HITS' => (int)($statistics['hits'] ?? 0),
			'MEMORY_FREE' => (int)($memory['free_memory'] ?? 0),
			'MEMORY_USED' => (int)($memory['used_memory'] ?? 0),
			'MEMORY_WASTED' => (int)($memory['wasted_memory'] ?? 0),
			'MISSES' => (int)($statistics['misses'] ?? 0),
		];
	}

	private function diskQuota(float|false $free, float|false $total): ?string
	{
		if ($free === false || $total === false) {
			return null;
		}

		return sprintf(
			'%.1fGb/%.1fGb',
			$free / 1073741824,
			$total / 1073741824
		);
	}
}
