<?php

declare(strict_types=1);

namespace WD\AI\Chat;

use InvalidArgumentException;
use Throwable;

use WD\AI\Audit\ExecutionContext;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\Ai\Question;
use WD\AI\Conversation\Conversation;
use WD\AI\Conversation\PendingQuestion;
use WD\AI\Conversation\Store;
use WD\AI\Conversation\Task;
use WD\AI\Conversation\TaskStore;
use WD\AI\Support\Json;
use WD\AI\Localization\Loc;
use WD\AI\Protocol\Action;
use WD\AI\Provider\Capabilities;
use WD\AI\Provider\Exception\ProviderException;
use WD\AI\Provider\Manager as ProviderManager;
use WD\AI\Setting\OptionRegistry;
use WD\AI\Setting\Options;

/**
 * Performs one step of the agent loop.
 *
 * A step is one provider request plus execution of the returned tool calls.
 * The client repeats the call while the task status is `running`.
 */
final class Runner
{
	private const MAX_PROTOCOL_ERRORS = 3;

	private const SCOPE_ALWAYS = 'always';

	private const SCOPE_TASK = 'task';

	private const MAX_IMAGES = 10;

	private const MAX_IMAGE_DATA_URL_LENGTH = 14_000_000;

	private const IMAGE_DATA_URL_PATTERN = '#^data:image/(?:png|jpe?g|webp|gif);base64,[A-Za-z0-9+/=\r\n]+$#i';

	public function __construct(
		private readonly Store $store,
		private readonly TaskStore $tasks,
		private readonly ToolExecutor $executor,
		private readonly StepPlanner $planner,
		private readonly StepFinalizer $finalizer,
		private readonly Options $options,
		private readonly Capabilities $capabilities,
		private readonly ProviderManager $providers,
	) {
	}

	/**
	 * Start a step for a user message.
	 *
	 * Simple replies do not create a task; it appears on the first tool call.
	 *
	 * @param list<mixed> $images
	 * @throws InvalidArgumentException
	 * @return StepResult
	 */
	public function start(
		Conversation $conversation,
		int $userId,
		string $message,
		string $mode,
		array $images = [],
	): StepResult {
		$conversationId = $conversation->id;
		$options = $this->options->getAll($userId);
		$provider = trim((string)($options['integration'] ?? ''));

		if ($provider === '') {
			$provider = $conversation->instanceId;
		}

		if ($provider === '') {
			$provider = $this->providers->getDefaultId();
		}

		$settings = $provider === '' ? null : $this->providers->getInstance($provider);
		$model = is_array($settings) && is_string($settings['model'] ?? null)
			? $settings['model']
			: '';
		$content = [
			'mode' => $mode,
			'text' => $message,
		];

		if ($images !== []) {
			if (!$this->capabilities->supportsVision($provider)) {
				throw new InvalidArgumentException('Provider does not support images');
			}

			$content['images'] = $this->normalizeImages($images);
		}

		$task = $this->tasks->getActive($conversationId);
		$pendingQuestion = $task !== null
			&& $task->status === TaskStore::STATUS_WAITING_QUESTION
			? $task->pendingQuestion
			: null;

		if ($pendingQuestion !== null) {
			$answerText = trim($message) !== ''
				? trim($message)
				: (string)Loc::getMessage('QUESTION_IMAGE_ANSWER', class: self::class);
			$answers = [];

			foreach ($pendingQuestion->questions as $item) {
				if (is_string($item['id'] ?? null)) {
					$answers[] = [
						'id' => $item['id'],
						'values' => [$answerText],
					];
				}
			}

			$this->storeQuestionAnswer(
				$conversationId,
				$pendingQuestion,
				$answers,
				$provider,
				$model
			);
		}

		$this->store->addMessage(
			$conversationId,
			Store::ROLE_USER,
			Action::TYPE_MESSAGE,
			$content,
			'',
			$provider,
			$model
		);

		$title = $conversation->title;
		$titleSource = trim($message) !== ''
			? $message
			: (string)Loc::getMessage('TITLE_IMAGE', class: self::class);

		if (trim($title) === '') {
			$title = Store::buildTitle($titleSource);
		}

		$this->store->touch($conversationId, $mode, $title);

		if ($task !== null && $pendingQuestion !== null) {
			$this->tasks->update($task->id, [
				'PENDING_QUESTION' => '',
				'STATUS' => TaskStore::STATUS_RUNNING,
			]);

			return $this->step(
				$conversation,
				$task->withStatus(TaskStore::STATUS_RUNNING),
				$userId,
				$mode,
				false,
				$titleSource
			);
		}

		if ($task !== null) {
			$this->tasks->update($task->id, [
				'STATUS' => TaskStore::STATUS_RUNNING,
				'STEP_COUNT' => 0,
			]);
			$task = $task->withStatus(TaskStore::STATUS_RUNNING)->withStepCount(0);
		}

		return $this->step($conversation, $task, $userId, $mode, false, $titleSource);
	}

