<?php

declare(strict_types=1);

namespace WD\AI\Plugin;

use InvalidArgumentException;
use Throwable;

use Bitrix\Main\Event as BxEvent;
use Bitrix\Main\EventManager as BxEventManager;

use WD\AI\Plugin\Api\PluginApi;
use WD\AI\Plugin\Api\PluginCollectorInterface;
use WD\AI\Plugin\Api\PluginContext;
use WD\AI\Plugin\Api\PluginInterface;
use WD\AI\Plugin\Api\PluginSetting;
use WD\AI\Plugin\Api\Audit\AuditEvent;
use WD\AI\Plugin\Api\Audit\AuditSubscriberInterface;
use WD\AI\Plugin\Api\Change\ChangeEvent;
use WD\AI\Plugin\Api\Change\ChangeSubscriberInterface;
use WD\AI\Plugin\Api\Command\PluginCommandInterface;
use WD\AI\Plugin\Api\Prompt\PromptSection;
use WD\AI\Plugin\Api\Provider\AbstractProvider;
use WD\AI\Plugin\Api\Skill\SkillDefinition;
use WD\AI\Plugin\Api\Skill\SkillSourceInterface;
use WD\AI\Plugin\Api\Ui\UiSlot;

/**
 * Plugin collection and contribution registry.
 *
 * Plugins are registered by Bitrix event handlers. Their public contract is
 * limited to the classes in `WD\AI\Plugin\Api`.
 */
final class PluginRegistry implements PluginCollectorInterface
{
	public const EVENT = 'OnCollectPlugins';

	private const ID_PATTERN = '#^[a-z0-9][a-z0-9._-]{0,63}$#';

	private bool $collected = false;

	/** @var array<string, PluginInterface> */
	private array $plugins = [];

	/** @var array<string, class-string<AbstractProvider>> */
	private array $providers = [];

	/** @var array<string, string> */
	private array $providerPlugins = [];

	/** @var array<string, array{plugin_id: string, plugin_title: string, scope: string, setting: PluginSetting}> */
	private array $settings = [];

	/** @var list<array{plugin_id: string, skill: SkillDefinition}> */
	private array $skills = [];

	/** @var list<array{plugin_id: string, source: SkillSourceInterface}> */
	private array $skillSources = [];

	/** @var list<array{plugin_id: string, section: PromptSection}> */
	private array $promptSections = [];

	/** @var list<array{plugin_id: string, command: PluginCommandInterface}> */
	private array $commands = [];

	/** @var list<array{plugin_id: string, subscriber: ChangeSubscriberInterface}> */
	private array $changeSubscribers = [];

	/** @var list<array{plugin_id: string, subscriber: AuditSubscriberInterface}> */
	private array $auditSubscribers = [];

	/** @var list<array{plugin_id: string, slot: UiSlot}> */
	private array $uiSlots = [];

	/** @var list<array{api_version: string, error: string, id: string, title: string, version: string}> */
	private array $errors = [];

