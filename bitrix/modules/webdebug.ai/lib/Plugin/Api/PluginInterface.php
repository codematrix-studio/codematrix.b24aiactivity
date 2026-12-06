<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api;

/**
 * Public contract of a plugin.
 */
interface PluginInterface
{
	/**
	 * Stable plugin identifier.
	 * @return string
	 */
	public function getId(): string;

	/**
	 * Human readable plugin title.
	 * @return string
	 */
	public function getTitle(): string;

	/**
	 * Plugin version.
	 * @return string
	 */
	public function getVersion(): string;

	/**
	 * Required plugin API version.
	 * @return string
	 */
	public function getApiVersion(): string;

	/**
	 * Register plugin contributions.
	 * @return void
	 */
	public function register(PluginContext $context): void;
}