	/**
	 * Continue the running task with one more step.
	 *
	 * @throws InvalidArgumentException
	 * @return StepResult
	 */
	public function continueTask(Conversation $conversation, int $userId, string $mode): StepResult
	{
		$conversationId = $conversation->id;
		$task = $this->tasks->getActive($conversationId);
		$status = $task->status ?? '';

		if (
			$task === null
			|| !in_array(
				$status,
				[TaskStore::STATUS_RUNNING, TaskStore::STATUS_PAUSED, TaskStore::STATUS_WAITING],
				true
			)
		) {
			throw new InvalidArgumentException('There is no running task to continue.');
		}

		$countStep = $status === TaskStore::STATUS_RUNNING;

		if ($conversation->mode !== $mode) {
			$this->store->addMessage(
				$conversationId,
				Store::ROLE_USER,
				Action::TYPE_MESSAGE,
				['text' => $this->getModeConfirmation($mode)]
			);
		}

		$this->store->touch($conversationId, $mode);

		if ($status === TaskStore::STATUS_PAUSED || $status === TaskStore::STATUS_WAITING) {
			$fields = ['STATUS' => TaskStore::STATUS_RUNNING];

			if ($status === TaskStore::STATUS_PAUSED) {
				$fields['STEP_COUNT'] = 0;
				$task = $task->withStepCount(0);
			}

			$this->tasks->update($task->id, $fields);
			$task = $task->withStatus(TaskStore::STATUS_RUNNING);
		}

		return $this->step($conversation, $task, $userId, $mode, $countStep);
	}

	/**
	 * Retry the last failed step.
	 *
	 * @throws InvalidArgumentException
	 * @return StepResult
	 */
	public function retry(Conversation $conversation, int $userId, string $mode): StepResult
	{
		$task = $this->tasks->getActive($conversation->id);

		if ($task !== null) {
			return $this->continueTask($conversation, $userId, $mode);
		}

		$messages = $conversation->messages;
		$last = $messages === [] ? null : $messages[array_key_last($messages)];

		if ($last === null || $last->type !== Action::TYPE_ERROR) {
			throw new InvalidArgumentException('There is no failed step to retry.');
		}

		return $this->step($conversation, null, $userId, $mode, false);
	}

	/**
	 * Get the user message text for the confirmed mode switch.
	 * @return string
	 */
	private function getModeConfirmation(string $mode): string
	{
		return (string)Loc::getMessage(
			$mode === AbstractCommand::MODE_ACTION
				? 'MODE_ACTION_CONFIRMED'
				: 'MODE_PLAN_CONFIRMED',
			class: self::class
		);
	}

