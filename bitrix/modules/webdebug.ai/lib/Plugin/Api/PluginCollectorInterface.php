<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api;

/**
 * Plugin collection passed to OnCollectPlugins handlers.
 */
interface PluginCollectorInterface
{
	/**
	 * Add a plugin to the collection.
	 * @return void
	 */
	public function add(PluginInterface $plugin): void;
}
