<?php

declare(strict_types=1);

namespace WD\AI\Setting;

use InvalidArgumentException;

use WD\AI\Http\UrlGuard;
use WD\AI\Localization\Loc;
use WD\AI\Plugin\PluginRegistry;

/**
 * Available options with types for the frontend.
 *
 * Options without `global` are stored per user. Global options are stored with
 * `USER_ID = NULL` and may be changed by administrators only.
 */
final class OptionRegistry
{
	public const INTEGRATION = 'integration';

	public const LAST_SITE_ID = 'last_site_id';

	public const SEND_KEY = 'send_key';

	public const SIDEBAR_HISTORY_VISIBLE = 'sidebar_history_visible';

	public const PERMISSIONS_SHOW_TITLES = 'permissions_show_titles';

	public const EXPAND_FULLSCREEN = 'expand_fullscreen';

	public const SYSTEM_PROMPT = 'system_prompt';

	public const STORAGE_PATH = 'storage_path';

	public const KNOWLEDGE_LEVEL = 'knowledge_level';

	public const HOTKEYS = 'hotkeys';

	public const PROXY_ENABLED = 'proxy_enabled';

	public const PROXY_TYPE = 'proxy_type';

	public const PROXY_HOST = 'proxy_host';

	public const PROXY_PORT = 'proxy_port';

	public const PROXY_USER = 'proxy_user';

	public const PROXY_PASSWORD = 'proxy_password';

	public const SYSTEM_CONFIRM = 'system_confirm';

	public const SYSTEM_MAX_ITERATIONS = 'system_max_iterations';

	public const SYSTEM_MAX_ITERATIONS_DEFAULT = 100;

	public const SYSTEM_MAX_ITERATIONS_MIN = 1;

	public const SYSTEM_MAX_ITERATIONS_MAX = 1000;

	public const SKILLS_MAX_CHARS = 'skills_max_chars';

	public const SKILLS_MAX_LOAD = 'skills_max_load';

	public const OUTBOUND_ALLOWED_HOSTS = 'outbound_allowed_hosts';

	private const HOTKEYS_DEFAULT = [
		'debug' => 'Alt+F12',
		'expand' => 'Alt+F11',
		'focus_input' => 'Alt+E',
		'history' => 'Alt+H',
		'menu' => 'Alt+M',
		'new_chat' => 'Alt+N',
		'outline' => 'Alt+1',
		'permissions' => 'Alt+4',
		'search' => 'Alt+F',
		'settings' => 'Alt+F10',
		'skills' => 'Alt+3',
		'switch_mode' => 'Shift+Tab',
		'tab_next' => 'Alt+ArrowRight',
		'tab_prev' => 'Alt+ArrowLeft',
		'tasks' => 'Alt+2',
	];

