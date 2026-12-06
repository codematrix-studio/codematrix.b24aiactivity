<?php

declare(strict_types=1);

namespace WD\AI\Http;

/**
 * Raw HTTP response of a fetched URL.
 */
final class Response
{
	public function __construct(
		public readonly string $url,
		public readonly string $finalUrl,
		public readonly int $status,
		public readonly string $contentType,
		public readonly string $charset,
		public readonly string $body,
		public readonly bool $truncated,
	) {
	}

	/**
	 * Get the media type without parameters.
	 *
	 * @return string
	 */
	public function mediaType(): string
	{
		$parts = explode(';', $this->contentType, 2);

		return strtolower(trim($parts[0]));
	}

	/**
	 * Get the file extension of the final URL.
	 *
	 * @return string
	 */
	public function extension(): string
	{
		$path = (string)parse_url($this->finalUrl, PHP_URL_PATH);

		return strtolower(pathinfo($path, PATHINFO_EXTENSION));
	}

	/**
	 * Get the response size in bytes.
	 *
	 * @return int
	 */
	public function size(): int
	{
		return strlen($this->body);
	}
}
