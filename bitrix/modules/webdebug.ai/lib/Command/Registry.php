<?php

declare(strict_types=1);

namespace WD\AI\Command;

use InvalidArgumentException;
use Throwable;

use Bitrix\Main\Event as BxEvent;
use Bitrix\Main\EventManager as BxEventManager;

use WD\AI\Plugin\PluginRegistry;
use WD\AI\Support\File;
use WD\AI\Support\Reflection;

/**
 * Command registry.
 *
 * Commands are discovered from `lib/Command/**` by the command attributes.
 * Other modules can add commands with `register()`.
 */
final class Registry
{
	public const EVENT = 'OnCollectCommands';

	/** @var array<string, AbstractCommand>|null */
	private ?array $commands = null;

	public function __construct(
		private readonly ?PluginRegistry $plugins = null,
	) {
	}

	/**
	 * Get all registered commands keyed by ID.
	 * @return array<string, AbstractCommand>
	 */
	public function getAll(): array
	{
		if ($this->commands === null) {
			$this->commands = $this->discover();
			$this->dispatchCollect();
			$this->mergePluginCommands();
		}

		return $this->commands ?? [];
	}

	/**
	 * Get a command by ID.
	 * @return AbstractCommand|null
	 */
	public function get(string $id): ?AbstractCommand
	{
		return $this->getAll()[$id] ?? null;
	}

	/**
	 * Register an external command.
	 *
	 * @throws InvalidArgumentException
	 * @return void
	 */
	public function register(AbstractCommand $command): void
	{
		$attribute = CommandAttribute::of($command);
		$commands = $this->getAll();

		if (isset($commands[$attribute->id])) {
			throw new InvalidArgumentException("Command `{$attribute->id}` is already registered.");
		}

		$commands[$attribute->id] = $command;
		$commands = $this->sortCommands($commands);

		$this->commands = $commands;
	}

	/**
	 * Merge commands contributed by plugins.
	 *
	 * @return void
	 */
	private function mergePluginCommands(): void
	{
		if ($this->plugins === null || $this->commands === null) {
			return;
		}

		$commands = $this->commands;

		foreach ($this->plugins->getCommands() as $command) {
			try {
				$adapter = new PluginCommandAdapter($command);
				$id = CommandAttribute::of($adapter)->id;
			} catch (Throwable $error) {
				$this->logError($error);
				continue;
			}

			if (isset($commands[$id])) {
				$this->logMessage("Command `{$id}` is already declared by the module.");
				continue;
			}

			$commands[$id] = $adapter;
		}

		$this->commands = $this->sortCommands($commands);
	}

	/**
	 * Let other modules register their commands.
	 *
	 * @return void
	 */
	private function dispatchCollect(): void
	{
		if (!class_exists(BxEventManager::class)) {
			return;
		}

		$moduleId = defined('WD_AI') ? (string)WD_AI : basename(dirname(__DIR__));
		$event = new BxEvent($moduleId, self::EVENT, ['registry' => $this]);

		BxEventManager::getInstance()->send($event);
	}

	/**
	 * Get used command groups.
	 * @return list<string>
	 */
	public function getGroups(): array
	{
		$groups = [];

		foreach ($this->getAll() as $command) {
			$groups[CommandAttribute::of($command)->group] = true;
		}

		$result = array_keys($groups);
		sort($result);

		return $result;
	}

	/**
	 * Get the command catalog for the API and the AI provider.
	 * @return list<array<string, mixed>>
	 */
	public function getCatalog(): array
	{
		$catalog = [];

		foreach ($this->getAll() as $command) {
			$catalog[] = $this->describe($command);
		}

		return $catalog;
	}

	/**
	 * Describe one command.
	 * @return array<string, mixed>
	 */
	public function describe(AbstractCommand $command): array
	{
		$attribute = CommandAttribute::of($command);

		return [
			'description' => $command->getDescription(),
			'group' => $attribute->group,
			'id' => $attribute->id,
			'mutating' => $command->isMutating(),
			'parameters' => $command->getParameters(),
			'result' => $command->getResult(),
			'title' => $command->getTitle(),
		];
	}

	/**
	 * Find commands declared in the module.
	 *
	 * @throws InvalidArgumentException
	 * @return array<string, AbstractCommand>
	 */
	private function discover(): array
	{
		$files = File::findFiles(__DIR__, 'php');

		foreach ($files as $file) {
			require_once $file;
		}

		$commands = [];

		foreach (Reflection::getChildrenClasses(AbstractCommand::class) as $class) {
			$filename = Reflection::getClassFilename($class);

			if ($filename === null || !in_array($filename, $files, true)) {
				continue;
			}

			if (is_a($class, CommandAttributeProviderInterface::class, true)) {
				continue;
			}

			/** @var AbstractCommand $command */
			$command = new $class();
			$attribute = CommandAttribute::of($command);

			if (isset($commands[$attribute->id])) {
				throw new InvalidArgumentException("Command `{$attribute->id}` is declared twice.");
			}

			$commands[$attribute->id] = $command;
		}

		return $this->sortCommands($commands);
	}

	private function logError(Throwable $error): void
	{
		$this->logMessage($error->getMessage());
	}

	private function logMessage(string $message): void
	{
		if (function_exists('AddMessage2Log')) {
			\AddMessage2Log($message, 'webdebug.ai.plugins');
		}
	}

	/**
	 * Sort commands by identifier.
	 *
	 * @param array<string, AbstractCommand> $commands
	 * @return array<string, AbstractCommand>
	 */
	private function sortCommands(array $commands): array
	{
		ksort($commands, SORT_STRING);

		return $commands;
	}
}
