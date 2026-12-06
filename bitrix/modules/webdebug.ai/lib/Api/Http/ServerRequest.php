<?php

declare(strict_types=1);

namespace WD\AI\Api\Http;

use WD\AI\Support\Json;

/**
 * Immutable representation of the current HTTP request.
 */
final class ServerRequest
{
	/** @var array<string, mixed> */
	private array $get = [];

	/** @var array<string, mixed> */
	private array $post = [];

	/** @var mixed */
	private mixed $data = null;

	private string $dataRaw = '';

	/** @var array<string, mixed> */
	private array $files = [];

	/** @var array<string, string> */
	private array $cookies = [];

	/** @var array<string, string> */
	private array $headers = [];

	private string $url = '';

	private string $method = '';

	private string $baseApiUrl = '';

	private string $realApiUrl = '';

	private function __construct()
	{
	}

	/**
	 * Build a request from PHP globals.
	 * @return self
	 */
	public static function fromGlobals(): self
	{
		$request = new self();

		$server = $_SERVER ?: [];

		$request->get = $_GET ?: [];
		$request->post = $_POST ?: [];
		$request->files = $_FILES ?: [];
		$request->cookies = $_COOKIE ?: [];
		$request->headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];

		$raw = file_get_contents('php://input');
		$request->dataRaw = is_string($raw) ? $raw : '';
		$request->data = $request->dataRaw !== '' ? Json::tryDecode($request->dataRaw) : null;

		if (isset($server['REQUEST_METHOD']) && is_string($server['REQUEST_METHOD'])) {
			$request->method = $server['REQUEST_METHOD'];
		}

		if (isset($server['REQUEST_URI']) && is_string($server['REQUEST_URI'])) {
			$request->url = self::prepareUrl($server['REQUEST_URI'], $server);
		}

		return $request;
	}

	/**
	 * Calculate the API-relative URL from the base API URL.
	 * @return self
	 */
	public function setApiBaseUrl(string $baseApiUrl): self
	{
		$this->baseApiUrl = $baseApiUrl;

		$path = parse_url($this->url, PHP_URL_PATH) ?: $this->url;
		$apiUrl = mb_substr($path, mb_strlen($baseApiUrl));
		if (mb_substr($apiUrl, 0, 1) !== '/') {
			$apiUrl = '/' . $apiUrl;
		}

		$this->realApiUrl = rtrim($apiUrl, '/');

		return $this;
	}

	/**
	 * Build an absolute URL when the server provides only a path.
	 *
	 * @param array<string, string|int|array<mixed>> $server
	 * @return string
	 */
	private static function prepareUrl(string $url, array $server): string
	{
		if (preg_match('#^https?://#i', $url) === 1) {
			return $url;
		}

		$host = $server['HTTP_HOST'] ?? '';
		if (!is_string($host) || $host === '') {
			return $url;
		}

		$isHttps = ($server['HTTPS'] ?? '') === 'on';
		$proto = $isHttps ? 'https' : 'http';

		return "{$proto}://{$host}{$url}";
	}

	/**
	 * Get the request URL.
	 * @return string
	 */
	public function getUrl(): string
	{
		return $this->url;
	}

	/**
	 * Get the HTTP method.
	 * @return string
	 */
	public function getMethod(): string
	{
		return $this->method;
	}

	/**
	 * Get the decoded JSON body.
	 * @return mixed
	 */
	public function getInputData(): mixed
	{
		return $this->data;
	}

	/**
	 * Get the raw JSON body.
	 * @return string
	 */
	public function getInputDataRaw(): string
	{
		return $this->dataRaw;
	}

	/**
	 * Get the query array.
	 * @return array<string, mixed>
	 */
	public function getQueryArray(): array
	{
		return $this->get;
	}

	/**
	 * Get the POST array.
	 * @return array<string, mixed>
	 */
	public function getPostArray(): array
	{
		return $this->post;
	}

	/**
	 * Get the uploaded files.
	 * @return array<string, mixed>
	 */
	public function getFiles(): array
	{
		return $this->files;
	}

	/**
	 * Get the cookies.
	 * @return array<string, string>
	 */
	public function getCookies(): array
	{
		return $this->cookies;
	}

	/**
	 * Get all request headers.
	 * @return array<string, string>
	 */
	public function getRequestHeaders(): array
	{
		return $this->headers;
	}

	/**
	 * Get a request header by name, case-insensitively.
	 * @return string|null
	 */
	public function getRequestHeader(string $header): ?string
	{
		if (isset($this->headers[$header])) {
			return $this->headers[$header];
		}

		$needle = strtolower($header);
		foreach ($this->headers as $name => $value) {
			if (strtolower($name) === $needle) {
				return $value;
			}
		}

		return null;
	}

	/**
	 * Get the configured API base URL.
	 * @return string
	 */
	public function getBaseApiUrl(): string
	{
		return $this->baseApiUrl;
	}

	/**
	 * Get the part of the URL after the API base URL.
	 * @return string
	 */
	public function getRealApiUrl(): string
	{
		return $this->realApiUrl;
	}
}
