<?php

declare(strict_types=1);

namespace WD\AI\Api\Routing;

use InvalidArgumentException;

/**
 * Declares a route on a route group method.
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class Route
{
	private const ALLOWED_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

	public readonly string $method;

	public readonly string $url;

	/**
	 * @throws InvalidArgumentException
	 */
	public function __construct(
		string $method,
		string $url,
		public readonly string $summary = '',
	) {
		$this->checkUrl($url);

		$this->method = $this->checkMethod($method);
		$this->url = $url;
	}

	/**
	 * Validate the relative route URL.
	 * @throws InvalidArgumentException
	 * @return void
	 */
	private function checkUrl(string $url): void
	{
		if ($url === '') {
			throw new InvalidArgumentException('Route: URL must not be empty.');
		}

		if (!str_starts_with($url, '/')) {
			throw new InvalidArgumentException('Route: URL must be a relative path starting with "/".');
		}

		if ($url === '/') {
			throw new InvalidArgumentException('Route: URL cannot handle the root path.');
		}
	}

	/**
	 * Normalize and validate the HTTP method.
	 * @throws InvalidArgumentException
	 * @return string
	 */
	private function checkMethod(string $method): string
	{
		$method = strtoupper($method);

		if (!in_array($method, self::ALLOWED_METHODS, true)) {
			throw new InvalidArgumentException("Route: Invalid HTTP method: {$method}.");
		}

		return $method;
	}
}
