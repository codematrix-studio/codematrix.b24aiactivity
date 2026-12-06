<?php

declare(strict_types=1);

namespace WD\AI\Chat;

use WD\AI\Audit\ExecutionContext;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\Registry as CommandRegistry;
use WD\AI\Conversation\Conversation;
use WD\AI\Conversation\Message;
use WD\AI\Conversation\ProviderContext;
use WD\AI\Conversation\Store;
use WD\AI\Conversation\Task;
use WD\AI\Localization\Loc;
use WD\AI\Permission\CommandPermissions;
use WD\AI\Protocol\Action;
use WD\AI\Protocol\ActionNormalizer;
use WD\AI\Protocol\ContextBudget;
use WD\AI\Protocol\ContextBuilder;
use WD\AI\Protocol\Parser;
use WD\AI\Protocol\SystemPrompt;
use WD\AI\Protocol\ToolMapper;
use WD\AI\Provider\Capabilities;
use WD\AI\Provider\Client;
use WD\AI\Provider\Manager as ProviderManager;
use WD\AI\Provider\Exception\ProviderException;
use WD\AI\Provider\Response as ProviderResponse;
use WD\AI\Setting\Options;

/**
 * Builds the provider request of one step and stores the response actions.
 */
final class StepPlanner
{
	public function __construct(
		private readonly Store $store,
		private readonly Client $client,
		private readonly ToolMapper $mapper,
		private readonly CommandRegistry $commands,
		private readonly CommandPermissions $permissions,
		private readonly Capabilities $capabilities,
		private readonly ContextBudget $contextBudget,
		private readonly ContextBuilder $contextBuilder,
		private readonly SystemPrompt $systemPrompt,
		private readonly ProviderManager $providers,
		private readonly Options $options,
	) {
	}

	/**
	 * Request the provider and prepare the actions of the step.
	 *
	 * @throws EmptyResponseException
	 * @throws ProviderException
	 * @return StepPlan
	 */
	public function plan(Conversation $conversation, ?Task $task, int $userId, string $mode): StepPlan
	{
		$conversationId = $conversation->id;
		$context = $this->store->getLastUserContext($conversationId);
		$provider = $this->resolveProvider($conversation, $context, $userId);
		$model = $this->resolveModel($provider, $context);
		$nativeTools = $this->capabilities->supportsTools($provider);
		$enabledIds = $this->permissions->getEnabledIds($userId);
		$systemPrompt = $conversation->systemPrompt;

		if ($systemPrompt === '') {
			$systemPrompt = $this->systemPrompt->build(
				$userId,
				$enabledIds,
				$conversation->siteId
			);
			$this->store->saveSystemPrompt($conversation->id, $systemPrompt);
		}

		$tools = $nativeTools ? $this->mapper->getTools($mode, $enabledIds) : [];
		$providerContext = ExecutionContext::chat(
			$userId,
			$conversationId,
			$task === null ? 0 : $task->id
		);
		$storedMessages = $this->contextBudget->fit(
			array_map(
				static fn(Message $message): array => $message->toArray(),
				$this->store->getMessages($conversationId)
			),
			$provider,
			$model,
			$systemPrompt,
			$tools
		);
		$messages = $this->contextBuilder->buildWithSystem(
			$systemPrompt,
			$storedMessages,
			$nativeTools,
			$this->capabilities->supportsReasoning($provider)
		);
		$providerSettings = $this->providers->getInstance($provider);
		$modeRole = is_array($providerSettings) && is_string($providerSettings['mode_message_role'] ?? null)
			? (string)$providerSettings['mode_message_role']
			: 'user';
		$messages = $this->contextBuilder->appendModeMessage($messages, $mode, $modeRole);
		$response = $this->request($messages, $providerContext, $tools, $provider, $model);
		$actions = ActionNormalizer::normalizeModeSwitches(
			(new Parser($this->mapper))->parse($response),
			$mode
		);
		$modeRequest = $this->storeActions(
			$conversation,
			$actions,
			$response,
			$mode,
			$provider,
			$model
		);

		return new StepPlan($actions, $modeRequest, $response->usage);
	}

