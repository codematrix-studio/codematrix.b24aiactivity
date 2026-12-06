<?php

declare(strict_types=1);

namespace WD\AI\Api\Data;

use WD\AI\Bitrix\User;
use WD\AI\Container;
use WD\AI\Http\BuiltInHosts;
use WD\AI\Plugin\Api\Ui\UiSlot;
use WD\AI\Setting\OptionRegistry;

/**
 * Builds the settings payload shared by `/settings` and `/bootstrap`.
 */
final class SettingsData
{
	public function __construct(private readonly Container $container)
	{
	}

	/**
	 * @return array<string, mixed>
	 */
	public function build(): array
	{
		$userId = User::getId() ?? 0;
		$isAdmin = User::isAdmin();

		$slots = array_map(
			static fn(UiSlot $slot): array => [
				'admin' => $slot->admin,
				'content' => $slot->content,
				'id' => $slot->id,
				'priority' => $slot->priority,
				'title' => $slot->title,
			],
			$this->container->pluginRegistry()->getUiSlots($isAdmin)
		);

		return [
			'built_in_hosts' => BuiltInHosts::getPatterns(),
			'plugin_slots' => $slots,
			'definitions' => OptionRegistry::getClientDefinitions(
				$isAdmin,
				$this->container->pluginRegistry()
			),
			'values' => $this->container->options()->getAll($userId, $isAdmin),
		];
	}
}