	/**
	 * Add a plugin from the OnCollectPlugins event.
	 *
	 * Registration errors are isolated and never break other plugins.
	 *
	 * @return void
	 */
	public function add(PluginInterface $plugin): void
	{
		$id = '';
		$providerIds = array_keys($this->providers);
		$settingKeys = array_keys($this->settings);
		$skillCount = count($this->skills);
		$skillSourceCount = count($this->skillSources);
		$promptSectionCount = count($this->promptSections);
		$commandCount = count($this->commands);
		$changeSubscriberCount = count($this->changeSubscribers);
		$auditSubscriberCount = count($this->auditSubscribers);
		$uiSlotCount = count($this->uiSlots);

		try {
			$id = strtolower(trim($plugin->getId()));

			if ($id === '' || preg_match(self::ID_PATTERN, $id) !== 1) {
				throw new InvalidArgumentException("Plugin `{$id}` has an invalid ID.");
			}

			if (isset($this->plugins[$id])) {
				throw new InvalidArgumentException("Plugin `{$id}` is registered twice.");
			}

			if (!PluginApi::isCompatible($plugin->getApiVersion())) {
				throw new InvalidArgumentException(
					"Plugin `{$id}` requires an incompatible API version `{$plugin->getApiVersion()}`."
				);
			}

			$this->plugins[$id] = $plugin;
			$plugin->register(new PluginContext($id, $this));
		} catch (Throwable $error) {
			unset($this->plugins[$id]);

			foreach (array_diff(array_keys($this->providers), $providerIds) as $providerId) {
				unset($this->providers[$providerId], $this->providerPlugins[$providerId]);
			}

			foreach (array_diff(array_keys($this->settings), $settingKeys) as $settingKey) {
				unset($this->settings[$settingKey]);
			}

			$this->skills = array_slice($this->skills, 0, $skillCount);
			$this->skillSources = array_slice($this->skillSources, 0, $skillSourceCount);
			$this->promptSections = array_slice($this->promptSections, 0, $promptSectionCount);
			$this->commands = array_slice($this->commands, 0, $commandCount);
			$this->changeSubscribers = array_slice($this->changeSubscribers, 0, $changeSubscriberCount);
			$this->auditSubscribers = array_slice($this->auditSubscribers, 0, $auditSubscriberCount);
			$this->uiSlots = array_slice($this->uiSlots, 0, $uiSlotCount);
			$this->errors[] = [
				'api_version' => $plugin->getApiVersion(),
				'error' => $error->getMessage(),
				'id' => $id !== '' ? $id : trim($plugin->getId()),
				'title' => $plugin->getTitle(),
				'version' => $plugin->getVersion(),
			];

			$this->logError($error);
		}
	}

	/**
	 * Get plugin diagnostics for the administration panel.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function getDiagnostics(): array
	{
		$this->collect();
		$items = [];

		foreach ($this->plugins as $id => $plugin) {
			$items[] = [
				'api_version' => $plugin->getApiVersion(),
				'contributions' => $this->countContributions($id),
				'error' => '',
				'id' => $id,
				'status' => 'loaded',
				'title' => $plugin->getTitle(),
				'version' => $plugin->getVersion(),
			];
		}

		foreach ($this->errors as $error) {
			$items[] = [
				'api_version' => $error['api_version'],
				'contributions' => $this->countContributions(''),
				'error' => $error['error'],
				'id' => $error['id'],
				'status' => 'error',
				'title' => $error['title'],
				'version' => $error['version'],
			];
		}

		usort(
			$items,
			static fn(array $left, array $right): int => [$left['status'], $left['id']]
				<=> [$right['status'], $right['id']]
		);

		return $items;
	}

	/**
	 * @return array<string, int>
	 */
	private function countContributions(string $pluginId): array
	{
		$count = static fn(array $items): int => count(array_filter(
			$items,
			static fn(array $item): bool => (string)($item['plugin_id'] ?? '') === $pluginId
		));

		return [
			'audit_subscribers' => $count($this->auditSubscribers),
			'change_subscribers' => $count($this->changeSubscribers),
			'commands' => $count($this->commands),
			'prompt_sections' => $count($this->promptSections),
			'providers' => count(array_filter(
				$this->providerPlugins,
				static fn(string $id): bool => $id === $pluginId
			)),
			'settings' => count(array_filter(
				$this->settings,
				static fn(array $item): bool => $item['plugin_id'] === $pluginId
			)),
			'skill_sources' => $count($this->skillSources),
			'skills' => $count($this->skills),
			'ui_slots' => $count($this->uiSlots),
		];
	}

	/**
	 * Get all registered plugins.
	 *
	 * @return array<string, PluginInterface>
	 */
	public function getPlugins(): array
	{
		$this->collect();

		return $this->plugins;
	}

	/**
	 * Get provider classes contributed by plugins.
	 *
	 * @return array<string, class-string<AbstractProvider>>
	 */
	public function getProviders(): array
	{
		$this->collect();

		return $this->providers;
	}

	/**
	 * Register a provider class for a plugin.
	 *
	 * @param class-string<AbstractProvider> $class
	 * @throws InvalidArgumentException
	 * @return void
	 */
	public function addProvider(string $pluginId, string $class): void
	{
		$id = trim($class::getId());

		if ($id === '' || preg_match(self::ID_PATTERN, $id) !== 1) {
			throw new InvalidArgumentException(
				"Provider `{$class}` of plugin `{$pluginId}` has an invalid ID."
			);
		}

		if (isset($this->providers[$id])) {
			throw new InvalidArgumentException(
				"Provider `{$id}` is registered twice by plugins."
			);
		}

		$this->providers[$id] = $class;
		$this->providerPlugins[$id] = $pluginId;
	}

