<?php

declare(strict_types=1);

namespace WD\AI\Provider;

use InvalidArgumentException;

use WD\AI\Provider\Adapter\AbstractAdapter;

/**
 * Normalizes and validates provider instance settings.
 *
 * Settings are merged with the adapter defaults and checked here rather than on
 * save, so an instance may be stored partially and still be validated when used.
 */
final class Settings
{
	public function __construct(
		private readonly Registry $registry,
	) {
	}

	/**
	 * Merge defaults, validate and normalize the instance settings.
	 *
	 * @param array<string, mixed> $data
	 * @throws InvalidArgumentException
	 * @return array<string, mixed>
	 */
	public function normalize(array $data): array
	{
		$adapterId = is_string($data['adapter'] ?? null) ? $data['adapter'] : '';

		if ($adapterId === '') {
			throw new InvalidArgumentException('Provider instance: `adapter` is required.');
		}

		$class = $this->registry->get($adapterId);

		if ($class === null) {
			throw new InvalidArgumentException("Provider adapter `{$adapterId}` is not found.");
		}

		$settings = array_merge($class::getDefaults(), $data);
		$settings['adapter'] = $adapterId;

		$model = $settings['model'] ?? null;

		if (!is_string($model)) {
			throw new InvalidArgumentException('Provider instance: `model` must be a string.');
		}

		$settings['model'] = trim($model);

		if ($settings['model'] === '') {
			$settings['model'] = $class::getDefaultModel();
		}
		self::checkUrl($settings, 'base_url');
		self::checkNumber($settings, 'temperature', 0, 2, false);
		self::checkNumber($settings, 'max_tokens', 1, 100000, true);
		self::checkNumber($settings, 'timeout', 1, 600, true);
		self::checkNumber($settings, 'retries', 0, 5, true);
		self::checkContextWindow($settings, $class);
		self::checkModeMessageRole($settings);

		if ($class::isCapabilitiesConfigurable()) {
			self::checkCapabilities($settings, $class::getCapabilities());
		} else {
			unset($settings['capabilities']);
		}

		unset($settings['headers'], $settings['extra_body']);
		unset($settings['key_source'], $settings['key_env']);

		self::checkBoolean($settings, 'requires_key');
		self::checkProxy($settings);

		if (isset($settings['title']) && !is_string($settings['title'])) {
			throw new InvalidArgumentException('Provider instance: `title` must be a string.');
		}

		return $settings;
	}


	/**
	 * Validate and fill the model context window.
	 *
	 * @param array<string, mixed> $settings
	 * @param class-string<AbstractAdapter> $class
	 * @throws InvalidArgumentException
	 * @return void
	 */
	private static function checkContextWindow(array &$settings, string $class): void
	{
		$raw = $settings['context_window'] ?? null;
		$value = is_numeric($raw) ? (int)$raw : 0;

		if (is_numeric($raw) && $value < 0) {
			throw new InvalidArgumentException('Provider instance: `context_window` must not be negative.');
		}

		if ($value <= 0) {
			foreach ($class::getModels() as $model) {
				if (($model['id'] ?? '') !== $settings['model']) {
					continue;
				}

				$contextWindow = $model['context_window'] ?? null;
				$value = is_numeric($contextWindow) ? (int)$contextWindow : 0;
				break;
			}
		}

		$settings['context_window'] = $value;
	}

	/**
	 * Validate the role of the current-mode message.
	 *
	 * @param array<string, mixed> $settings
	 * @throws InvalidArgumentException
	 * @return void
	 */
	private static function checkModeMessageRole(array &$settings): void
	{
		$role = $settings['mode_message_role'] ?? 'user';

		if (!is_string($role)) {
			throw new InvalidArgumentException('Provider instance: `mode_message_role` must be a string.');
		}

		$role = strtolower(trim($role));

		if ($role === '') {
			$role = 'user';
		}

		if (preg_match('/^[a-z][a-z0-9_-]{0,31}$/', $role) !== 1) {
			throw new InvalidArgumentException('Provider instance: `mode_message_role` is invalid.');
		}

		$settings['mode_message_role'] = $role;
	}

	/**
	 * @param array<string, mixed> $settings
	 * @throws InvalidArgumentException
	 */
	private static function checkUrl(array $settings, string $name): void
	{
		$value = $settings[$name] ?? null;

		if (!is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
			throw new InvalidArgumentException("Provider instance: `{$name}` must be a valid URL.");
		}

		$scheme = strtolower((string)parse_url($value, PHP_URL_SCHEME));

		if (!in_array($scheme, ['http', 'https'], true)) {
			throw new InvalidArgumentException("Provider instance: `{$name}` must use http or https.");
		}
	}

