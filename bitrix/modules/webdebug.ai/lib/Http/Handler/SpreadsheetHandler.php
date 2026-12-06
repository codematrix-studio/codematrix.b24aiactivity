<?php

declare(strict_types=1);

namespace WD\AI\Http\Handler;

use ZipArchive;

use WD\AI\Localization\Loc;
use WD\AI\Http\Document;
use WD\AI\Http\Format;
use WD\AI\Http\Response;

/**
 * Extracts text from XLSX and ODS spreadsheets as tab-separated rows.
 */
final class SpreadsheetHandler extends AbstractOfficeHandler
{
	private const MAX_COLUMNS = 200;

	/**
	 * @param Response $response
	 * @param Format $format
	 * @return Document
	 */
	public function handle(Response $response, Format $format): Document
	{
		$text = $this->withArchive(
			$response,
			fn(ZipArchive $archive): string => $format === Format::Xlsx
				? $this->readXlsx($archive)
				: $this->readOds($archive)
		);

		return new Document($format, $text);
	}

	/**
	 * @return string
	 */
	private function readXlsx(ZipArchive $archive): string
	{
		$shared = $this->sharedStrings($archive);
		$blocks = [];

		foreach ($this->xlsxSheets($archive) as $name => $entry) {
			$blocks[] = "=== {$name} ===\n" . $this->xlsxSheet($archive, $entry, $shared);
		}

		return implode("\n\n", $blocks);
	}

