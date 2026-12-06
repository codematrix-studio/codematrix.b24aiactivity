<?php

declare(strict_types=1);

namespace WD\AI\Command;

use WD\AI\Localization\Loc;

/**
 * Builds the command section of the system prompt.
 *
 * The factual part is generated from the command metadata and JSON Schema, so
 * it cannot drift from the implementation. Commands add practical advice with
 * `getHints()` and `getExample()`.
 */
final class PromptCatalog
{
	private const GROUP_ORDER = [
		'commands',
		'iblock',
		'catalog',
		'sale',
		'main',
		'diag',
		'question',
		'highloadblock',
		'file',
		'directory',
		'php',
		'http',
		'skill',
		'docs',
	];

	/**
	 * @param Registry $registry Command registry
	 */
	public function __construct(
		private readonly Registry $registry,
	) {
	}

	/**
	 * Build the command catalog for the system prompt.
	 *
	 * Native tool providers receive full schemas separately, so the prompt only
	 * needs a compact catalog. Non-native providers receive parameter details.
	 *
	 * @param string $mode Current mode
	 * @param list<string>|null $enabledIds Command IDs allowed for the user, null means all
	 * @param bool $detailed Include all parameters and nested fields
	 * @return string
	 */
	public function build(string $mode, ?array $enabledIds = null, bool $detailed = false): string
	{
		$commands = $this->getAvailable($mode, $enabledIds);

		if ($commands === []) {
			return $this->loc('NO_COMMANDS');
		}

		$groups = [];

		foreach ($commands as $id => $command) {
			$groups[CommandAttribute::of($command)->group][$id] = $command;
		}

		$titles = $this->groupTitles();
		$hints = $this->groupHints();

		$lines = [
			$this->loc('HEADER_COMMANDS'),
			$this->loc('RULES_TITLE'),
			$this->loc('RULE_IDS'),
			$this->loc('RULE_READ_BEFORE'),
			$this->loc('RULE_MUTATING'),
			$this->loc('RULE_ERROR'),
			$this->loc('RULE_USE_COMMANDS'),
			$this->loc('RULE_COMMENT'),
		];

		foreach ($this->orderGroups(array_keys($groups)) as $group) {
			$title = $titles[$group] ?? $group;

			$lines[] = '';
			$lines[] = "### {$title} (`{$group}`)";

			foreach ($hints[$group] ?? [] as $hint) {
				$lines[] = "- {$hint}";
			}

			foreach ($groups[$group] as $id => $command) {
				$lines[] = '';
				array_push($lines, ...$this->describeCommand($id, $command, $detailed));
			}
		}

		return implode("\n", $lines);
	}

	/**
	 * Build the compact command list for the system prompt.
	 *
	 * Only command IDs and titles are included; descriptions, schemas, hints and
	 * examples live in the `commands` skill and are loaded on demand.
	 *
	 * @param list<string>|null $enabledIds Command IDs allowed for the user, null means all
	 * @return string
	 */
	public function buildList(?array $enabledIds = null): string
	{
		$always = [];
		$action = [];

		foreach ($this->registry->getAll() as $id => $command) {
			if ($enabledIds !== null && !in_array($id, $enabledIds, true)) {
				continue;
			}

			if ($command->isMutating()) {
				$action[$id] = $command;
			} else {
				$always[$id] = $command;
			}
		}

		if ($always === [] && $action === []) {
			return $this->loc('NO_COMMANDS');
		}

		$lines = [$this->loc('HEADER_COMMANDS')];

		if ($always !== []) {
			$lines[] = '';
			$lines[] = $this->loc('HEADER_ALWAYS');

			foreach ($always as $id => $command) {
				$lines[] = "- `{$id}` — {$command->getTitle()}";
			}
		}

		if ($action !== []) {
			$lines[] = '';
			$lines[] = $this->loc('HEADER_ACTION_ONLY');

			foreach ($action as $id => $command) {
				$lines[] = "- `{$id}` — {$command->getTitle()}";
			}
		}

		return implode("\n", $lines);
	}

