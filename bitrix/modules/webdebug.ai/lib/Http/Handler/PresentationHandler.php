<?php

declare(strict_types=1);

namespace WD\AI\Http\Handler;

use ZipArchive;

use WD\AI\Localization\Loc;
use WD\AI\Http\Document;
use WD\AI\Http\Format;
use WD\AI\Http\Response;

/**
 * Extracts text from PPTX and ODP presentations.
 */
final class PresentationHandler extends AbstractOfficeHandler
{
	/**
	 * @param Response $response
	 * @param Format $format
	 * @return Document
	 */
	public function handle(Response $response, Format $format): Document
	{
		$text = $this->withArchive(
			$response,
			fn(ZipArchive $archive): string => $format === Format::Pptx
				? $this->readPptx($archive)
				: $this->readOdp($archive)
		);

		return new Document($format, $text);
	}

	/**
	 * @return string
	 */
	private function readPptx(ZipArchive $archive): string
	{
		$blocks = [];

		foreach ($this->findEntries($archive, '#^ppt/slides/slide\d+\.xml$#') as $index => $entry) {
			$xml = $this->readEntry($archive, $entry);
			preg_match_all('#<a:p\b[^>]*>(.*?)</a:p>#s', $xml, $paragraphs);
			$lines = [];

			foreach ($paragraphs[1] as $paragraph) {
				preg_match_all('#<a:t\b[^>]*>(.*?)</a:t>#s', $paragraph, $texts);

				if ($texts[1] !== []) {
					$lines[] = $this->decode(implode('', $texts[1]));
				}
			}

			$blocks[] = '=== ' . Loc::getMessage('SLIDE', class: static::class) . ' '
				. ($index + 1) . " ===\n" . $this->render(implode("\n", $lines), []);
		}

		return implode("\n\n", $blocks);
	}

	/**
	 * @return string
	 */
	private function readOdp(ZipArchive $archive): string
	{
		$xml = $this->readEntry($archive, 'content.xml');
		preg_match_all('#<draw:page\b([^>]*)>(.*?)</draw:page>#s', $xml, $pages, PREG_SET_ORDER);
		$blocks = [];

		foreach ($pages as $index => $page) {
			$name = html_entity_decode(
				$this->attribute($page[1], 'draw:name'),
				ENT_QUOTES | ENT_HTML5,
				'UTF-8'
			);
			preg_match_all('#<text:p\b[^>]*>(.*?)</text:p>#s', $page[2], $paragraphs);
			$lines = [];

			foreach ($paragraphs[1] as $paragraph) {
				$text = $this->decode($paragraph);

				if ($text !== '') {
					$lines[] = $text;
				}
			}

			$title = $name !== ''
				? $name
				: Loc::getMessage('SLIDE', class: static::class) . ' ' . ($index + 1);
			$blocks[] = '=== ' . $title . " ===\n" . $this->render(implode("\n", $lines), []);
		}

		return implode("\n\n", $blocks);
	}

	/**
	 * Get an XML attribute value.
	 *
	 * @return string
	 */
	private function attribute(string $attributes, string $name): string
	{
		$pattern = '#' . preg_quote($name, '#') . '\s*=\s*"([^"]*)"#i';

		if (preg_match($pattern, $attributes, $matches) !== 1) {
			$pattern = '#' . preg_quote($name, '#') . "\s*=\s*'([^']*)'#i";

			if (preg_match($pattern, $attributes, $matches) !== 1) {
				return '';
			}
		}

		return $matches[1];
	}

	/**
	 * Decode a text fragment.
	 *
	 * @return string
	 */
	private function decode(string $value): string
	{
		return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}
}
