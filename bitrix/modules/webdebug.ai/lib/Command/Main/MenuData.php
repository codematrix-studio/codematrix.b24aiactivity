<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

/**
 * Converts the Bitrix admin menu into a flat list of links.
 */
final class MenuData
{
	private function __construct()
	{
	}

	/**
	 * Flatten the global admin menu into link items.
	 *
	 * @param array<mixed> $globalMenu
	 * @return list<array{PATH: string, TITLE: string|null, URL: string}>
	 */
	public static function flatten(array $globalMenu): array
	{
		$items = [];

		foreach ($globalMenu as $section) {
			if (!is_array($section)) {
				continue;
			}

			$text = self::text($section['text'] ?? '');

			if ($text === '') {
				continue;
			}

			$url = self::url($section['url'] ?? '');

			if ($url !== null) {
				$items[] = [
					'PATH' => $text,
					'TITLE' => self::title($section['title'] ?? '', $text),
					'URL' => $url,
				];
			}

			self::collect($section['items'] ?? [], $text, $items);
		}

		return $items;
	}

	/**
	 * Filter menu items by keywords.
	 *
	 * Every word must occur in PATH or TITLE. Matching is case-insensitive and
	 * works on word stems, so different word forms match each other. Items keep
	 * the menu order.
	 *
	 * @param list<array{PATH: string, TITLE: string|null, URL: string}> $items
	 * @return list<array{PATH: string, TITLE: string|null, URL: string}>
	 */
	public static function search(array $items, string $query): array
	{
		$words = self::stems($query);

		if ($words === []) {
			return $items;
		}

		$result = [];

		foreach ($items as $item) {
			$path = mb_strtolower($item['PATH']);
			$title = mb_strtolower($item['TITLE'] ?? '');

			foreach ($words as $word) {
				if (mb_strpos($path, $word) === false && mb_strpos($title, $word) === false) {
					continue 2;
				}
			}

			$result[] = $item;
		}

		return $result;
	}

	/**
	 * Normalize a menu URL.
	 *
	 * @return string|null Null when the value is not a link.
	 */
	public static function url(mixed $value): ?string
	{
		if (!is_string($value)) {
			return null;
		}

		$url = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

		if ($url === '' || str_starts_with($url, '#')) {
			return null;
		}

		if (preg_match('#^(javascript|mailto|tel):#i', $url) === 1) {
			return null;
		}

		if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
			return $url;
		}

		if (str_starts_with($url, '/')) {
			return $url;
		}

		return self::adminRoot() . ltrim($url, '/');
	}

	/**
	 * Collect nested menu items.
	 *
	 * @param mixed $items
	 * @param string $prefix
	 * @param list<array{PATH: string, TITLE: string|null, URL: string}> $result
	 * @return void
	 */
	private static function collect(mixed $items, string $prefix, array &$result): void
	{
		if (!is_array($items)) {
			return;
		}

		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}

			$text = self::text($item['text'] ?? '');

			if ($text === '') {
				continue;
			}

			$path = $prefix . ' / ' . $text;
			$url = self::url($item['url'] ?? '');

			if ($url !== null) {
				$result[] = [
					'PATH' => $path,
					'TITLE' => self::title($item['title'] ?? '', $text),
					'URL' => $url,
				];
			}

			self::collect($item['items'] ?? [], $path, $result);
		}
	}

	/**
	 * Split a search query into lowercase word stems.
	 *
	 * A short prefix is used so that different word forms of the same word
	 * match each other.
	 *
	 * @return list<string>
	 */
	private static function stems(string $query): array
	{
		$parts = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(trim($query))) ?: [];
		$result = [];

		foreach ($parts as $part) {
			if (mb_strlen($part) < 2) {
				continue;
			}

			$stem = mb_substr($part, 0, 4);

			if (in_array($stem, $result, true)) {
				continue;
			}

			$result[] = $stem;
		}

		return $result;
	}

	/**
	 * Normalize a menu label.
	 *
	 * @return string
	 */
	private static function text(mixed $value): string
	{
		if (!is_string($value)) {
			return '';
		}

		return trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}

	/**
	 * Normalize a page hint and drop it when it repeats the label.
	 *
	 * @return string|null
	 */
	private static function title(mixed $value, string $label): ?string
	{
		$title = self::text($value);

		return $title === '' || $title === $label ? null : $title;
	}

	/**
	 * Get the admin directory prefix.
	 *
	 * @return string
	 */
	private static function adminRoot(): string
	{
		$bitrixRoot = defined('BX_ROOT') ? (string)constant('BX_ROOT') : '/bitrix';

		return rtrim($bitrixRoot, '/') . '/admin/';
	}
}