	/**
	 * Build detailed documentation for one command group.
	 *
	 * @param list<string>|null $enabledIds
	 */
	public function buildGroup(string $group, ?array $enabledIds = null): string
	{
		$commands = array_filter(
			$this->getAvailable(AbstractCommand::MODE_ACTION, $enabledIds),
			static fn(AbstractCommand $command): bool => CommandAttribute::of($command)->group === $group
		);

		if ($commands === []) {
			return $this->loc('NO_COMMANDS');
		}

		$titles = $this->groupTitles();
		$hints = $this->groupHints();
		$lines = ['### ' . ($titles[$group] ?? $group) . ' (`' . $group . '`)'];

		foreach ($hints[$group] ?? [] as $hint) {
			$lines[] = '- ' . $hint;
		}

		foreach ($commands as $id => $command) {
			$lines[] = '';
			array_push($lines, ...$this->describeCommand($id, $command, true));
		}

		return implode("\n", $lines);
	}

	public function getGroupTitle(string $group): string
	{
		$titles = $this->groupTitles();

		return $titles[$group] ?? $group;
	}

	/**
	 * Build a compact list of command groups.
	 */
	public function buildGroupList(): string
	{
		$groups = [];

		foreach ($this->registry->getAll() as $command) {
			$group = CommandAttribute::of($command)->group;

			if ($group !== '') {
				$groups[$group] = true;
			}
		}

		$titles = $this->groupTitles();
		$lines = [];

		foreach ($this->orderGroups(array_keys($groups)) as $group) {
			$lines[] = '- `' . $group . '` — ' . ($titles[$group] ?? $group);
		}

		return implode("\n", $lines);
	}

	/**
	 * @param string $mode
	 * @param list<string>|null $enabledIds
	 * @return array<string, AbstractCommand>
	 */
	private function getAvailable(string $mode, ?array $enabledIds): array
	{
		$result = [];

		foreach ($this->registry->getAll() as $id => $command) {
			if ($enabledIds !== null && !in_array($id, $enabledIds, true)) {
				continue;
			}

			if ($command->isMutating() && $mode !== AbstractCommand::MODE_ACTION) {
				continue;
			}

			$result[$id] = $command;
		}

		return $result;
	}

	/**
	 * @param list<string> $groups
	 * @return list<string>
	 */
	private function orderGroups(array $groups): array
	{
		$ordered = [];

		foreach (self::GROUP_ORDER as $group) {
			if (in_array($group, $groups, true)) {
				$ordered[] = $group;
			}
		}

		$rest = array_values(array_diff($groups, $ordered));
		sort($rest);

		return array_merge($ordered, $rest);
	}

	/**
	 * @return array<string, string>
	 */
	private function groupTitles(): array
	{
		return [
			'catalog' => $this->loc('GROUP_TITLE_CATALOG'),
			'commands' => $this->loc('GROUP_TITLE_COMMANDS'),
			'docs' => $this->loc('GROUP_TITLE_DOCS'),
			'file' => $this->loc('GROUP_TITLE_FILE'),
			'php' => $this->loc('GROUP_TITLE_PHP'),
			'directory' => $this->loc('GROUP_TITLE_DIRECTORY'),
			'highloadblock' => $this->loc('GROUP_TITLE_HIGHLOADBLOCK'),
			'http' => $this->loc('GROUP_TITLE_HTTP'),
			'iblock' => $this->loc('GROUP_TITLE_IBLOCK'),
			'main' => $this->loc('GROUP_TITLE_MAIN'),
			'diag' => $this->loc('GROUP_TITLE_DIAG'),
			'question' => $this->loc('GROUP_TITLE_QUESTION'),
			'sale' => $this->loc('GROUP_TITLE_SALE'),
			'skill' => $this->loc('GROUP_TITLE_SKILL'),
		];
	}