	/**
	 * Read sheet names and their archive paths.
	 *
	 * @return array<string, string>
	 */
	private function xlsxSheets(ZipArchive $archive): array
	{
		$relations = [];

		if (is_array($archive->statName('xl/_rels/workbook.xml.rels'))) {
			$xml = $this->readEntry($archive, 'xl/_rels/workbook.xml.rels');
			preg_match_all('#<Relationship\b([^>]*)/?>#i', $xml, $matches);

			foreach ($matches[1] as $attributes) {
				$id = $this->attribute($attributes, 'Id');
				$target = $this->attribute($attributes, 'Target');

				if ($id !== '' && $target !== '') {
					$relations[$id] = $this->normalizeXlsxTarget($target);
				}
			}
		}

		$result = [];

		if (is_array($archive->statName('xl/workbook.xml'))) {
			$xml = $this->readEntry($archive, 'xl/workbook.xml');
			preg_match_all('#<sheet\b([^>]*)/?>#i', $xml, $matches);

			foreach ($matches[1] as $attributes) {
				$name = html_entity_decode($this->attribute($attributes, 'name'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
				$id = $this->attribute($attributes, 'r:id');

				if ($name !== '' && isset($relations[$id])) {
					$result[$name] = $relations[$id];
				}
			}
		}

		if ($result !== []) {
			return $result;
		}

		foreach ($this->findEntries($archive, '#^xl/worksheets/sheet\d+\.xml$#') as $index => $entry) {
			$result[Loc::getMessage('SHEET', class: static::class) . ' ' . ($index + 1)] = $entry;
		}

		return $result;
	}

	/**
	 * @return string
	 */
	private function normalizeXlsxTarget(string $target): string
	{
		if (str_starts_with($target, '/')) {
			return ltrim($target, '/');
		}

		return str_starts_with($target, 'xl/') ? $target : 'xl/' . ltrim($target, '/');
	}

	/**
	 * @param list<string> $shared
	 * @return string
	 */
	private function xlsxSheet(ZipArchive $archive, string $entry, array $shared): string
	{
		$xml = $this->readEntry($archive, $entry);
		preg_match_all('#<row\b[^>]*>(.*?)</row>#s', $xml, $rows);
		$lines = [];

		foreach ($rows[1] as $rowXml) {
			preg_match_all('#<c\b([^>]*?)(?:/>|>(.*?)</c>)#s', $rowXml, $cells, PREG_SET_ORDER);
			$values = [];

			foreach ($cells as $cell) {
				$attributes = $cell[1];
				$inner = $cell[2] ?? '';
				$index = $this->columnIndex($this->attribute($attributes, 'r'));
				$index = $index >= 0 ? min($index, self::MAX_COLUMNS - 1) : count($values);
				$values[$index] = $this->xlsxCellValue($attributes, $inner, $shared);
			}

			if ($values === []) {
				continue;
			}

			$max = max(array_keys($values));
			$line = [];

			for ($i = 0; $i <= $max; $i++) {
				$line[] = $values[$i] ?? '';
			}

			$lines[] = rtrim(implode("\t", $line), "\t");
		}

		return $this->render(implode("\n", $lines), []);
	}

	/**
	 * @param list<string> $shared
	 * @return string
	 */
	private function xlsxCellValue(string $attributes, string $inner, array $shared): string
	{
		$type = $this->attribute($attributes, 't');

		if ($type === 'inlineStr') {
			preg_match_all('#<t\b[^>]*>(.*?)</t>#s', $inner, $matches);

			return $this->decode(implode('', $matches[1]));
		}

		$value = '';

		if (preg_match('#<v\b[^>]*>(.*?)</v>#s', $inner, $matches) === 1) {
			$value = $matches[1];
		}

		if ($type === 's') {
			$index = (int)trim($value);

			return $shared[$index] ?? '';
		}

		return $this->decode($value);
	}

	/**
	 * @return list<string>
	 */
	private function sharedStrings(ZipArchive $archive): array
	{
		if (!is_array($archive->statName('xl/sharedStrings.xml'))) {
			return [];
		}

		$xml = $this->readEntry($archive, 'xl/sharedStrings.xml');
		preg_match_all('#<si\b[^>]*>(.*?)</si>#s', $xml, $items);
		$result = [];

		foreach ($items[1] as $item) {
			preg_match_all('#<t\b[^>]*>(.*?)</t>#s', $item, $matches);
			$result[] = $this->decode(implode('', $matches[1]));
		}

		return $result;
	}

	/**
	 * @return string
	 */
	private function readOds(ZipArchive $archive): string
	{
		$xml = $this->readEntry($archive, 'content.xml');
		preg_match_all('#<table:table\b([^>]*)>(.*?)</table:table>#s', $xml, $tables, PREG_SET_ORDER);
		$blocks = [];

		foreach ($tables as $table) {
			$name = html_entity_decode($this->attribute($table[1], 'table:name'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
			$rows = [];

			preg_match_all('#<table:table-row\b[^>]*>(.*?)</table:table-row>#s', $table[2], $rowMatches);

			foreach ($rowMatches[1] as $rowXml) {
				preg_match_all(
					'#<table:table-cell\b([^>]*)(?:/>|>(.*?)</table:table-cell>)#s',
					$rowXml,
					$cells,
					PREG_SET_ORDER
				);
				$values = [];

				foreach ($cells as $cell) {
					$values[] = $this->odsCellValue($cell[2] ?? '');
				}

				$rows[] = rtrim(implode("\t", $values), "\t");
			}

			$blocks[] = '=== ' . ($name !== '' ? $name : Loc::getMessage('SHEET', class: static::class))
				. " ===\n" . $this->render(implode("\n", $rows), []);
		}

		return implode("\n\n", $blocks);
	}

	/**
	 * @return string
	 */
	private function odsCellValue(string $inner): string
	{
		preg_match_all('#<text:p\b[^>]*>(.*?)</text:p>#s', $inner, $matches);

		if ($matches[1] !== []) {
			return $this->decode(implode(' ', $matches[1]));
		}

		return $this->decode($inner);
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
	 * Get a zero-based column index from a cell reference.
	 *
	 * @return int
	 */
	private function columnIndex(string $reference): int
	{
		if (preg_match('#^([A-Z]+)#i', $reference, $matches) !== 1) {
			return -1;
		}

		$index = 0;

		foreach (str_split(strtoupper($matches[1])) as $letter) {
			$index = $index * 26 + (ord($letter) - 64);
		}

		return $index - 1;
	}

	/**
	 * Decode a cell value.
	 *
	 * @return string
	 */
	private function decode(string $value): string
	{
		return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}
}
