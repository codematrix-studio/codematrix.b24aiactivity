<?php

declare(strict_types=1);

namespace WD\AI\Command\Http;

use Bitrix\Main\Web\HttpClient as BxHttpClient;
use Bitrix\Main\Web\Uri as BxUri;

use WD\AI\Bitrix\Site;
use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Http\Exception\HttpException;
use WD\AI\Http\UrlPolicy;
use WD\AI\Provider\Proxy;

#[ReadCommand(id: 'http:probe')]
final class HttpProbe extends AbstractCommand
{
	private const MAX_REDIRECTS = 5;

	private const MAX_PATHS = 50;

	private const TIMEOUT = 20;

	private const TIMEOUT_DEFAULT = 5;

	private const SECURITY_HEADERS = [
		'content-security-policy',
		'permissions-policy',
		'referrer-policy',
		'server',
		'strict-transport-security',
		'x-content-type-options',
		'x-frame-options',
		'x-powered-by',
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
			'properties' => [
				'paths' => [
					'description' => $this->loc('PARAM_PATHS'),
					'items' => ['minLength' => 1, 'type' => 'string'],
					'maxItems' => self::MAX_PATHS,
					'minItems' => 1,
					'type' => 'array',
				],
				'site_id' => [
					'description' => $this->loc('PARAM_SITE_ID'),
					'type' => 'string',
				],
				'method' => [
					'default' => 'head',
					'description' => $this->loc('PARAM_METHOD'),
					'enum' => ['head', 'get'],
					'type' => 'string',
				],
				'timeout' => [
					'default' => self::TIMEOUT_DEFAULT,
					'description' => $this->loc('PARAM_TIMEOUT'),
					'maximum' => self::TIMEOUT,
					'minimum' => 1,
					'type' => 'integer',
				],
			],
			'required' => ['paths'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'additionalProperties' => true,
						'type' => 'object',
					],
					'type' => 'array',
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
			$this->loc('HINT_OWN_DOMAIN'),
			$this->loc('HINT_HEAD'),
			$this->loc('HINT_GIT'),
			$this->loc('HINT_NOT_PROOF'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'paths' => [
				'/.git/config',
				'/.env',
				'/bitrix/backup/',
				'/bitrix/license_key.php',
				'/bitrix/modules/main/include.php',
				'/upload/',
			],
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$paths = $params['paths'] ?? null;

		if (!is_array($paths) || $paths === []) {
			throw new CommandException($this->loc('ERROR_PATHS'));
		}

		$siteId = trim((string)($params['site_id'] ?? ''));
		$site = $siteId === '' ? Site::getDefaultSite() : Site::getById($siteId);

		if ($site === null) {
			throw new CommandException($this->loc('ERROR_SITE'));
		}

		$domain = Site::getDomain($site);

		if ($domain === '') {
			throw new CommandException($this->loc('ERROR_DOMAIN'));
		}

		$scheme = $this->scheme();
		$method = (string)($params['method'] ?? 'head');
		$timeout = max(1, min((int)($params['timeout'] ?? self::TIMEOUT_DEFAULT), self::TIMEOUT));
		$items = [];

		foreach (array_slice($paths, 0, self::MAX_PATHS) as $path) {
			$path = trim((string)$path);

			if ($path === '' || $path[0] !== '/' || str_contains($path, '..')) {
				$items[] = [
					'ERROR' => $this->loc('ERROR_PATH'),
					'PATH' => $path,
					'URL' => '',
				];

				continue;
			}

			$items[] = $this->probe($scheme . '://' . $domain . $path, $path, $method, $timeout);
		}

		return ['items' => $items];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function probe(string $url, string $path, string $method, int $timeout): array
	{
		$policy = new UrlPolicy();
		$proxy = new Proxy();
		$current = $url;
		$redirects = [];

		try {
			for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
				$this->assertOwnDomain($current, $policy);
				$http = $this->request($policy, $proxy, $current, $method, $timeout);
				$status = (int)$http->getStatus();

				if ($status < 300 || $status >= 400) {
					break;
				}

				$location = $http->getHeaders()->get('Location');
				$location = is_array($location) ? (string)reset($location) : (string)$location;

				if ($location === '' || $hop >= self::MAX_REDIRECTS) {
					break;
				}

				$current = (string)(new BxUri($location))->resolveRelativeUri(new BxUri($current));
				$redirects[] = $current;
			}

			$headers = $this->headers($http);

			return [
				'CONTENT_TYPE' => (string)$http->getContentType(),
				'FINAL_URL' => $current,
				'HEADERS' => $headers,
				'LENGTH' => (int)($headers['content-length'] ?? 0),
				'OK' => $status >= 200 && $status < 400,
				'PATH' => $path,
				'REDIRECTS' => $redirects,
				'STATUS' => $status,
				'URL' => $url,
			];
		} catch (HttpException | \RuntimeException $exception) {
			return [
				'ERROR' => $exception->getMessage(),
				'PATH' => $path,
				'STATUS' => null,
				'URL' => $url,
			];
		}
	}

	/**
	 * @throws HttpException
	 */
	private function assertOwnDomain(string $url, UrlPolicy $policy): void
	{
		$host = (string)(parse_url($url, PHP_URL_HOST) ?? '');

		if (!UrlPolicy::matches($host, Site::getDomains())) {
			throw new HttpException($this->loc('ERROR_DOMAIN'));
		}

		$policy->assertAllowed($url, UrlPolicy::CONTEXT_HTTP_PROBE);
	}

	/**
	 * @throws HttpException
	 */
	private function request(
		UrlPolicy $policy,
		Proxy $proxy,
		string $url,
		string $method,
		int $timeout,
	): BxHttpClient {
		$http = $proxy->createClient([
			'privateIp' => $policy->allowsPrivate($url, UrlPolicy::CONTEXT_HTTP_PROBE),
			'redirect' => false,
			'socketTimeout' => $timeout,
			'streamTimeout' => $timeout,
		]);
		$http->shouldFetchBody(static fn(): bool => false);
		$http->setHeader('User-Agent', 'Webdebug AI http:probe');

		if ($method === 'get') {
			$http->get($url);
		} else {
			$http->head($url);
		}

		$errors = $http->getError();

		if ($errors !== []) {
			throw new HttpException(implode('; ', array_values($errors)));
		}

		if ((int)$http->getStatus() === 0) {
			throw new HttpException($this->loc('ERROR_STATUS'));
		}

		return $http;
	}

	/**
	 * @return array<string, string>
	 */
	private function headers(BxHttpClient $http): array
	{
		$result = [];

		foreach ($http->getHeaders()->toArray() as $name => $data) {
			$name = strtolower((string)$name);

			if (!in_array($name, self::SECURITY_HEADERS, true) && $name !== 'content-length') {
				continue;
			}

			$values = is_array($data) && is_array($data['values'] ?? null)
				? $data['values']
				: [];

			$result[$name] = implode(', ', array_map('strval', $values));
		}

		return $result;
	}

	private function scheme(): string
	{
		$https = strtolower((string)($_SERVER['HTTPS'] ?? ''));

		return $https === 'on' || (string)($_SERVER['SERVER_PORT'] ?? '') === '443'
			? 'https'
			: 'http';
	}
}