	/**
	 * @return array<string, list<string>>
	 */
	private function groupHints(): array
	{
		return [
			'commands' => [
				$this->loc('GROUP_HINT_COMMANDS_1'),
				$this->loc('GROUP_HINT_COMMANDS_2'),
			],
			'catalog' => [
				$this->loc('GROUP_HINT_CATALOG_1'),
				$this->loc('GROUP_HINT_CATALOG_2'),
				$this->loc('GROUP_HINT_CATALOG_3'),
				$this->loc('GROUP_HINT_CATALOG_4'),
			],
			'docs' => [
				$this->loc('GROUP_HINT_DOCS_1'),
				$this->loc('GROUP_HINT_DOCS_2'),
				$this->loc('GROUP_HINT_DOCS_3'),
				$this->loc('GROUP_HINT_DOCS_4'),
			],
			'file' => [
				$this->loc('GROUP_HINT_FILE_1'),
				$this->loc('GROUP_HINT_FILE_2'),
				$this->loc('GROUP_HINT_FILE_3'),
				$this->loc('GROUP_HINT_FILE_7'),
				$this->loc('GROUP_HINT_FILE_8'),
				$this->loc('GROUP_HINT_FILE_9'),
				$this->loc('GROUP_HINT_FILE_11'),
				$this->loc('GROUP_HINT_FILE_12'),
				$this->loc('GROUP_HINT_FILE_13'),
				$this->loc('GROUP_HINT_FILE_14'),
				$this->loc('GROUP_HINT_FILE_15'),
				$this->loc('GROUP_HINT_FILE_16'),
				$this->loc('GROUP_HINT_FILE_17'),
				$this->loc('GROUP_HINT_FILE_18'),
			],
			'php' => [
				$this->loc('GROUP_HINT_PHP_1'),
				$this->loc('GROUP_HINT_PHP_2'),
			],
			'directory' => [
				$this->loc('GROUP_HINT_FILE_1'),
				$this->loc('GROUP_HINT_FILE_4'),
				$this->loc('GROUP_HINT_FILE_5'),
				$this->loc('GROUP_HINT_FILE_6'),
				$this->loc('GROUP_HINT_FILE_7'),
				$this->loc('GROUP_HINT_FILE_10'),
			],
			'highloadblock' => [
				$this->loc('GROUP_HINT_HIGHLOADBLOCK_1'),
				$this->loc('GROUP_HINT_HIGHLOADBLOCK_2'),
				$this->loc('GROUP_HINT_HIGHLOADBLOCK_3'),
			],
			'http' => [
				$this->loc('GROUP_HINT_HTTP_1'),
				$this->loc('GROUP_HINT_HTTP_2'),
				$this->loc('GROUP_HINT_HTTP_3'),
				$this->loc('GROUP_HINT_HTTP_4'),
			],
			'iblock' => [
				$this->loc('GROUP_HINT_IBLOCK_1'),
				$this->loc('GROUP_HINT_IBLOCK_2'),
				$this->loc('GROUP_HINT_IBLOCK_3'),
				$this->loc('GROUP_HINT_IBLOCK_4'),
				$this->loc('GROUP_HINT_IBLOCK_5'),
			],
			'main' => [
				$this->loc('GROUP_HINT_MAIN_1'),
				$this->loc('GROUP_HINT_MAIN_2'),
				$this->loc('GROUP_HINT_MAIN_3'),
				$this->loc('GROUP_HINT_MAIN_4'),
				$this->loc('GROUP_HINT_MAIN_5'),
				$this->loc('GROUP_HINT_MAIN_6'),
				$this->loc('GROUP_HINT_MAIN_7'),
			],
			'diag' => [
				$this->loc('GROUP_HINT_MAIN_9'),
				$this->loc('GROUP_HINT_MAIN_14'),
				$this->loc('GROUP_HINT_DIAG_1'),
			],
			'sale' => [
				$this->loc('GROUP_HINT_SALE_1'),
				$this->loc('GROUP_HINT_SALE_2'),
				$this->loc('GROUP_HINT_SALE_3'),
				$this->loc('GROUP_HINT_SALE_4'),
				$this->loc('GROUP_HINT_SALE_5'),
				$this->loc('GROUP_HINT_SALE_6'),
				$this->loc('GROUP_HINT_SALE_7'),
				$this->loc('GROUP_HINT_SALE_8'),
			],
		];
	}

	/**
	 * @return list<string>
	 */
	private function describeCommand(string $id, AbstractCommand $command, bool $detailed): array
	{
		$access = $command->isMutating()
			? $this->loc('ACCESS_MUTATING')
			: $this->loc('ACCESS_READONLY');
		$lines = ["#### `{$id}` — {$command->getTitle()} ({$access})"];
		$description = trim($command->getDescription());

		if ($description !== '') {
			$lines[] = $description;
		}

		$lines = array_merge($lines, $this->describeParameters($command->getParameters(), $detailed));

		$hints = $command->getHints();

		if ($hints !== []) {
			$lines[] = $this->loc('TIPS');

			foreach ($hints as $hint) {
				$lines[] = "- {$hint}";
			}
		}

		$example = $command->getExample();

		if ($example !== null && $detailed) {
			$lines[] = $this->loc('EXAMPLE') . $this->encode([
				'command' => $id,
				'arguments' => $example + ['comment' => $this->loc('COMMENT_SHORT') . $command->getTitle()],
			]);
		}

		return $lines;
	}