	/**
	 * Resolve the provider for the current step.
	 *
	 * Settings take precedence so a provider switch applies to the next step
	 * of an active conversation.
	 *
	 * @return string
	 */
	private function resolveProvider(Conversation $conversation, ProviderContext $context, int $userId): string
	{
		$options = $this->options->getAll($userId);
		$provider = trim((string)($options['integration'] ?? ''));

		if ($provider === '') {
			$provider = $context->provider;
		}

		if ($provider === '') {
			$provider = $conversation->instanceId;
		}

		if ($provider === '') {
			$provider = $this->providers->getDefaultId();
		}

		return $provider;
	}

	/**
	 * Resolve the model that belongs to the current provider.
	 *
	 * @return string
	 */
	private function resolveModel(string $provider, ProviderContext $context): string
	{
		if ($provider === $context->provider) {
			return $context->model;
		}

		$settings = $provider === '' ? null : $this->providers->getInstance($provider);

		return is_array($settings) && is_string($settings['model'] ?? null)
			? (string)$settings['model']
			: '';
	}

	/**
	 * Send the request and repeat once when the provider returns only `__noop`.
	 *
	 * @param list<array<string, mixed>> $messages
	 * @param list<array<string, mixed>> $tools
	 * @throws ProviderException
	 * @return ProviderResponse
	 */
	private function request(
		array $messages,
		ExecutionContext $context,
		array $tools,
		string $provider,
		string $model,
	): ProviderResponse {
		$response = $this->client->chat($messages, $context, $tools, $provider, $model);

		if (!$this->isNoopOnly($response)) {
			return $response;
		}

		$messages[] = [
			'content' => (string)Loc::getMessage('NOOP_WARNING', class: Runner::class),
			'role' => 'user',
		];
		$response = $this->client->chat($messages, $context, $tools, $provider, $model);

		if ($this->isNoopOnly($response)) {
			throw new EmptyResponseException(
				(string)Loc::getMessage('PROVIDER_EMPTY_RESPONSE', class: Runner::class)
			);
		}

		return $response;
	}

	/**
	 * Store assistant messages and return a requested mode switch.
	 *
	 * @param list<Action> $actions
	 * @return array{message: string, mode: string}|null
	 */
	private function storeActions(
		Conversation $conversation,
		array $actions,
		ProviderResponse $response,
		string $mode,
		string $provider,
		string $model,
	): ?array {
		$modeRequest = null;
		$generatedTitle = '';

		foreach ($actions as $action) {
			if ($generatedTitle === '' && trim($action->title) !== '') {
				$generatedTitle = trim($action->title);
			}
		}

		if ($generatedTitle !== '' && trim($conversation->title) === '') {
			$this->store->touch(
				$conversation->id,
				$mode,
				Store::buildTitle($generatedTitle)
			);
		}

		foreach ($actions as $action) {
			$payload = $action->toArray();

			if ($action->type === Action::TYPE_TOOL_CALL) {
				$title = $this->commandTitle($action->command);

				if ($title !== '') {
					$payload['command_title'] = $title;
				}
			}

			if ($response->reasoningContent !== '') {
				$payload['reasoning_content'] = $response->reasoningContent;
			}

			$this->store->addMessage(
				$conversation->id,
				Store::ROLE_ASSISTANT,
				$action->type,
				$payload,
				$action->toolCallId,
				$provider,
				$model,
				$response->logId
			);

			if (
				(
					$action->type === Action::TYPE_SWITCH_MODE
					|| $action->type === Action::TYPE_PLAN
				)
				&& $action->mode === AbstractCommand::MODE_ACTION
				&& $action->mode !== $mode
			) {
				$modeRequest = ['message' => $action->text, 'mode' => $action->mode];
			}
		}

		return $modeRequest;
	}

	/**
	 * Get the human-readable title of a command.
	 * @return string
	 */
	private function commandTitle(string $commandId): string
	{
		$command = $this->commands->get($commandId);

		return $command === null ? '' : $command->getTitle();
	}

	/**
	 * Check the provider returned only the `__noop` sentinel without text.
	 * @return bool
	 */
	private function isNoopOnly(ProviderResponse $response): bool
	{
		if ($response->text !== '' || $response->toolCalls === []) {
			return false;
		}

		foreach ($response->toolCalls as $call) {
			if ($call['name'] !== ToolMapper::NOOP_TOOL) {
				return false;
			}
		}

		return true;
	}
}