	/**
	 * Approve or reject the pending action.
	 *
	 * @throws InvalidArgumentException
	 * @return StepResult
	 */
	public function approve(Conversation $conversation, int $userId, bool $approve, string $scope): StepResult
	{
		$conversationId = $conversation->id;
		$task = $this->tasks->getActive($conversationId);

		if (
			$task === null
			|| $task->status !== TaskStore::STATUS_WAITING_CONFIRMATION
			|| $task->pending === null
		) {
			throw new InvalidArgumentException('There is no action awaiting confirmation.');
		}

		$pending = $task->pending;
		$command = $pending->command;
		$arguments = $pending->arguments;
		$callId = $pending->toolCallId;
		$mode = $pending->mode !== '' ? $pending->mode : AbstractCommand::MODE_PLAN;

		$payload = $approve
			? $this->executor->executeCommand(
				ExecutionContext::chat($userId, $conversationId, $task->id, $callId),
				$command,
				$arguments,
				$mode
			)
			: [
				'command' => $command,
				'command_title' => $this->executor->getCommandTitle($command),
				'error' => (string)Loc::getMessage('ACTION_REJECTED', class: self::class),
				'ok' => false,
			];

		$this->store->addMessage(
			$conversationId,
			Store::ROLE_TOOL,
			Action::TYPE_TOOL_RESULT,
			$payload,
			$callId
		);

		$fields = [
			'PENDING_ACTION' => '',
			'STATUS' => TaskStore::STATUS_RUNNING,
		];

		if ($approve && in_array($scope, [self::SCOPE_TASK, self::SCOPE_ALWAYS], true)) {
			$this->grantApproval($conversation, $task, $command, $scope);
		}

		$this->tasks->update($task->id, $fields);

		$toolResults = [$payload + ['call_id' => $callId]];
		$task = $this->tasks->get($task->id) ?? $task->withStatus(TaskStore::STATUS_RUNNING);
		$conversation = $this->store->get($conversationId) ?? $conversation;
		$actions = $this->restoreQueuedActions($conversation, $pending->queue);

		if ($actions === []) {
			return new StepResult(
				[],
				true,
				new StepTask($task->id, TaskStore::STATUS_RUNNING, $task->stepCount),
				toolResults: $toolResults
			);
		}

		$outcome = $this->executor->executeTaskActions(
			$conversation,
			$task,
			$userId,
			$actions,
			$mode
		);

		$toolResults = array_merge($toolResults, $outcome->toolResults);

		if ($outcome->pending !== null) {
			return $this->finalizer->pending(
				$task,
				$actions,
				$outcome->pending,
				$task->stepCount,
				['input' => 0, 'output' => 0, 'total' => 0],
				$toolResults
			);
		}

		return new StepResult(
			[],
			true,
			new StepTask($task->id, TaskStore::STATUS_RUNNING, $task->stepCount),
			toolResults: $toolResults
		);
	}

	/**
	 * Submit answers to the pending question and resume the loop.
	 *
	 * @param list<array<string, mixed>> $answers
	 * @throws InvalidArgumentException
	 * @return StepResult
	 */
	public function answer(Conversation $conversation, array $answers): StepResult
	{
		$conversationId = $conversation->id;
		$task = $this->tasks->getActive($conversationId);

		if (
			$task === null
			|| $task->status !== TaskStore::STATUS_WAITING_QUESTION
			|| $task->pendingQuestion === null
		) {
			throw new InvalidArgumentException('There is no question awaiting an answer.');
		}

		$question = $task->pendingQuestion;
		$resolved = Question::resolveAnswers($question, $answers);
		$payload = $this->storeQuestionAnswer($conversationId, $question, $resolved);

		$this->tasks->update($task->id, [
			'PENDING_QUESTION' => '',
			'STATUS' => TaskStore::STATUS_RUNNING,
		]);

		return new StepResult(
			[],
			true,
			new StepTask($task->id, TaskStore::STATUS_RUNNING, $task->stepCount),
			toolResults: [$payload + ['call_id' => $question->toolCallId]]
		);
	}

	/**
	 * Cancel the active task.
	 *
	 * @throws InvalidArgumentException
	 * @return StepTask
	 */
	public function cancel(Conversation $conversation): StepTask
	{
		$conversationId = $conversation->id;
		$task = $this->tasks->getActive($conversationId);

		if ($task === null) {
			throw new InvalidArgumentException('There is no active task to cancel.');
		}

		$this->store->addMessage(
			$conversationId,
			Store::ROLE_ASSISTANT,
			Action::TYPE_CANCELLED,
			['text' => (string)Loc::getMessage('TASK_CANCELLED', class: self::class)]
		);

		$this->tasks->update($task->id, [
			'PENDING_ACTION' => '',
			'PENDING_QUESTION' => '',
			'STATUS' => TaskStore::STATUS_CANCELLED,
		]);

		return new StepTask($task->id, TaskStore::STATUS_CANCELLED, $task->stepCount);
	}

