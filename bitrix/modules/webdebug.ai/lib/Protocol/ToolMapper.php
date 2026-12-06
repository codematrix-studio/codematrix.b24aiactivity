<?php

declare(strict_types=1);

namespace WD\AI\Protocol;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\Registry;
use WD\AI\Localization\Loc;

/**
 * Converts the command catalog to provider tool definitions and back.
 *
 * OpenAI allows only `[a-zA-Z0-9_-]` in function names, while command IDs use
 * `group:action` and may contain hyphens. The name is therefore encoded by
 * replacing `:` and `.` with `__`, and `-` with `_`. It is decoded by matching
 * the catalog.
 */
final class ToolMapper
{
	private const MAX_NAME_LENGTH = 64;

	private const SEPARATOR = '__';

	/**
	 * Sentinel emitted by some providers when the model calls no tool.
	 */
	public const NOOP_TOOL = '__noop';

	/**
	 * Synthetic native tool that requests a mode switch.
	 */
	public const MODE_TOOL = 'switch_mode';

	public function __construct(
		private readonly Registry $registry,
	) {
	}

	/**
	 * Encode a command ID to a tool name.
	 * @return string
	 */
	public static function encode(string $commandId): string
	{
		$name = str_replace([':', '.'], self::SEPARATOR, $commandId);
		$name = str_replace('-', '_', $name);

		return mb_substr($name, 0, self::MAX_NAME_LENGTH);
	}

	/**
	 * Get tool definitions available in the mode.
	 *
	 * Mutating commands are not offered in the plan mode.
	 *
	 * @param string $mode
	 * @param list<string>|null $enabledIds Command IDs allowed for the user, null means all
	 * @return list<array<string, mixed>>
	 */
	public function getTools(string $mode, ?array $enabledIds = null): array
	{
		$tools = [$this->modeTool()];

		foreach ($this->registry->getAll() as $id => $command) {
			if ($enabledIds !== null && !in_array($id, $enabledIds, true)) {
				continue;
			}

			if ($command->isMutating() && $mode !== AbstractCommand::MODE_ACTION) {
				continue;
			}

			$parameters = $this->withComment($command->getParameters());
			$name = self::encode($id);

			$tools[] = [
				'function' => [
					'description' => $this->describe($command, $name, $parameters),
					'name' => $name,
					'parameters' => $parameters,
				],
				'type' => 'function',
			];
		}

		return $tools;
	}

	/**
	 * Build the synthetic tool that requests a mode switch.
	 *
	 * @return array<string, mixed>
	 */
	private function modeTool(): array
	{
		$parameters = $this->withComment([
			'properties' => [
				'message' => [
					'description' => (string)Loc::getMessage('MODE_MESSAGE_DESCRIPTION', class: self::class),
					'type' => 'string',
				],
				'mode' => [
					'description' => (string)Loc::getMessage('MODE_VALUE_DESCRIPTION', class: self::class),
					'enum' => ['plan', 'action'],
					'type' => 'string',
				],
			],
			'required' => ['message', 'mode'],
			'type' => 'object',
		]);

		return [
			'function' => [
				'description' => (string)Loc::getMessage('MODE_TOOL_DESCRIPTION', class: self::class)
					. "\n\n" . $this->signature(self::MODE_TOOL, $parameters),
				'name' => self::MODE_TOOL,
				'parameters' => $parameters,
			],
			'type' => 'function',
		];
	}

	/**
	 * Build a tool description with a Python-like call signature.
	 *
	 * @param array<string, mixed> $parameters
	 */
	private function describe(AbstractCommand $command, string $name, array $parameters): string
	{
		$description = trim($command->getDescription());
		$signature = $this->signature($name, $parameters);

		return $description === ''
			? $signature
			: $description . "\n\n" . $signature;
	}

	/**
	 * @param array<string, mixed> $schema
	 */
	private function signature(string $name, array $schema): string
	{
		$properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
		$required = is_array($schema['required'] ?? null) ? $schema['required'] : [];
		$mandatory = [];
		$optional = [];

		foreach ($properties as $propertyName => $property) {
			if (!is_array($property)) {
				continue;
			}

			$part = $propertyName . ': ' . $this->type($property);

			if (in_array($propertyName, $required, true)) {
				$mandatory[] = $part;
			} else {
				$optional[] = $part . ' = null';
			}
		}

		$arguments = array_merge($mandatory, $optional);

		return 'Call: ' . $name . '(' . implode(', ', $arguments) . ') -> object';
	}

	/**
	 * @param array<string, mixed> $property
	 */
	private function type(array $property): string
	{
		$type = $property['type'] ?? 'mixed';

		if ($type === 'array') {
			$items = is_array($property['items'] ?? null) ? $property['items'] : [];
			$itemType = is_string($items['type'] ?? null) ? $items['type'] : 'mixed';

			return 'array<' . $itemType . '>';
		}

		return is_string($type) ? $type : 'mixed';
	}

	/**
	 * Add the required `comment` and `title` arguments to a command schema.
	 *
	 * @param array<string, mixed> $parameters
	 * @return array<string, mixed>
	 */
	private function withComment(array $parameters): array
	{
		$properties = is_array($parameters['properties'] ?? null)
			? $parameters['properties']
			: [];

		$properties['comment'] = [
			'description' => (string)Loc::getMessage('COMMENT_DESCRIPTION', class: self::class),
			'maxLength' => 120,
			'minLength' => 1,
			'type' => 'string',
		];
		$properties['title'] = [
			'description' => (string)Loc::getMessage('TITLE_DESCRIPTION', class: self::class),
			'maxLength' => 120,
			'minLength' => 1,
			'type' => 'string',
		];
		$required = is_array($parameters['required'] ?? null)
			? $parameters['required']
			: [];
		$required[] = 'comment';
		$required[] = 'title';

		$parameters['properties'] = $properties;
		$parameters['required'] = array_values(array_unique($required));
		$parameters['type'] = 'object';

		return $parameters;
	}

	/**
	 * Resolve a tool name back to a command ID.
	 * @return string|null
	 */
	public function resolve(string $toolName): ?string
	{
		foreach ($this->registry->getAll() as $id => $command) {
			if (self::encode($id) === $toolName) {
				return $id;
			}
		}

		return null;
	}

	/**
	 * Check the command ID is registered.
	 * @return bool
	 */
	public function hasCommand(string $commandId): bool
	{
		return $this->registry->get($commandId) !== null;
	}
}
