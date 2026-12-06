<?php

declare(strict_types=1);

namespace WD\AI\Plugin\Api;

use InvalidArgumentException;

use WD\AI\Plugin\Api\Audit\AuditSubscriberInterface;
use WD\AI\Plugin\Api\Change\ChangeSubscriberInterface;
use WD\AI\Plugin\Api\Command\PluginCommandInterface;
use WD\AI\Plugin\Api\Prompt\PromptSection;
use WD\AI\Plugin\Api\Provider\AbstractProvider;
use WD\AI\Plugin\Api\Skill\SkillDefinition;
use WD\AI\Plugin\Api\Skill\SkillSourceInterface;
use WD\AI\Plugin\Api\Ui\UiSlot;
use WD\AI\Plugin\PluginRegistry;

/**
 * Registration context available to one plugin.
 *
 * Only methods of this class are part of the stable plugin API.
 */
final class PluginContext
{
	/**
	 * @param string $pluginId Plugin identifier
	 * @param PluginRegistry $registry Internal plugin registry
	 */
	public function __construct(
		private readonly string $pluginId,
		private readonly PluginRegistry $registry,
	) {
	}

	/**
	 * Get the current plugin identifier.
	 * @return string
	 */
	public function getPluginId(): string
	{
		return $this->pluginId;
	}

	/**
	 * Register a provider adapter.
	 *
	 * @param class-string<AbstractProvider> $class
	 * @throws InvalidArgumentException
	 * @return void
	 */
	public function registerProvider(string $class): void
	{
		if (!class_exists($class) || !is_subclass_of($class, AbstractProvider::class)) {
			throw new InvalidArgumentException(
				"Provider class `{$class}` must extend AbstractProvider."
			);
		}

		$this->registry->addProvider($this->pluginId, $class);
	}

	/**
	 * Register a user setting.
	 *
	 * @return void
	 */
	public function registerUserSetting(PluginSetting $setting): void
	{
		$this->registry->addSetting($this->pluginId, 'user', $setting);
	}

	/**
	 * Register an administrator setting.
	 *
	 * @return void
	 */
	public function registerAdminSetting(PluginSetting $setting): void
	{
		$this->registry->addSetting($this->pluginId, 'admin', $setting);
	}

	/**
	 * Register a static skill.
	 *
	 * @return void
	 */
	public function registerSkill(SkillDefinition $skill): void
	{
		$this->registry->addSkill($this->pluginId, $skill);
	}

	/**
	 * Register a dynamic skill source.
	 *
	 * @return void
	 */
	public function registerSkillSource(SkillSourceInterface $source): void
	{
		$this->registry->addSkillSource($this->pluginId, $source);
	}

	/**
	 * Register a change journal subscriber.
	 *
	 * @return void
	 */
	public function registerChangeSubscriber(ChangeSubscriberInterface $subscriber): void
	{
		$this->registry->addChangeSubscriber($this->pluginId, $subscriber);
	}

	/**
	 * Register an audit subscriber.
	 *
	 * @return void
	 */
	public function registerAuditSubscriber(AuditSubscriberInterface $subscriber): void
	{
		$this->registry->addAuditSubscriber($this->pluginId, $subscriber);
	}

	/**
	 * Register a declarative UI slot.
	 *
	 * @return void
	 */
	public function registerUiSlot(UiSlot $slot): void
	{
		$this->registry->addUiSlot($this->pluginId, $slot);
	}

	/**
	 * Register a command.
	 *
	 * @return void
	 */
	public function registerCommand(PluginCommandInterface $command): void
	{
		$this->registry->addCommand($this->pluginId, $command);
	}

	/**
	 * Register a system prompt section.
	 *
	 * @return void
	 */
	public function registerPromptSection(PromptSection $section): void
	{
		$this->registry->addPromptSection($this->pluginId, $section);
	}
}