	/**
	 * @throws InvalidArgumentException
	 * @return StepResult
	 */
	private function step(
		Conversation $conversation,
		?Task $task,
		int $userId,
		string $mode,
		bool $countStep = true,
		string $goal = '',
	): StepResult {
		$step = $task === null ? 0 : $task->stepCount;
		$isNewTask = $task === null;
		$maxIterations = $this->getMaxIterations();

		if ($task !== null && $countStep && $step >= $maxIterations) {
			return $this->finalizer->paused($task, $maxIterations, $step);
		}

		try {
			$plan = $this->planner->plan($conversation, $task, $userId, $mode);
		} catch (EmptyResponseException $error) {
			return $this->finalizer->failed(
				$task,
				$conversation->id,
				$error->getMessage(),
				$step
			);
		} catch (ProviderException $error) {
			return $this->finalizer->failed(
				$task,
				$conversation->id,
				$error->getMessage()
			);
		}

		$newStep = $step + ($countStep ? 1 : 0);

		if ($task === null && StepStatus::requiresTask($mode, $plan->actions)) {
			$task = $this->tasks->create($conversation->id, $userId, $goal);
		}

		if (
			$task !== null
			&& $this->hasUnknownCalls($plan->actions)
			&& $this->store->countTrailingProtocolErrors($conversation->id, self::MAX_PROTOCOL_ERRORS)
				>= self::MAX_PROTOCOL_ERRORS
		) {
			return $this->finalizer->failed(
				$task,
				$conversation->id,
				(string)Loc::getMessage('PROTOCOL_ERROR_LIMIT', class: self::class),
				$newStep
			);
		}

		if ($task === null) {
			$outcome = $this->executor->executeActions(
				$conversation->id,
				0,
				$userId,
				$plan->actions,
				$mode
			);

			return $this->finalizer->withoutTask(
				$plan->actions,
				$outcome,
				$newStep,
				$mode,
				$plan->usage,
				$plan->modeRequest
			);
		}

		$skillResults = $this->executor->executeSkillLoads(
			$conversation->id,
			$task->id,
			$userId,
			$plan->actions,
			$mode
		);

		if ($skillResults !== null) {
			$result = $this->finalizer->running(
				$task,
				$plan->actions,
				$skillResults,
				$newStep,
				$plan->usage
			);

			return $this->pauseOnLimit(
				$result,
				$task,
				$newStep,
				$maxIterations,
				$countStep
			);
		}

		if ($plan->modeRequest !== null) {
			return $this->finalizer->waiting(
				$task,
				$plan->actions,
				$plan->modeRequest,
				$newStep,
				$plan->usage
			);
		}

		$question = $this->findQuestion($plan->actions, $mode);

		if ($question !== null) {
			return $this->finalizer->question(
				$task,
				$plan->actions,
				$question,
				$newStep,
				$plan->usage
			);
		}

		$outcome = $this->executor->executeTaskActions(
			$conversation,
			$task,
			$userId,
			$plan->actions,
			$mode
		);

		if ($outcome->pending !== null) {
			return $this->finalizer->pending(
				$task,
				$plan->actions,
				$outcome->pending,
				$newStep,
				$plan->usage,
				$outcome->toolResults
			);
		}

		$result = $this->finalizer->complete(
			$task,
			$plan->actions,
			$outcome,
			$newStep,
			$mode,
			$plan->usage,
			$isNewTask
		);

		return $this->pauseOnLimit(
			$result,
			$task,
			$newStep,
			$maxIterations,
			$countStep
		);
	}