	/**
	 * Get the plugin that registered a provider.
	 * @return string
	 */
	public function getProviderPluginId(string $providerId): string
	{
		return $this->providerPlugins[$providerId] ?? '';
	}

	/**
	 * Register a plugin setting.
	 *
	 * @throws InvalidArgumentException
	 * @return void
	 */
	public function addSetting(string $pluginId, string $scope, PluginSetting $setting): void
	{
		$plugin = $this->plugins[$pluginId] ?? null;

		if ($plugin === null) {
			throw new InvalidArgumentException("Plugin `{$pluginId}` is not registered.");
		}

		if (!in_array($scope, ['admin', 'user'], true)) {
			throw new InvalidArgumentException("Setting `{$setting->key}` has an invalid scope.");
		}

		$key = 'plugin.' . $pluginId . '.' . $setting->key;

		if (isset($this->settings[$key])) {
			throw new InvalidArgumentException("Setting `{$key}` is registered twice.");
		}

		$this->settings[$key] = [
			'plugin_id' => $pluginId,
			'plugin_title' => $plugin->getTitle(),
			'scope' => $scope,
			'setting' => $setting,
		];
	}

	/**
	 * Register a static plugin skill.
	 *
	 * @return void
	 */
	public function addSkill(string $pluginId, SkillDefinition $skill): void
	{
		if (!isset($this->plugins[$pluginId])) {
			throw new InvalidArgumentException("Plugin `{$pluginId}` is not registered.");
		}

		$this->skills[] = ['plugin_id' => $pluginId, 'skill' => $skill];
	}

	/**
	 * Register a plugin skill source.
	 *
	 * @return void
	 */
	public function addSkillSource(string $pluginId, SkillSourceInterface $source): void
	{
		if (!isset($this->plugins[$pluginId])) {
			throw new InvalidArgumentException("Plugin `{$pluginId}` is not registered.");
		}

		$this->skillSources[] = ['plugin_id' => $pluginId, 'source' => $source];
	}

	/**
	 * Register a command for a plugin.
	 *
	 * @return void
	 */
	public function addCommand(string $pluginId, PluginCommandInterface $command): void
	{
		if (!isset($this->plugins[$pluginId])) {
			throw new InvalidArgumentException("Plugin `{$pluginId}` is not registered.");
		}

		$this->commands[] = ['plugin_id' => $pluginId, 'command' => $command];
	}

	/**
	 * Get commands contributed by plugins.
	 *
	 * @return list<PluginCommandInterface>
	 */
	public function getCommands(): array
	{
		$this->collect();

		return array_map(
			static fn(array $item): PluginCommandInterface => $item['command'],
			$this->commands
		);
	}

	/**
	 * Register a change journal subscriber for a plugin.
	 *
	 * @return void
	 */
	public function addChangeSubscriber(string $pluginId, ChangeSubscriberInterface $subscriber): void
	{
		if (!isset($this->plugins[$pluginId])) {
			throw new InvalidArgumentException("Plugin `{$pluginId}` is not registered.");
		}

		$this->changeSubscribers[] = ['plugin_id' => $pluginId, 'subscriber' => $subscriber];
	}

	/**
	 * Register an audit subscriber for a plugin.
	 *
	 * @return void
	 */
	public function addAuditSubscriber(string $pluginId, AuditSubscriberInterface $subscriber): void
	{
		if (!isset($this->plugins[$pluginId])) {
			throw new InvalidArgumentException("Plugin `{$pluginId}` is not registered.");
		}

		$this->auditSubscribers[] = ['plugin_id' => $pluginId, 'subscriber' => $subscriber];
	}

	/**
	 * Notify change journal subscribers.
	 *
	 * @return void
	 */
	public function dispatchChange(ChangeEvent $event): void
	{
		$this->collect();

		foreach ($this->changeSubscribers as $item) {
			try {
				$item['subscriber']->onChange($event);
			} catch (Throwable $error) {
				$this->logError($error);
			}
		}
	}

