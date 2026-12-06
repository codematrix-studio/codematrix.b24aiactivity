<?php

declare(strict_types=1);

namespace WD\AI\Api\Data;

use WD\AI\Bitrix\User;
use WD\AI\Container;
use WD\AI\Provider\Adapter\AbstractAdapter;
use WD\AI\Provider\Capabilities;
use WD\AI\Provider\Manager;
use WD\AI\Provider\Registry;

/**
 * Builds the provider payload shared by `/integrations` and `/bootstrap`.
 */
final class ProviderData
{
	public function __construct(private readonly Container $container)
	{
	}

	/**
	 * @return array<string, mixed>
	 */
	public function build(): array
	{
		$manager = $this->container->providerManager();
		$registry = $this->container->providerRegistry();
		$capabilities = $this->container->capabilities();
		$defaultId = $manager->getDefaultId();
		$isAdmin = User::isAdmin();
		$instances = [];

		foreach ($manager->getInstances(!$isAdmin) as $item) {
			$instances[] = $this->describeInstance(
				$item,
				$registry,
				$manager,
				$capabilities,
				$defaultId,
				$isAdmin
			);
		}

		return [
			'adapters' => $registry->getCatalog(),
			'default' => $defaultId,
			'integrations' => $instances,
		];
	}

	/**
	 * @param array{id: string, settings: array<string, mixed>, sort: int, error: string|null} $item
	 * @return array<string, mixed>
	 */
	private function describeInstance(
		array $item,
		Registry $registry,
		Manager $manager,
		Capabilities $capabilities,
		string $defaultId,
		bool $isAdmin,
	): array {
		$settings = $item['settings'];
		$adapterId = is_string($settings['adapter'] ?? null) ? $settings['adapter'] : '';
		$class = $registry->get($adapterId);
		$title = is_string($settings['title'] ?? null) ? trim($settings['title']) : '';

		if ($title === '') {
			$title = $class === null ? $adapterId : $class::getTitle();
		}

		$result = [
			'adapter' => $adapterId,
			'base_url' => is_string($settings['base_url'] ?? null) ? $settings['base_url'] : '',
			'capabilities' => $capabilities->forSettings($settings, $item['id']),
			'context_window' => (int)($settings['context_window'] ?? 0),
			'error' => $item['error'],
			'extra_body' => is_array($settings['extra_body'] ?? null) ? $settings['extra_body'] : [],
			'has_key' => $manager->hasSecret($item['id']),
			'has_proxy_password' => $manager->hasProxyPassword($item['id']),
			'headers' => $this->describeHeaders($settings),
			'icon' => $this->resolveIcon($class, $settings),
			'id' => $item['id'],
			'is_default' => $item['id'] === $defaultId,
			'max_tokens' => (int)($settings['max_tokens'] ?? 0),
			'mode_message_role' => is_string($settings['mode_message_role'] ?? null)
				? $settings['mode_message_role']
				: 'user',
			'model' => is_string($settings['model'] ?? null) ? $settings['model'] : '',
			'proxy_enabled' => (bool)($settings['proxy_enabled'] ?? false),
			'proxy_host' => is_string($settings['proxy_host'] ?? null) ? $settings['proxy_host'] : '',
			'proxy_mode' => is_string($settings['proxy_mode'] ?? null)
				? $settings['proxy_mode']
				: 'global',
			'proxy_port' => (int)($settings['proxy_port'] ?? 8080),
			'proxy_type' => is_string($settings['proxy_type'] ?? null)
				? $settings['proxy_type']
				: 'http',
			'proxy_user' => is_string($settings['proxy_user'] ?? null) ? $settings['proxy_user'] : '',
			'requires_key' => $class !== null && $class::requiresKeyFor($settings),
			'retries' => (int)($settings['retries'] ?? 0),
			'sort' => (int)$item['sort'],
			'temperature' => (float)($settings['temperature'] ?? 0),
			'timeout' => (int)($settings['timeout'] ?? 0),
			'title' => $title,
		];

		if (!$isAdmin) {
			$result['base_url'] = '';
			$result['extra_body'] = [];
			$result['has_proxy_password'] = false;
			$result['headers'] = [];
			$result['proxy_enabled'] = false;
			$result['proxy_host'] = '';
			$result['proxy_mode'] = 'global';
			$result['proxy_port'] = 0;
			$result['proxy_type'] = 'http';
			$result['proxy_user'] = '';
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $settings
	 * @return list<array{name: string, has_value: bool}>
	 */
	private function describeHeaders(array $settings): array
	{
		$headers = is_array($settings['headers'] ?? null) ? $settings['headers'] : [];
		$result = [];

		foreach ($headers as $name => $value) {
			if (!is_string($name) || $name === '') {
				continue;
			}

			$result[] = [
				'has_value' => is_string($value) && $value !== '',
				'name' => $name,
			];
		}

		return $result;
	}

	/**
	 * @param class-string<AbstractAdapter>|null $class
	 * @param array<string, mixed> $settings
	 * @return string|null
	 */
	private function resolveIcon(?string $class, array $settings): ?string
	{
		$icon = $settings['icon'] ?? null;

		if (
			is_string($icon)
			&& preg_match('#^data:image/webp;base64,[A-Za-z0-9+/=]+$#', $icon) === 1
		) {
			return $icon;
		}

		return $class === null ? null : $class::getIcon();
	}
}