	/**
	 * Check the step contains a call to an unregistered command.
	 *
	 * @param list<Action> $actions
	 * @return bool
	 */
	private function hasUnknownCalls(array $actions): bool
	{
		foreach ($actions as $action) {
			if ($this->executor->isUnknownCall($action)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Pause the task when the step limit is reached.
	 * @return StepResult
	 */
	private function pauseOnLimit(
		StepResult $result,
		Task $task,
		int $step,
		int $maxIterations,
		bool $countStep,
	): StepResult {
		if (
			$countStep
			&& $result->task->status === TaskStore::STATUS_RUNNING
			&& $step >= $maxIterations
		) {
			return $this->finalizer->paused($task, $maxIterations, $step);
		}

		return $result;
	}

	/**
	 * Restore tool calls of the current step from their stored messages.
	 *
	 * @param list<string> $ids
	 * @return list<Action>
	 */
	private function restoreQueuedActions(Conversation $conversation, array $ids): array
	{
		if ($ids === []) {
			return [];
		}

		$messages = [];

		foreach ($conversation->messages as $message) {
			if (
				$message->type === Action::TYPE_TOOL_CALL
				&& $message->toolCallId !== ''
				&& !isset($messages[$message->toolCallId])
			) {
				$messages[$message->toolCallId] = $message;
			}
		}

		$actions = [];

		foreach ($ids as $id) {
			$message = $messages[$id] ?? null;
			$content = $message === null ? [] : $message->content;
			$command = is_string($content['command'] ?? null) ? $content['command'] : '';

			$actions[] = new Action(
				Action::TYPE_TOOL_CALL,
				command: $command,
				arguments: is_array($content['arguments'] ?? null) ? $content['arguments'] : [],
				toolCallId: $id,
				comment: is_string($content['comment'] ?? null) ? $content['comment'] : '',
				title: is_string($content['title'] ?? null) ? $content['title'] : ''
			);
		}

		return $actions;
	}

	/**
	 * Find a question tool call that pauses the step.
	 *
	 * @param list<Action> $actions
	 * @return PendingQuestion|null
	 */
	private function findQuestion(array $actions, string $mode): ?PendingQuestion
	{
		if (count($actions) !== 1) {
			return null;
		}

		$action = $actions[0];

		if ($action->type !== Action::TYPE_TOOL_CALL || $action->command !== Question::ID) {
			return null;
		}

		try {
			return new PendingQuestion(
				$action->toolCallId,
				$mode,
				Question::normalize($action->arguments)
			);
		} catch (Throwable) {
			return null;
		}
	}

	/**
	 * Store the answer as a tool result of the question call.
	 *
	 * @param list<array<string, mixed>> $answers
	 * @return array<string, mixed>
	 */
	private function storeQuestionAnswer(
		int $conversationId,
		PendingQuestion $question,
		array $answers,
		string $provider = '',
		string $model = '',
	): array {
		$payload = [
			'command' => Question::ID,
			'command_title' => $this->executor->getCommandTitle(Question::ID),
			'ok' => true,
			'result' => ['answers' => $answers],
		];

		$this->store->addMessage(
			$conversationId,
			Store::ROLE_TOOL,
			Action::TYPE_TOOL_RESULT,
			$payload,
			$question->toolCallId,
			$provider,
			$model
		);

		return $payload;
	}

	/**
	 * Store an approval granted for the task or the conversation.
	 *
	 * @return void
	 */
	private function grantApproval(Conversation $conversation, Task $task, string $command, string $scope): void
	{
		if ($scope === self::SCOPE_TASK) {
			$approvals = $task->approvals;
			$approvals[] = $command;

			$this->tasks->update($task->id, [
				'APPROVALS' => Json::encode(array_values(array_unique($approvals))),
			]);

			return;
		}

		$approvals = $conversation->approvals;
		$approvals[] = $command;

		$this->store->update($conversation->id, [
			'APPROVALS' => Json::encode(array_values(array_unique($approvals))),
		]);
	}

	/**
	 * Validate image attachments of a user message.
	 *
	 * @param list<mixed> $images
	 * @throws InvalidArgumentException
	 * @return list<array{name: string, dataUrl: string, mode: string}>
	 */
	private function normalizeImages(array $images): array
	{
		if (count($images) > self::MAX_IMAGES) {
			throw new InvalidArgumentException(
				'No more than ' . self::MAX_IMAGES . ' images are allowed'
			);
		}

		$result = [];

		foreach ($images as $image) {
			$dataUrl = is_array($image) && is_string($image['dataUrl'] ?? null)
				? $image['dataUrl']
				: '';

			if (
				$dataUrl === ''
				|| strlen($dataUrl) > self::MAX_IMAGE_DATA_URL_LENGTH
				|| preg_match(self::IMAGE_DATA_URL_PATTERN, $dataUrl) !== 1
			) {
				throw new InvalidArgumentException('Invalid image attachment');
			}

			$name = is_string($image['name'] ?? null)
				? trim($image['name'])
				: '';
			$mode = is_string($image['mode'] ?? null) ? $image['mode'] : 'turn';

			if (!in_array($mode, ['turn', 'always'], true)) {
				$mode = 'turn';
			}

			$result[] = [
				'dataUrl' => $dataUrl,
				'mode' => $mode,
				'name' => $name === '' ? 'image' : mb_substr($name, 0, 120),
			];
		}

		return $result;
	}

	/**
	 * Get the iteration limit from the configuration.
	 * @return int
	 */
	private function getMaxIterations(): int
	{
		$value = $this->options->getGlobal(OptionRegistry::SYSTEM_MAX_ITERATIONS);

		if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
			return OptionRegistry::SYSTEM_MAX_ITERATIONS_DEFAULT;
		}

		return max(
			OptionRegistry::SYSTEM_MAX_ITERATIONS_MIN,
			min((int)$value, OptionRegistry::SYSTEM_MAX_ITERATIONS_MAX)
		);
	}
}
