<?php

declare(strict_types=1);

namespace WD\AI\Http;

use Bitrix\Main\Web\HttpClient as BxHttpClient;
use Bitrix\Main\Web\Uri as BxUri;

use WD\AI\Http\Exception\HttpException;
use WD\AI\Localization\Loc;
use WD\AI\Provider\Proxy;

/**
 * Fetches external content over HTTP.
 *
 * The body is capped to avoid downloading large files. Redirects are followed
 * manually so every hop passes the same host validation.
 */
final class Client
{
	private const MAX_BYTES = 10 * 1024 * 1024;

	private const MAX_REDIRECTS = 10;

	private const ACCEPT = 'text/html,application/xhtml+xml,application/xml,text/xml,'
		. 'application/json,text/plain,text/csv;q=0.9,*/*;q=0.1';

	public function __construct(
		private readonly UrlPolicy $policy = new UrlPolicy(),
	) {
	}

	/**
	 * Fetch a URL.
	 *
	 * @throws HttpException
	 * @return Response
	 */
	public function fetch(string $url, int $timeout): Response
	{
		$url = trim($url);
		$current = $url;
		$proxy = new Proxy();

		for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
			$this->validateUrl($current);

			$http = $this->request($proxy, $current, $timeout);
			$status = (int)$http->getStatus();

			if ($status < 300 || $status >= 400) {
				break;
			}

			$location = $http->getHeaders()->get('Location');
			$location = is_string($location) ? $location : '';

			if ($location === '') {
				break;
			}

			if ($hop >= self::MAX_REDIRECTS) {
				throw new HttpException((string)Loc::getMessage('REDIRECT_LIMIT', class: static::class));
			}

			$current = (string)(new BxUri($location))->resolveRelativeUri(new BxUri($current));
		}

		$body = (string)$http->getResult();

		return new Response(
			$url,
			$current,
			$status,
			(string)$http->getContentType(),
			(string)$http->getCharset(),
			$body,
			strlen($body) >= self::MAX_BYTES,
		);
	}

	/**
	 * Perform a single request without following redirects.
	 *
	 * @throws HttpException
	 * @return BxHttpClient
	 */
	private function request(Proxy $proxy, string $url, int $timeout): BxHttpClient
	{
		$http = $proxy->createClient([
			'bodyLengthMax' => self::MAX_BYTES,
			'privateIp' => $this->policy->allowsPrivate($url, UrlPolicy::CONTEXT_HTTP_TEXT),
			'redirect' => false,
			'socketTimeout' => $timeout,
			'streamTimeout' => $timeout,
		]);

		$http->setHeader('Accept', self::ACCEPT);
		$http->setHeader('User-Agent', 'Webdebug AI http:text');

		$http->get($url);

		$errors = $http->getError();

		if ($errors !== []) {
			throw new HttpException((string)Loc::getMessage(
				'DOWNLOAD_FAILED',
				['#ERRORS#' => implode('; ', array_values($errors))],
				class: static::class
			));
		}

		if ((int)$http->getStatus() === 0) {
			throw new HttpException((string)Loc::getMessage('NO_STATUS', class: static::class));
		}

		// Re-check the address the client actually resolved: it can differ
		// from the one validated before the request (DNS rebinding).
		$peer = $http->getPeerAddress();

		if (!is_string($peer) || $peer === '') {
			throw new HttpException((string)Loc::getMessage('PEER_UNVERIFIED', class: static::class));
		}

		$this->policy->assertPublicPeer($url, UrlPolicy::CONTEXT_HTTP_TEXT, $peer);

		return $http;
	}

	/**
	 * Validate the URL before the request.
	 *
	 * @throws HttpException
	 * @return void
	 */
	private function validateUrl(string $url): void
	{
		if ($url === '') {
			throw new HttpException((string)Loc::getMessage('URL_REQUIRED', class: static::class));
		}

		if (preg_match('/[\x00-\x20\x7F]/', $url) === 1) {
			throw new HttpException((string)Loc::getMessage('URL_INVALID_CHARS', class: static::class));
		}

		$parts = parse_url($url);

		if (!is_array($parts)) {
			throw new HttpException((string)Loc::getMessage('URL_INVALID_FORMAT', class: static::class));
		}

		$scheme = strtolower((string)($parts['scheme'] ?? ''));

		if (!in_array($scheme, ['http', 'https'], true)) {
			throw new HttpException((string)Loc::getMessage('SCHEME_NOT_ALLOWED', class: static::class));
		}

		$host = (string)($parts['host'] ?? '');

		if ($host === '') {
			throw new HttpException((string)Loc::getMessage('HOST_REQUIRED', class: static::class));
		}

		if (isset($parts['user']) || isset($parts['pass'])) {
			throw new HttpException((string)Loc::getMessage('USERINFO_NOT_ALLOWED', class: static::class));
		}

		$this->policy->assertAllowed($url, UrlPolicy::CONTEXT_HTTP_TEXT);
	}
}
