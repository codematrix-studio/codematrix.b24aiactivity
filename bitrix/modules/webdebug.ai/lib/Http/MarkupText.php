<?php

declare(strict_types=1);

namespace WD\AI\Http;

use WD\AI\Support\Encoding;

/**
 * Converts markup into readable plain text.
 *
 * The HTML path intentionally avoids the DOM parser: strip_tags() is fast and
 * tolerant to broken markup, while the preprocessing removes noise and keeps
 * block structure.
 */
final class MarkupText
{
	private const REMOVED_TAGS = [
		'script',
		'style',
		'noscript',
		'template',
		'svg',
		'iframe',
		'canvas',
		'head',
	];

	/**
	 * Convert HTML into plain text.
	 *
	 * @param string $html
	 * @param string $charset
	 * @return string
	 */
	public static function htmlToText(string $html, string $charset): string
	{
		$html = Encoding::toUtf8($html, self::charsetFromMeta($html, $charset));
		$html = self::removeBlocks($html);
		$html = preg_replace('#<!--.*?-->#s', '', $html) ?? $html;
		$html = preg_replace(
			'#<\s*(?:br|/p|/div|/section|/article|/header|/footer|/main|/li|/tr|/h[1-6]|'
				. '/blockquote|/pre|/table|/ul|/ol|/dl|/dd|/dt)\b[^>]*>#iu',
			"\n",
			$html
		) ?? $html;
		$html = preg_replace('#<\s*/(?:td|th)\s*>#iu', "\t", $html) ?? $html;

		return self::normalize(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}

	/**
	 * Convert XML into plain text.
	 *
	 * @param string $xml
	 * @param string $charset
	 * @return string
	 */
	public static function xmlToText(string $xml, string $charset): string
	{
		$xml = Encoding::toUtf8($xml, $charset);
		$text = preg_replace('#<[^>]+>#u', ' ', $xml) ?? '';

		return self::normalize(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}

	/**
	 * Extract the HTML title.
	 *
	 * @param string $html
	 * @param string $charset
	 * @return string|null
	 */
	public static function title(string $html, string $charset): ?string
	{
		$html = Encoding::toUtf8($html, self::charsetFromMeta($html, $charset));

		if (preg_match('#<title\b[^>]*>(.*?)</title>#is', $html, $matches) !== 1) {
			return null;
		}

		$title = self::normalize(html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

		return $title !== '' ? $title : null;
	}

	/**
	 * Normalize whitespace and invisible characters.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function normalize(string $text): string
	{
		$text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);
		$text = preg_replace('/[ ]{2,}/u', ' ', $text) ?? $text;
		$text = preg_replace('/ *\t */u', "\t", $text) ?? $text;

		$lines = [];

		foreach (explode("\n", $text) as $line) {
			$line = rtrim(trim($line, " \t"), " \t");

			if ($line === '' && ($lines === [] || end($lines) === '')) {
				continue;
			}

			$lines[] = $line;
		}

		return trim(implode("\n", $lines));
	}

	/**
	 * Remove noisy blocks together with their content.
	 *
	 * @return string
	 */
	private static function removeBlocks(string $html): string
	{
		foreach (self::REMOVED_TAGS as $tag) {
			$html = preg_replace(
				'#<\s*' . $tag . '\b[^>]*>.*?<\s*/\s*' . $tag . '\s*>#is',
				'',
				$html
			) ?? $html;
		}

		return $html;
	}

	/**
	 * Use the HTTP charset or fall back to the document meta tag.
	 *
	 * @return string
	 */
	private static function charsetFromMeta(string $html, string $charset): string
	{
		if (trim($charset) !== '') {
			return $charset;
		}

		if (preg_match('#<meta\b[^>]*charset\s*=\s*["\']?\s*([a-z0-9._-]+)#i', $html, $matches) === 1) {
			return $matches[1];
		}

		return '';
	}
}