	/**
	 * Notify audit subscribers.
	 *
	 * @return void
	 */
	public function dispatchAudit(AuditEvent $event): void
	{
		$this->collect();

		foreach ($this->auditSubscribers as $item) {
			try {
				$item['subscriber']->onAudit($event);
			} catch (Throwable $error) {
				$this->logError($error);
			}
		}
	}

	/**
	 * Register a declarative UI slot for a plugin.
	 *
	 * @return void
	 */
	public function addUiSlot(string $pluginId, UiSlot $slot): void
	{
		if (!isset($this->plugins[$pluginId])) {
			throw new InvalidArgumentException("Plugin `{$pluginId}` is not registered.");
		}

		$this->uiSlots[] = ['plugin_id' => $pluginId, 'slot' => $slot];
	}

	/**
	 * Get UI slots available to the user.
	 *
	 * @return list<UiSlot>
	 */
	public function getUiSlots(bool $isAdmin): array
	{
		$this->collect();
		$slots = [];

		foreach ($this->uiSlots as $item) {
			if ($item['slot']->admin && !$isAdmin) {
				continue;
			}

			$slots[] = $item['slot'];
		}

		usort(
			$slots,
			static fn(UiSlot $left, UiSlot $right): int => [$left->priority, $left->id]
				<=> [$right->priority, $right->id]
		);

		return $slots;
	}

	/**
	 * Register a system prompt section for a plugin.
	 *
	 * @return void
	 */
	public function addPromptSection(string $pluginId, PromptSection $section): void
	{
		if (!isset($this->plugins[$pluginId])) {
			throw new InvalidArgumentException("Plugin `{$pluginId}` is not registered.");
		}

		$this->promptSections[] = ['plugin_id' => $pluginId, 'section' => $section];
	}

	/**
	 * Get system prompt sections contributed by plugins.
	 *
	 * @return list<PromptSection>
	 */
	public function getPromptSections(): array
	{
		$this->collect();

		return array_map(
			static fn(array $item): PromptSection => $item['section'],
			$this->promptSections
		);
	}

	/**
	 * Get static skills contributed by plugins.
	 *
	 * @return list<SkillDefinition>
	 */
	public function getSkills(): array
	{
		$this->collect();

		return array_map(
			static fn(array $item): SkillDefinition => $item['skill'],
			$this->skills
		);
	}

	/**
	 * Get dynamic skill sources contributed by plugins.
	 *
	 * @return list<SkillSourceInterface>
	 */
	public function getSkillSources(): array
	{
		$this->collect();

		return array_map(
			static fn(array $item): SkillSourceInterface => $item['source'],
			$this->skillSources
		);
	}

	/**
	 * Get option definitions contributed by plugins.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function getDefinitions(): array
	{
		$this->collect();
		$definitions = [];

		foreach ($this->settings as $key => $item) {
			$setting = $item['setting'];
			$definition = [
				'default' => $setting->default,
				'global' => $item['scope'] === 'admin',
				'plugin_id' => $item['plugin_id'],
				'plugin_title' => $item['plugin_title'],
				'scope' => $item['scope'],
				'title' => $setting->title,
				'type' => $setting->type,
			];

			if ($setting->values !== []) {
				$definition['values'] = $setting->values;
			}

			if ($setting->min !== null) {
				$definition['min'] = $setting->min;
			}

			if ($setting->max !== null) {
				$definition['max'] = $setting->max;
			}

			if ($setting->description !== '') {
				$definition['description'] = $setting->description;
			}

			$definitions[$key] = $definition;
		}

		return $definitions;
	}

	/**
	 * Collect plugins from Bitrix event handlers.
	 *
	 * @return void
	 */
	private function collect(): void
	{
		if ($this->collected) {
			return;
		}

		$this->collected = true;

		$this->add(new CoreProviderPlugin());

		if (!class_exists(BxEventManager::class)) {
			return;
		}

		$moduleId = defined('WD_AI') ? (string)WD_AI : basename(dirname(__DIR__));

		try {
			$event = new BxEvent($moduleId, self::EVENT, ['registry' => $this]);
			BxEventManager::getInstance()->send($event);
		} catch (Throwable $error) {
			$this->logError($error);
		}
	}

	private function logError(Throwable $error): void
	{
		if (function_exists('AddMessage2Log')) {
			\AddMessage2Log($error->getMessage(), 'webdebug.ai.plugins');
		}
	}
}
