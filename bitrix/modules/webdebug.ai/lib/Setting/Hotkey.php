<?php

declare(strict_types=1);

namespace WD\AI\Setting;

/**
 * Normalization and validation of keyboard shortcuts.
 *
 * Combinations use the same canonical form as the frontend, for example
 * `Ctrl+Shift+E` or `Alt+F10`.
 */
final class Hotkey
{
	private const MODIFIERS = [
		'alt' => 'Alt',
		'cmd' => 'Ctrl',
		'command' => 'Ctrl',
		'control' => 'Ctrl',
		'ctrl' => 'Ctrl',
		'meta' => 'Ctrl',
		'option' => 'Alt',
		'shift' => 'Shift',
		'win' => 'Ctrl',
	];

	private const SPECIAL_KEYS = [
		'arrowdown' => 'ArrowDown',
		'arrowleft' => 'ArrowLeft',
		'arrowright' => 'ArrowRight',
		'arrowup' => 'ArrowUp',
		'backspace' => 'Backspace',
		'del' => 'Delete',
		'delete' => 'Delete',
		'end' => 'End',
		'enter' => 'Enter',
		'esc' => 'Esc',
		'escape' => 'Esc',
		'home' => 'Home',
		'insert' => 'Insert',
		'pagedown' => 'PageDown',
		'pageup' => 'PageUp',
		'return' => 'Enter',
		'space' => 'Space',
		'spacebar' => 'Space',
		'tab' => 'Tab',
	];

	private const SYSTEM_COMBOS = [
		'Alt+D',
		'Alt+F4',
		'Alt+Home',
		'Alt+Shift+Tab',
		'Alt+Space',
		'Alt+Tab',
		'Ctrl+1',
		'Ctrl+2',
		'Ctrl+3',
		'Ctrl+4',
		'Ctrl+5',
		'Ctrl+6',
		'Ctrl+7',
		'Ctrl+8',
		'Ctrl+9',
		'Ctrl+D',
		'Ctrl+E',
		'Ctrl+Escape',
		'Ctrl+F',
		'Ctrl+F4',
		'Ctrl+F5',
		'Ctrl+G',
		'Ctrl+H',
		'Ctrl+J',
		'Ctrl+K',
		'Ctrl+L',
		'Ctrl+N',
		'Ctrl+O',
		'Ctrl+P',
		'Ctrl+PageDown',
		'Ctrl+PageUp',
		'Ctrl+Q',
		'Ctrl+R',
		'Ctrl+S',
		'Ctrl+Shift+C',
		'Ctrl+Shift+Delete',
		'Ctrl+Shift+Escape',
		'Ctrl+Shift+I',
		'Ctrl+Shift+J',
		'Ctrl+Shift+N',
		'Ctrl+Shift+R',
		'Ctrl+Shift+T',
		'Ctrl+Shift+Tab',
		'Ctrl+Shift+W',
		'Ctrl+T',
		'Ctrl+Tab',
		'Ctrl+U',
		'Ctrl+W',
	];

	/**
	 * Normalize a combination to the canonical form.
	 *
	 * @param string $combo
	 * @return string Empty string when the combination is invalid.
	 */
	public static function normalize(string $combo): string
	{
		$parsed = self::parse($combo);

		if ($parsed === null) {
			return '';
		}

		return implode('+', [...$parsed['modifiers'], $parsed['key']]);
	}

	/**
	 * Check the combination has at least one modifier (Ctrl, Alt or Shift).
	 *
	 * @param string $combo
	 * @return bool
	 */
	public static function hasModifier(string $combo): bool
	{
		$parsed = self::parse($combo);

		if ($parsed === null) {
			return false;
		}

		return $parsed['modifiers'] !== [];
	}

	/**
	 * Check the combination is reserved by a browser or the operating system.
	 *
	 * @param string $combo
	 * @return bool
	 */
	public static function isSystem(string $combo): bool
	{
		$normalized = self::normalize($combo);

		return $normalized !== '' && in_array($normalized, self::SYSTEM_COMBOS, true);
	}

	/**
	 * @param string $combo
	 * @return array{modifiers: list<string>, key: string}|null
	 */
	private static function parse(string $combo): ?array
	{
		$parts = array_values(array_filter(
			array_map('trim', explode('+', $combo)),
			static fn(string $part): bool => $part !== ''
		));

		if (count($parts) < 2) {
			return null;
		}

		$key = self::normalizeKey((string)array_pop($parts));

		if ($key === '') {
			return null;
		}

		$modifiers = [];

		foreach ($parts as $part) {
			$modifier = self::MODIFIERS[strtolower($part)] ?? null;

			if ($modifier === null || in_array($modifier, $modifiers, true)) {
				return null;
			}

			$modifiers[] = $modifier;
		}

		$ordered = [];

		foreach (['Ctrl', 'Alt', 'Shift'] as $modifier) {
			if (in_array($modifier, $modifiers, true)) {
				$ordered[] = $modifier;
			}
		}

		return ['key' => $key, 'modifiers' => $ordered];
	}

	private static function normalizeKey(string $key): string
	{
		$lower = strtolower($key);
		$special = self::SPECIAL_KEYS[$lower] ?? null;

		if ($special !== null) {
			return $special;
		}

		if (mb_strlen($key) === 1) {
			return mb_strtoupper($key);
		}

		if (preg_match('#^F([1-9]|1[0-9]|2[0-4])$#i', $key) === 1) {
			return strtoupper($key);
		}

		return '';
	}
}
