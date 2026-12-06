<?php

declare(strict_types=1);

namespace WD\AI\Provider;

use WD\AI\Plugin\Api\Provider\AbstractProvider;
use WD\AI\Plugin\PluginRegistry;

/**
 * Provider adapter registry.
 *
 * All adapters, including the built-in ones, are contributed by plugins.
 */
final class Registry
{
	/** @var array<string, class-string<AbstractProvider>>|null */
	private ?array $adapters = null;

	private readonly PluginRegistry $plugins;

	public function __construct(?PluginRegistry $plugins = null)
	{
		$this->plugins = $plugins ?? new PluginRegistry();
	}

	/**
	 * Get all adapters keyed by ID.
	 * @return array<string, class-string<AbstractProvider>>
	 */
	public function getAll(): array
	{
		if ($this->adapters === null) {
			$this->adapters = $this->plugins->getProviders();
			ksort($this->adapters);
		}

		return $this->adapters;
	}

	/**
	 * Get an adapter class by ID.
	 * @return class-string<AbstractProvider>|null
	 */
	public function get(string $id): ?string
	{
		return $this->getAll()[$id] ?? null;
	}

	/**
	 * Get adapter metadata for the API and the settings interface.
	 * @return list<array<string, mixed>>
	 */
	public function getCatalog(): array
	{
		$catalog = [];

		foreach ($this->getAll() as $id => $class) {
			$catalog[] = [
				'capabilities' => $class::getCapabilities(),
				'capabilities_configurable' => $class::isCapabilitiesConfigurable(),
				'config_schema' => $class::getConfigSchema(),
				'defaults' => $class::getDefaults(),
				'description' => $class::getDescription(),
				'icon' => $class::getIcon(),
				'id' => $id,
				'multi_instance' => $class::isMultiInstance(),
				'plugin_id' => $this->plugins->getProviderPluginId($id),
				'registration_url' => $class::getRegistrationUrl(),
				'title' => $class::getTitle(),
			];
		}

		return $catalog;
	}
}
