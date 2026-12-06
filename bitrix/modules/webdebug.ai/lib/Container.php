<?php

declare(strict_types=1);

namespace WD\AI;

use WD\AI\Audit\AuditRecorder;
use WD\AI\Audit\AuditRecorderInterface;
use WD\AI\Audit\ProviderLog;
use WD\AI\Change\ChangeJournal;
use WD\AI\Change\ChangeJournalInterface;
use WD\AI\Change\RevisionStorage;
use WD\AI\Chat\Runner;
use WD\AI\Chat\StepFinalizer;
use WD\AI\Chat\StepPlanner;
use WD\AI\Chat\ToolExecutor;
use WD\AI\Command\PromptCatalog;
use WD\AI\Command\Registry as CommandRegistry;
use WD\AI\Conversation\Store;
use WD\AI\Conversation\TaskStore;
use WD\AI\Diag\ConversationStats;
use WD\AI\Http\UrlPolicy;
use WD\AI\Permission\CommandPermissions;
use WD\AI\Permission\ModuleAvailability;
use WD\AI\Plugin\PluginRegistry;
use WD\AI\Protocol\ContextBudget;
use WD\AI\Protocol\ContextBuilder;
use WD\AI\Protocol\PromptPreview;
use WD\AI\Protocol\SystemPrompt;
use WD\AI\Protocol\ToolMapper;
use WD\AI\Provider\Capabilities;
use WD\AI\Provider\Client as ProviderClient;
use WD\AI\Provider\Manager as ProviderManager;
use WD\AI\Provider\ModelCatalog;
use WD\AI\Provider\Registry as ProviderRegistry;
use WD\AI\Provider\Settings as ProviderSettings;
use WD\AI\Security\BitrixWriteAccess;
use WD\AI\Security\Gateway;
use WD\AI\Setting\Options;
use WD\AI\Skill\Catalog as SkillCatalog;
use WD\AI\Skill\Manager as SkillManager;
use WD\AI\Skill\Registry as SkillRegistry;

/**
 * Composition root of the module.
 *
 * One instance is created per request or CLI run and shared by all consumers,
 * so registries and managers are built only once.
 */
final class Container
{
	private ?CommandRegistry $commandRegistry = null;

	private ?CommandPermissions $commandPermissions = null;

	private ?AuditRecorderInterface $auditRecorder = null;

	private ?ChangeJournal $changeJournal = null;

	private ?RevisionStorage $revisionStorage = null;

	private ?Gateway $gateway = null;

	private ?ProviderRegistry $providerRegistry = null;

	private ?PluginRegistry $pluginRegistry = null;

	private ?ProviderSettings $providerSettings = null;

	private ?ProviderManager $providerManager = null;

	private ?ModelCatalog $modelCatalog = null;

	private ?Capabilities $capabilities = null;

	private ?ProviderLog $providerLog = null;

	private ?ProviderClient $providerClient = null;

	private ?ContextBudget $contextBudget = null;

	private ?ToolMapper $toolMapper = null;

	private ?PromptCatalog $promptCatalog = null;

	private ?SkillRegistry $skillRegistry = null;

	private ?SkillCatalog $skillCatalog = null;

	private ?SkillManager $skillManager = null;

	private ?ContextBuilder $contextBuilder = null;

	private ?Options $options = null;

	private ?SystemPrompt $systemPrompt = null;

	private ?Store $store = null;

	private ?ConversationStats $conversationStats = null;

	private ?TaskStore $taskStore = null;

	private ?Runner $runner = null;

	private ?PromptPreview $promptPreview = null;

	/**
	 * Get the shared command registry.
	 * @return CommandRegistry
	 */
	public function commandRegistry(): CommandRegistry
	{
		return $this->commandRegistry ??= new CommandRegistry($this->pluginRegistry());
	}

	/**
	 * Get the shared command permissions.
	 * @return CommandPermissions
	 */
	public function commandPermissions(): CommandPermissions
	{
		return $this->commandPermissions ??= new CommandPermissions(
			$this->commandRegistry(),
			new ModuleAvailability()
		);
	}

	/**
	 * Get the security gateway.
	 * @return Gateway
	 */
	public function gateway(): Gateway
	{
		return $this->gateway ??= new Gateway(
			$this->commandRegistry(),
			$this->auditRecorder(),
			$this->commandPermissions(),
			$this->changeJournal(),
			new BitrixWriteAccess()
		);
	}

	/**
	 * Get the revision storage.
	 * @return RevisionStorage
	 */
	public function revisionStorage(): RevisionStorage
	{
		return $this->revisionStorage ??= new RevisionStorage($this->options());
	}

	/**
	 * Get the change journal.
	 * @return ChangeJournal
	 */
	public function changeJournal(): ChangeJournalInterface
	{
		return $this->changeJournal ??= new ChangeJournal(
			$this->revisionStorage(),
			$this->pluginRegistry()
		);
	}

	/**
	 * Get the shared provider adapter registry.
	 * @return ProviderRegistry
	 */
	public function providerRegistry(): ProviderRegistry
	{
		return $this->providerRegistry ??= new ProviderRegistry($this->pluginRegistry());
	}

	/**
	 * Get the shared plugin registry.
	 * @return PluginRegistry
	 */
	public function pluginRegistry(): PluginRegistry
	{
		return $this->pluginRegistry ??= new PluginRegistry();
	}

	/**
	 * Get the shared provider settings normalizer.
	 * @return ProviderSettings
	 */
	public function providerSettings(): ProviderSettings
	{
		return $this->providerSettings ??= new ProviderSettings($this->providerRegistry());
	}