	/**
	 * @param array<string, mixed> $schema
	 * @return list<string>
	 */
	private function describeParameters(array $schema, bool $detailed): array
	{
		$properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];

		if ($properties === []) {
			return [$this->loc('PARAMS_NONE')];
		}

		$required = is_array($schema['required'] ?? null) ? $schema['required'] : [];

		if (!$detailed) {
			$parts = [];

			foreach ($required as $name) {
				$property = is_array($properties[$name] ?? null) ? $properties[$name] : [];
				$parts[] = "`{$name}` (" . $this->formatType($property['type'] ?? null) . ')';
			}

			$parts[] = '`comment`';

			return [$this->loc('REQUIRED_PARAMS') . implode(', ', $parts) . '.'];
		}

		$lines = [$this->loc('PARAMS')];

		foreach ($properties as $name => $property) {
			if (!is_array($property)) {
				continue;
			}

			$lines[] = $this->formatParameter(
				(string)$name,
				$property,
				in_array($name, $required, true)
			);

			$lines = array_merge($lines, $this->describeNested($property, '  '));
		}

		$lines[] = $this->loc('COMMENT_NOTE');

		return $lines;
	}

	/**
	 * @param array<string, mixed> $property
	 * @return list<string>
	 */
	private function describeNested(array $property, string $indent): array
	{
		$properties = is_array($property['properties'] ?? null) ? $property['properties'] : [];

		if ($properties === []) {
			return [];
		}

		$required = is_array($property['required'] ?? null) ? $property['required'] : [];
		$lines = [];

		foreach ($properties as $name => $child) {
			if (!is_array($child)) {
				continue;
			}

			$lines[] = $this->formatParameter(
				(string)$name,
				$child,
				in_array($name, $required, true),
				$indent
			);
		}

		return $lines;
	}

	/**
	 * @param array<string, mixed> $property
	 */
	private function formatParameter(
		string $name,
		array $property,
		bool $required,
		string $indent = '',
	): string {
		$type = $this->formatType($property['type'] ?? null);
		$flags = [
			$type,
			$required ? $this->loc('REQUIRED') : $this->loc('OPTIONAL'),
		];

		if (array_key_exists('default', $property)) {
			$flags[] = $this->loc('DEFAULT') . $this->formatValue($property['default']);
		}

		$enum = is_array($property['enum'] ?? null) ? $property['enum'] : [];

		if ($enum !== []) {
			$flags[] = $this->loc('ENUM') . implode(', ', array_map(
				fn(mixed $value): string => $this->formatValue($value),
				array_slice($enum, 0, 10)
			));
		}

		$description = trim((string)($property['description'] ?? ''));
		$line = "{$indent}- `{$name}` (" . implode(', ', $flags) . ')';

		if ($description !== '') {
			$line .= " — {$description}";
		}

		return $line;
	}

	private function formatType(mixed $type): string
	{
		if (is_array($type)) {
			return implode('|', array_map('strval', $type));
		}

		return is_string($type) && $type !== '' ? $type : 'any';
	}

	private function formatValue(mixed $value): string
	{
		if (is_bool($value)) {
			return $value ? 'true' : 'false';
		}

		if ($value === null) {
			return 'null';
		}

		if (is_scalar($value)) {
			return (string)$value;
		}

		$encoded = $this->encode($value);

		return mb_strlen($encoded) > 60 ? mb_substr($encoded, 0, 60) . '…' : $encoded;
	}

	/**
	 * @param array<string, mixed>|list<mixed> $value
	 */
	private function encode(array $value): string
	{
		$encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

		return is_string($encoded) ? $encoded : '';
	}

	/**
	 * Get a lang message of the class.
	 *
	 * @param array<string, scalar|null>|null $replace
	 * @return string
	 */
	private function loc(string $key, ?array $replace = null): string
	{
		return (string)Loc::getMessage($key, $replace, class: static::class);
	}
}
