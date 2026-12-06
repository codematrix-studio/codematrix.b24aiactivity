<?php

declare(strict_types=1);

namespace WD\AI\Provider;

use InvalidArgumentException;

use WD\AI\Provider\Adapter\AbstractAdapter;

/**
 * Resolves effective capabilities of a provider instance.
 *
 * Precedence: configured capabilities of a configurable adapter, then model
 * metadata, then adapter defaults.
 */
final class Capabilities
{
	public function __construct(
		private readonly Manager $manager,
		private readonly Registry $registry,
		private readonly ModelCatalog $catalog,
	) {
	}

	/**
	 * Get capabilities of an instance. Empty ID means the default instance.
	 *
	 * @return list<string>
	 */
	public function forInstance(string $instanceId = ''): array
	{
		$instanceId = $instanceId !== '' ? $instanceId : $this->manager->getDefaultId();

		if ($instanceId === '') {
			return [];
		}

		try {
			$settings = $this->manager->getInstance($instanceId);
		} catch (InvalidArgumentException) {
			return [];
		}

		if ($settings === null) {
			return [];
		}

		return $this->forSettings($settings, $instanceId);
	}

	/**
	 * Get capabilities of normalized instance settings.
	 *
	 * @param array<string, mixed> $settings
	 * @return list<string>
	 */
	public function forSettings(array $settings, string $instanceId = ''): array
	{
		$adapterId = (string)($settings['adapter'] ?? '');
		$class = $this->registry->get($adapterId);

		if ($class === null) {
			return [];
		}

		$configured = null;

		if ($class::isCapabilitiesConfigurable() && is_array($settings['capabilities'] ?? null)) {
			$configured = array_values(array_filter($settings['capabilities'], 'is_string'));
		}

		$model = $configured === null
			? $this->catalog->capabilities(
				$adapterId,
				(string)($settings['model'] ?? ''),
				$instanceId
			)
			: null;

		return self::merge($configured, $model, $class::getCapabilities());
	}

	/**
	 * Resolve the effective capability list.
	 *
	 * @param list<string>|null $configured
	 * @param list<string>|null $model
	 * @param list<string> $adapter
	 * @return list<string>
	 */
	public static function merge(?array $configured, ?array $model, array $adapter): array
	{
		$capabilities = $configured ?? $model ?? $adapter;

		return array_values(array_unique(array_filter($capabilities, 'is_string')));
	}

	/**
	 * Check the instance supports a capability.
	 * @return bool
	 */
	public function supports(string $capability, string $instanceId = ''): bool
	{
		return in_array($capability, $this->forInstance($instanceId), true);
	}

	/**
	 * Get the default instance ID.
	 * @return string
	 */
	public function getDefaultId(): string
	{
		return $this->manager->getDefaultId();
	}

	/**
	 * Get the model of an instance. Empty ID means the default instance.
	 * @return string
	 */
	public function getModel(string $instanceId = ''): string
	{
		$instanceId = $instanceId !== '' ? $instanceId : $this->manager->getDefaultId();

		if ($instanceId === '') {
			return '';
		}

		try {
			$settings = $this->manager->getInstance($instanceId);
		} catch (InvalidArgumentException) {
			return '';
		}

		return is_string($settings['model'] ?? null) ? $settings['model'] : '';
	}

	/**
	 * Check the instance supports native tools.
	 * @return bool
	 */
	public function supportsTools(string $instanceId = ''): bool
	{
		return $this->supports(AbstractAdapter::CAPABILITY_TOOLS, $instanceId);
	}

	/**
	 * Check the instance supports vision.
	 * @return bool
	 */
	public function supportsVision(string $instanceId = ''): bool
	{
		return $this->supports(AbstractAdapter::CAPABILITY_VISION, $instanceId);
	}

	/**
	 * Check the instance supports reasoning content.
	 * @return bool
	 */
	public function supportsReasoning(string $instanceId = ''): bool
	{
		return $this->supports(AbstractAdapter::CAPABILITY_REASONING, $instanceId);
	}

	/**
	 * Check the instance supports structured output.
	 * @return bool
	 */
	public function supportsStructuredOutput(string $instanceId = ''): bool
	{
		return $this->supports(AbstractAdapter::CAPABILITY_STRUCTURED_OUTPUT, $instanceId);
	}
}