	/**
	 * Get option definitions keyed by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function getDefinitions(?PluginRegistry $plugins = null): array
	{
		$definitions = [
			self::INTEGRATION => [
				'default' => '',
				'title' => Loc::getMessage('TITLE_INTEGRATION', class: static::class),
				'type' => 'string',
			],
			self::LAST_SITE_ID => [
				'default' => '',
				'title' => Loc::getMessage('TITLE_LAST_SITE_ID', class: static::class),
				'type' => 'string',
			],
			self::SYSTEM_PROMPT => [
				'default' => Loc::getMessage('SYSTEM_PROMPT_DEFAULT', class: static::class),
				'title' => Loc::getMessage('SYSTEM_PROMPT_TITLE', class: static::class),
				'type' => 'string',
			],
			self::STORAGE_PATH => [
				'default' => '',
				'global' => true,
				'title' => Loc::getMessage('TITLE_STORAGE_PATH', class: static::class),
				'type' => 'string',
			],
			self::KNOWLEDGE_LEVEL => [
				'default' => '',
				'title' => Loc::getMessage('TITLE_KNOWLEDGE_LEVEL', class: static::class),
				'type' => 'enum',
				'values' => ['', 'developer', 'simple', 'beginner'],
			],
			self::SEND_KEY => [
				'default' => 'enter',
				'title' => Loc::getMessage('TITLE_SEND_KEY', class: static::class),
				'type' => 'enum',
				'values' => ['enter', 'ctrl_enter'],
			],
			self::SIDEBAR_HISTORY_VISIBLE => [
				'default' => true,
				'title' => Loc::getMessage('TITLE_SIDEBAR_HISTORY_VISIBLE', class: static::class),
				'type' => 'bool',
			],
			self::PERMISSIONS_SHOW_TITLES => [
				'default' => false,
				'title' => Loc::getMessage('TITLE_PERMISSIONS_SHOW_TITLES', class: static::class),
				'type' => 'bool',
			],
			self::EXPAND_FULLSCREEN => [
				'default' => false,
				'title' => Loc::getMessage('TITLE_EXPAND_FULLSCREEN', class: static::class),
				'type' => 'bool',
			],
			self::HOTKEYS => [
				'default' => self::HOTKEYS_DEFAULT,
				'title' => Loc::getMessage('TITLE_HOTKEYS', class: static::class),
				'type' => 'json',
			],
			self::PROXY_ENABLED => [
				'default' => false,
				'global' => true,
				'title' => Loc::getMessage('TITLE_PROXY_ENABLED', class: static::class),
				'type' => 'bool',
			],
			self::PROXY_TYPE => [
				'default' => 'http',
				'global' => true,
				'title' => Loc::getMessage('TITLE_PROXY_TYPE', class: static::class),
				'type' => 'enum',
				'values' => ['http', 'https', 'socks5'],
			],
			self::PROXY_HOST => [
				'default' => '',
				'global' => true,
				'title' => Loc::getMessage('TITLE_PROXY_HOST', class: static::class),
				'type' => 'string',
			],
			self::PROXY_PORT => [
				'default' => 8080,
				'global' => true,
				'title' => Loc::getMessage('TITLE_PROXY_PORT', class: static::class),
				'type' => 'int',
			],
			self::PROXY_USER => [
				'default' => '',
				'global' => true,
				'title' => Loc::getMessage('TITLE_PROXY_USER', class: static::class),
				'type' => 'string',
			],
			self::PROXY_PASSWORD => [
				'default' => '',
				'global' => true,
				'secret' => true,
				'title' => Loc::getMessage('TITLE_PROXY_PASSWORD', class: static::class),
				'type' => 'string',
			],
			self::SYSTEM_CONFIRM => [
				'default' => 'writes',
				'global' => true,
				'title' => Loc::getMessage('TITLE_SYSTEM_CONFIRM', class: static::class),
				'type' => 'string',
			],
			self::SYSTEM_MAX_ITERATIONS => [
				'default' => self::SYSTEM_MAX_ITERATIONS_DEFAULT,
				'global' => true,
				'max' => self::SYSTEM_MAX_ITERATIONS_MAX,
				'min' => self::SYSTEM_MAX_ITERATIONS_MIN,
				'title' => Loc::getMessage('TITLE_SYSTEM_MAX_ITERATIONS', class: static::class),
				'type' => 'int',
			],
			self::SKILLS_MAX_CHARS => [
				'default' => 60000,
				'global' => true,
				'title' => Loc::getMessage('TITLE_SKILLS_MAX_CHARS', class: static::class),
				'type' => 'int',
			],
			self::SKILLS_MAX_LOAD => [
				'default' => 5,
				'global' => true,
				'title' => Loc::getMessage('TITLE_SKILLS_MAX_LOAD', class: static::class),
				'type' => 'int',
			],
			self::OUTBOUND_ALLOWED_HOSTS => [
				'default' => [],
				'global' => true,
				'title' => Loc::getMessage('TITLE_OUTBOUND_ALLOWED_HOSTS', class: static::class),
				'type' => 'list',
			],
		];

		if ($plugins !== null) {
			foreach ($plugins->getDefinitions() as $name => $definition) {
				$definitions[$name] ??= $definition;
			}
		}

		return $definitions;
	}

	/**
	 * Get definitions visible to the frontend.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function getClientDefinitions(bool $isAdmin, ?PluginRegistry $plugins = null): array
	{
		$result = [];

		foreach (self::getDefinitions($plugins) as $name => $definition) {
			if (($definition['secret'] ?? false) === true) {
				continue;
			}

			if (($definition['global'] ?? false) === true && !$isAdmin) {
				continue;
			}

			$result[$name] = $definition;
		}

		return $result;
	}

	/**
	 * Check the option is global.
	 * @return bool
	 */
	public static function isGlobal(string $name, ?PluginRegistry $plugins = null): bool
	{
		return (self::getDefinitions($plugins)[$name]['global'] ?? false) === true;
	}

	/**
	 * Check the option is secret.
	 * @return bool
	 */
	public static function isSecret(string $name, ?PluginRegistry $plugins = null): bool
	{
		return (self::getDefinitions($plugins)[$name]['secret'] ?? false) === true;
	}