	/**
	 * @param array<string, mixed> $settings
	 * @throws InvalidArgumentException
	 */
	private static function checkNumber(
		array &$settings,
		string $name,
		int|float $min,
		int|float $max,
		bool $integer,
	): void {
		$value = $settings[$name] ?? null;

		if (is_string($value)) {
			$value = $integer && ctype_digit($value)
				? (int)$value
				: (is_numeric($value) ? (float)$value : $value);
		}

		$valid = $integer ? is_int($value) : (is_int($value) || is_float($value));

		if (!$valid) {
			$type = $integer ? 'integer' : 'number';
			throw new InvalidArgumentException("Provider instance: `{$name}` must be a {$type}.");
		}

		if ($value < $min || $value > $max) {
			throw new InvalidArgumentException(
				"Provider instance: `{$name}` must be between {$min} and {$max}."
			);
		}

		$settings[$name] = $value;
	}

	/**
	 * @param array<string, mixed> $settings
	 * @throws InvalidArgumentException
	 */
	private static function checkProxy(array &$settings): void
	{
		$mode = $settings['proxy_mode'] ?? null;

		if ($mode === null) {
			$hasCustomProxy = ($settings['proxy_enabled'] ?? false) === true
				|| (is_string($settings['proxy_host'] ?? null) && $settings['proxy_host'] !== '');
			$settings['proxy_mode'] = $hasCustomProxy ? 'custom' : 'global';
		} elseif (!is_string($mode) || !in_array($mode, ['none', 'global', 'custom'], true)) {
			throw new InvalidArgumentException(
				'Provider instance: `proxy_mode` must be `none`, `global` or `custom`.'
			);
		}

		if (array_key_exists('proxy_enabled', $settings)) {
			self::checkBoolean($settings, 'proxy_enabled');
		}

		if (array_key_exists('proxy_type', $settings)) {
			$type = $settings['proxy_type'];

			if (!is_string($type) || !in_array($type, ['http', 'https', 'socks5'], true)) {
				throw new InvalidArgumentException(
					'Provider instance: `proxy_type` must be `http`, `https` or `socks5`.'
				);
			}
		}

		if (array_key_exists('proxy_host', $settings)) {
			$host = $settings['proxy_host'];

			if (!is_string($host)) {
				throw new InvalidArgumentException('Provider instance: `proxy_host` must be a string.');
			}

			$host = trim($host);

			if ($host !== '' && preg_match('#^[^\s/\\\\]+$#', $host) !== 1) {
				throw new InvalidArgumentException(
					'Provider instance: `proxy_host` must not contain spaces or a scheme.'
				);
			}

			$settings['proxy_host'] = $host;
		}

		if (array_key_exists('proxy_port', $settings)) {
			self::checkNumber($settings, 'proxy_port', 1, 65535, true);
		}

		if (array_key_exists('proxy_user', $settings)) {
			$user = $settings['proxy_user'];

			if (!is_string($user)) {
				throw new InvalidArgumentException('Provider instance: `proxy_user` must be a string.');
			}

			$settings['proxy_user'] = trim($user);
		}
	}

	/**
	 * @param array<string, mixed> $settings
	 * @throws InvalidArgumentException
	 */
	private static function checkBoolean(array &$settings, string $name): void
	{
		if (!array_key_exists($name, $settings)) {
			return;
		}

		$value = $settings[$name];

		if (is_bool($value)) {
			return;
		}

		if ($value === 1 || $value === '1' || $value === 'Y' || $value === 'true') {
			$settings[$name] = true;
			return;
		}

		if ($value === 0 || $value === '0' || $value === 'N' || $value === 'false') {
			$settings[$name] = false;
			return;
		}

		throw new InvalidArgumentException("Provider instance: `{$name}` must be a boolean.");
	}

	/**
	 * @param array<string, mixed> $settings
	 * @param list<string> $supported
	 * @throws InvalidArgumentException
	 */
	private static function checkCapabilities(array &$settings, array $supported): void
	{
		if (!array_key_exists('capabilities', $settings)) {
			return;
		}

		$capabilities = $settings['capabilities'];

		if (!is_array($capabilities)) {
			throw new InvalidArgumentException('Provider instance: `capabilities` must be an array.');
		}

		foreach ($capabilities as $capability) {
			if (!is_string($capability) || !in_array($capability, $supported, true)) {
				throw new InvalidArgumentException(
					'Provider instance: `capabilities` contains an unknown value.'
				);
			}
		}

		$settings['capabilities'] = array_values($capabilities);
	}
}