	/**
	 * Get the shared provider manager.
	 * @return ProviderManager
	 */
	public function providerManager(): ProviderManager
	{
		return $this->providerManager ??= new ProviderManager(
			$this->providerSettings(),
			$this->providerRegistry()
		);
	}

	/**
	 * Get the shared model catalog.
	 * @return ModelCatalog
	 */
	public function modelCatalog(): ModelCatalog
	{
		return $this->modelCatalog ??= new ModelCatalog(
			$this->providerRegistry(),
			$this->providerManager(),
			$this->providerSettings(),
			new UrlPolicy($this->options(), $this->providerRegistry())
		);
	}

	/**
	 * Get the shared provider capabilities resolver.
	 * @return Capabilities
	 */
	public function capabilities(): Capabilities
	{
		return $this->capabilities ??= new Capabilities(
			$this->providerManager(),
			$this->providerRegistry(),
			$this->modelCatalog()
		);
	}

	/**
	 * Get the shared provider client.
	 * @return ProviderClient
	 */
	public function providerClient(): ProviderClient
	{
		return $this->providerClient ??= new ProviderClient(
			$this->providerManager(),
			$this->providerRegistry(),
			$this->providerLog(),
			new UrlPolicy($this->options(), $this->providerRegistry())
		);
	}

	/**
	 * Get the shared provider log.
	 * @return ProviderLog
	 */
	public function providerLog(): ProviderLog
	{
		return $this->providerLog ??= new ProviderLog();
	}

	/**
	 * Get the context budget calculator.
	 * @return ContextBudget
	 */
	public function contextBudget(): ContextBudget
	{
		return $this->contextBudget ??= new ContextBudget(
			$this->providerManager(),
			$this->modelCatalog()
		);
	}

	/**
	 * Get the tool mapper.
	 * @return ToolMapper
	 */
	public function toolMapper(): ToolMapper
	{
		return $this->toolMapper ??= new ToolMapper($this->commandRegistry());
	}

	/**
	 * Get the command prompt catalog.
	 * @return PromptCatalog
	 */
	public function promptCatalog(): PromptCatalog
	{
		return $this->promptCatalog ??= new PromptCatalog($this->commandRegistry());
	}

	/**
	 * Get the shared skill registry.
	 * @return SkillRegistry
	 */
	public function skillRegistry(): SkillRegistry
	{
		return $this->skillRegistry ??= new SkillRegistry(null, $this->pluginRegistry());
	}

	/**
	 * Get the skill prompt catalog.
	 * @return SkillCatalog
	 */
	public function skillCatalog(): SkillCatalog
	{
		return $this->skillCatalog ??= new SkillCatalog($this->skillRegistry());
	}

	/**
	 * Get the skill manager.
	 * @return SkillManager
	 */
	public function skillManager(): SkillManager
	{
		return $this->skillManager ??= new SkillManager();
	}

	/**
	 * Get the context builder.
	 * @return ContextBuilder
	 */
	public function contextBuilder(): ContextBuilder
	{
		return $this->contextBuilder ??= new ContextBuilder(
			$this->promptCatalog(),
			$this->skillCatalog(),
			$this->pluginRegistry()
		);
	}

	/**
	 * Get the options storage.
	 * @return Options
	 */
	public function options(): Options
	{
		return $this->options ??= new Options($this->pluginRegistry());
	}

	/**
	 * Get the system prompt builder.
	 * @return SystemPrompt
	 */
	public function systemPrompt(): SystemPrompt
	{
		return $this->systemPrompt ??= new SystemPrompt(
			$this->options(),
			$this->commandPermissions(),
			$this->contextBuilder()
		);
	}

	/**
	 * Get the conversation storage.
	 * @return Store
	 */
	public function store(): Store
	{
		return $this->store ??= new Store();
	}

	/**
	 * Get the conversation statistics builder.
	 * @return ConversationStats
	 */
	public function conversationStats(): ConversationStats
	{
		return $this->conversationStats ??= new ConversationStats();
	}

	/**
	 * Get the task storage.
	 * @return TaskStore
	 */
	public function taskStore(): TaskStore
	{
		return $this->taskStore ??= new TaskStore();
	}

	/**
	 * Get the agent loop runner.
	 * @return Runner
	 */
	public function runner(): Runner
	{
		return $this->runner ??= new Runner(
			$this->store(),
			$this->taskStore(),
			new ToolExecutor(
				$this->store(),
				$this->gateway(),
				$this->commandRegistry(),
				$this->options()
			),
			new StepPlanner(
				$this->store(),
				$this->providerClient(),
				$this->toolMapper(),
				$this->commandRegistry(),
				$this->commandPermissions(),
				$this->capabilities(),
				$this->contextBudget(),
				$this->contextBuilder(),
				$this->systemPrompt(),
				$this->providerManager(),
				$this->options()
			),
			new StepFinalizer($this->store(), $this->taskStore()),
			$this->options(),
			$this->capabilities(),
			$this->providerManager()
		);
	}

	/**
	 * Get the admin prompt preview.
	 * @return PromptPreview
	 */
	public function promptPreview(): PromptPreview
	{
		return $this->promptPreview ??= new PromptPreview(
			$this->store(),
			$this->systemPrompt()
		);
	}

	/**
	 * Get the shared audit recorder.
	 * @return AuditRecorderInterface
	 */
	private function auditRecorder(): AuditRecorderInterface
	{
		return $this->auditRecorder ??= new AuditRecorder($this->pluginRegistry());
	}
}
