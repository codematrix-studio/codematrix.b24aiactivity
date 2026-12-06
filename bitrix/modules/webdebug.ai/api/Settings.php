<?php

declare(strict_types=1);

namespace WD\AI\Api\Routes;

use InvalidArgumentException;
use RuntimeException;

use WD\AI\Api\Data\SettingsData;
use WD\AI\Api\Http\Response;
use WD\AI\Api\Routing\Route;
use WD\AI\Api\Routing\RouteGroup;
use WD\AI\Bitrix\User;
use WD\AI\Setting\OptionRegistry;

/**
 * User and global options.
 */
final class Settings extends RouteGroup
{
	/**
	 * Get available options and current values.
	 * @return Response
	 */
	#[Route('GET', '/settings', summary: 'Get settings')]
	public function getSettings(): Response
	{
		return $this->router->respond200((new SettingsData($this->container))->build());
	}

	/**
	 * Build the system prompt of a new conversation without saving settings.
	 * @return Response
	 */
	#[Route('POST', '/settings/prompt-preview', summary: 'Preview system prompt')]
	public function previewPrompt(): Response
	{
		$userId = User::getId() ?? 0;

		if ($userId <= 0) {
			return $this->router->respond401('User is not authorized');
		}

		$payload = is_array($this->data) ? $this->data : [];
		$overrides = [];

		foreach ([OptionRegistry::SYSTEM_PROMPT, OptionRegistry::KNOWLEDGE_LEVEL] as $name) {
			if (array_key_exists($name, $payload)) {
				$overrides[$name] = (string)$payload[$name];
			}
		}

		try {
			$systemPrompt = $this->container->systemPrompt()->build(
				$userId,
				siteId: '',
				overrides: $overrides,
			);
		} catch (RuntimeException $error) {
			return $this->router->respond500('Failed to build system prompt', $error->getMessage());
		}

		return $this->router->respond200(['system_prompt' => $systemPrompt]);
	}

	/**
	 * Update one or several options.
	 * @return Response
	 */
	#[Route('PUT', '/settings', summary: 'Update settings')]
	public function updateSettings(): Response
	{
		$userId = User::getId() ?? 0;
		$isAdmin = User::isAdmin();
		$payload = is_array($this->data) ? $this->data : [];
		$values = is_array($payload['values'] ?? null) ? $payload['values'] : [];
		$plugins = $this->container->pluginRegistry();

		if ($userId <= 0) {
			return $this->router->respond401('User is not authorized');
		}

		if ($values === []) {
			return $this->router->respond400('Parameter `values` must not be empty');
		}

		foreach (array_keys($values) as $name) {
			$name = (string)$name;

			if (OptionRegistry::isSecret($name, $plugins)) {
				return $this->router->respond403(
					"Option `{$name}` is not available through this endpoint"
				);
			}

			if (!$isAdmin && OptionRegistry::isGlobal($name, $plugins)) {
				return $this->router->respond403(
					'Global settings are available to administrators only'
				);
			}
		}

		if (array_key_exists(OptionRegistry::STORAGE_PATH, $values)) {
			if (!$isAdmin) {
				return $this->router->respond403(
					'Option `storage_path` is available to administrators only'
				);
			}

			$path = is_string($values[OptionRegistry::STORAGE_PATH])
				? trim($values[OptionRegistry::STORAGE_PATH])
				: '';

			if ($path !== '') {
				try {
					$this->container->revisionStorage()->assertValidPath($path);
				} catch (InvalidArgumentException $error) {
					return $this->router->respond400($error->getMessage());
				}
			}
		}

		try {
			$saved = $this->container->options()->setMany($userId, $values, $isAdmin);
		} catch (InvalidArgumentException $error) {
			return $this->router->respond400($error->getMessage());
		} catch (RuntimeException $error) {
			return $this->router->respond500('Failed to save settings', $error->getMessage());
		}

		return $this->router->respond200([
			'values' => array_intersect_key(
				$saved,
				OptionRegistry::getClientDefinitions($isAdmin, $plugins)
			),
		]);
	}
}
