<?php

declare(strict_types=1);

namespace WD\AI\Api;

use WD\AI\Bitrix\Option;

/**
 * API configuration read from module options.
 */
final class Config
{
	/** Default API base URL. Must match the Vite proxy setting. */
	public const API_BASE_URL = '/wd-ai/';

	/** @var string API base URL */
	public string $baseUrl = self::API_BASE_URL;

	/**
	 * Load API configuration from module options.
	 * @return self
	 */
	public static function load(): self
	{
		$baseUrl = Option::get('api_base_url', self::API_BASE_URL);
		if (!is_string($baseUrl) || $baseUrl === '') {
			$baseUrl = self::API_BASE_URL;
		}

		$config = new self();
		$config->baseUrl = $baseUrl;

		return $config;
	}

	/**
	 * Check that the current URL belongs to the API.
	 * @return bool
	 */
	public function checkUrl(string $currentUrl): bool
	{
		return str_starts_with($currentUrl, $this->baseUrl);
	}
}