	/**
	 * Get default values.
	 *
	 * @return array<string, mixed>
	 */
	public static function getDefaults(?PluginRegistry $plugins = null): array
	{
		$defaults = [];

		foreach (self::getDefinitions($plugins) as $name => $definition) {
			$defaults[$name] = $definition['default'] ?? null;
		}

		return $defaults;
	}

	/**
	 * Normalize an option value by its definition.
	 *
	 * @throws InvalidArgumentException
	 * @return mixed
	 */
	public static function normalize(string $name, mixed $value, ?PluginRegistry $plugins = null): mixed
	{
		$definitions = self::getDefinitions($plugins);

		if (!isset($definitions[$name])) {
			throw new InvalidArgumentException("Unknown option `{$name}`");
		}

		$definition = $definitions[$name];
		$type = (string)($definition['type'] ?? 'string');

		if ($type === 'bool') {
			return (bool)$value;
		}

		if ($type === 'int') {
			$int = (int)$value;

			if (isset($definition['min'])) {
				$int = max((int)$definition['min'], $int);
			}

			if (isset($definition['max'])) {
				$int = min((int)$definition['max'], $int);
			}

			return $int;
		}

		if ($type === 'json') {
			if (!is_array($value)) {
				throw new InvalidArgumentException("Option `{$name}` must be an object");
			}

			if ($name === self::HOTKEYS) {
				return self::normalizeHotkeys($value);
			}

			$result = [];

			foreach ($value as $key => $item) {
				if (is_string($key) && is_string($item) && trim($item) !== '') {
					$result[$key] = trim($item);
				}
			}

			return $result;
		}

		if ($type === 'list') {
			return self::normalizeHostList($name, $value);
		}

		if ($type === 'enum') {
			$values = is_array($definition['values'] ?? null) ? $definition['values'] : [];
			$value = (string)$value;

			if (!in_array($value, $values, true)) {
				throw new InvalidArgumentException("Invalid value for option `{$name}`");
			}

			return $value;
		}

		$value = (string)$value;

		return $name === self::SYSTEM_PROMPT ? trim($value) : $value;
	}

	/**
	 * Normalize a list of allowed host patterns.
	 *
	 * @param string $name
	 * @param mixed $value
	 * @throws InvalidArgumentException
	 * @return list<string>
	 */
	private static function normalizeHostList(string $name, mixed $value): array
	{
		if (!is_array($value)) {
			throw new InvalidArgumentException("Option `{$name}` must be a list");
		}

		$result = [];

		foreach ($value as $item) {
			if (!is_string($item)) {
				throw new InvalidArgumentException("Option `{$name}` must contain strings");
			}

			$host = strtolower(trim($item));

			if ($host === '') {
				continue;
			}

			$domain = str_starts_with($host, '*.') ? substr($host, 2) : $host;

			if (!UrlGuard::isHostName($domain)) {
				throw new InvalidArgumentException(
					"Option `{$name}` contains an invalid host `{$item}`"
				);
			}

			$result[$host] = $host;
		}

		return array_values($result);
	}

	/**
	 * Normalize and validate configured hotkeys.
	 *
	 * @param array<mixed> $hotkeys
	 * @throws InvalidArgumentException
	 * @return array<string, string>
	 */
	private static function normalizeHotkeys(array $hotkeys): array
	{
		$actions = array_keys(self::HOTKEYS_DEFAULT);
		$result = [];
		$used = [];

		foreach ($hotkeys as $action => $combo) {
			if (!is_string($action) || !in_array($action, $actions, true)) {
				throw new InvalidArgumentException('Unknown hotkey action.');
			}

			if (!is_string($combo)) {
				throw new InvalidArgumentException("Hotkey `{$action}` must be a string.");
			}

			$combo = trim($combo);

			if ($combo === '') {
				continue;
			}

			$normalized = Hotkey::normalize($combo);

			if ($normalized === '') {
				throw new InvalidArgumentException(
					"Hotkey `{$action}` has an invalid combination."
				);
			}

			if (!Hotkey::hasModifier($normalized)) {
				throw new InvalidArgumentException(
					"Hotkey `{$action}` must contain Ctrl, Alt or Shift."
				);
			}

			if (Hotkey::isSystem($normalized)) {
				throw new InvalidArgumentException(
					"Hotkey `{$action}` uses a system combination."
				);
			}

			if (isset($used[$normalized])) {
				throw new InvalidArgumentException(
					"Hotkey `{$action}` conflicts with `{$used[$normalized]}`."
				);
			}

			$used[$normalized] = $action;
			$result[$action] = $normalized;
		}

		return $result;
	}
}
