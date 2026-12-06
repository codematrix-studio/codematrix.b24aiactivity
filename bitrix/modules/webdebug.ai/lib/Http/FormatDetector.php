<?php

declare(strict_types=1);

namespace WD\AI\Http;

use WD\AI\Localization\Loc;
use WD\AI\Http\Exception\HttpException;

/**
 * Detects the response format by the content type, URL extension or body.
 */
final class FormatDetector
{
	/**
	 * Detect the format of a response.
	 *
	 * @throws HttpException
	 * @return Format
	 */
	public function detect(Response $response): Format
	{
		$mediaType = $response->mediaType();

		$format = $this->byMediaType($mediaType)
			?? $this->byExtension($response->extension())
			?? $this->byContent($response->body);

		if ($format !== null) {
			$format = $this->normalizeOffice($format, $mediaType);
		}

		return $format ?? throw new HttpException((string)Loc::getMessage(
			'UNSUPPORTED_MEDIA_TYPE',
			[
				'#TYPE#' => $mediaType !== ''
					? $mediaType
					: (string)Loc::getMessage('UNKNOWN_MEDIA_TYPE', class: static::class),
			],
			class: static::class
		));
	}

	/**
	 * Detect the format by the media type.
	 *
	 * @return Format|null
	 */
	private function byMediaType(string $mediaType): ?Format
	{
		if ($mediaType === '') {
			return null;
		}

		if ($this->isLegacy($mediaType)) {
			throw new HttpException((string)Loc::getMessage(
				'LEGACY_MEDIA_TYPE',
				['#TYPE#' => $mediaType],
				class: static::class
			));
		}

		if (in_array($mediaType, ['text/html', 'application/xhtml+xml'], true)) {
			return Format::Html;
		}

		$xmlTypes = ['application/xml', 'text/xml', 'application/rss+xml', 'application/atom+xml'];

		if (in_array($mediaType, $xmlTypes, true)) {
			return Format::Xml;
		}

		if (in_array($mediaType, ['application/json', 'text/json'], true) || str_ends_with($mediaType, '+json')) {
			return Format::Json;
		}

		if (in_array($mediaType, ['text/csv', 'application/csv', 'text/tab-separated-values'], true)) {
			return Format::Csv;
		}

		if (in_array($mediaType, ['text/plain', 'text/markdown', 'text/x-markdown'], true)) {
			return Format::Text;
		}

		if (str_contains($mediaType, 'wordprocessingml.document')) {
			return Format::Docx;
		}

		if (str_contains($mediaType, 'spreadsheetml.sheet')) {
			return Format::Xlsx;
		}

		if (str_contains($mediaType, 'presentationml.presentation')) {
			return Format::Pptx;
		}

		return match ($mediaType) {
			'application/vnd.oasis.opendocument.text' => Format::Odt,
			'application/vnd.oasis.opendocument.spreadsheet' => Format::Ods,
			'application/vnd.oasis.opendocument.presentation' => Format::Odp,
			default => null,
		};
	}

	/**
	 * Detect the format by the URL extension.
	 *
	 * @return Format|null
	 */
	private function byExtension(string $extension): ?Format
	{
		if ($this->isLegacy($extension)) {
			throw new HttpException((string)Loc::getMessage(
				'LEGACY_EXTENSION',
				['#EXTENSION#' => $extension],
				class: static::class
			));
		}

		return match ($extension) {
			'html', 'htm', 'shtml' => Format::Html,
			'txt', 'text', 'md', 'markdown' => Format::Text,
			'csv', 'tsv' => Format::Csv,
			'json' => Format::Json,
			'xml', 'rss', 'atom' => Format::Xml,
			'docx', 'docm' => Format::Docx,
			'odt' => Format::Odt,
			'xlsx', 'xlsm' => Format::Xlsx,
			'ods' => Format::Ods,
			'pptx', 'pptm' => Format::Pptx,
			'odp' => Format::Odp,
			default => null,
		};
	}

	/**
	 * Detect a text format by the body prefix.
	 *
	 * @return Format|null
	 */
	private function byContent(string $body): ?Format
	{
		$prefix = substr($body, 0, 1024);

		if ($prefix === '') {
			return null;
		}

		if (str_starts_with($prefix, '%PDF')) {
			throw new HttpException((string)Loc::getMessage('PDF_NOT_SUPPORTED', class: static::class));
		}

		if (str_starts_with($prefix, "PK\x03\x04")) {
			throw new HttpException((string)Loc::getMessage('ARCHIVE_NOT_SUPPORTED', class: static::class));
		}

		if (preg_match('#^\s*(?:<!doctype\s+html|<html\b)#i', $prefix) === 1) {
			return Format::Html;
		}

		if (preg_match('#^\s*(?:\{|\[)#', $prefix) === 1) {
			return Format::Json;
		}

		if (preg_match('#^\s*<\?xml\b#i', $prefix) === 1) {
			return Format::Xml;
		}

		return null;
	}

	/**
	 * Keep macro-enabled office formats in their base group.
	 *
	 * @return Format
	 */
	private function normalizeOffice(Format $format, string $mediaType): Format
	{
		if (str_contains($mediaType, 'wordprocessingml')) {
			return Format::Docx;
		}

		if (str_contains($mediaType, 'spreadsheetml')) {
			return Format::Xlsx;
		}

		if (str_contains($mediaType, 'presentationml')) {
			return Format::Pptx;
		}

		return $format;
	}

	/**
	 * Check for a format this command cannot convert.
	 *
	 * @return bool
	 */
	private function isLegacy(string $value): bool
	{
		return in_array($value, [
			'application/pdf',
			'application/msword',
			'application/vnd.ms-excel',
			'application/vnd.ms-powerpoint',
			'application/rtf',
			'text/rtf',
			'application/zip',
			'application/x-zip-compressed',
			'application/x-rar-compressed',
			'application/x-7z-compressed',
			'application/gzip',
			'application/x-tar',
			'pdf', 'doc', 'xls', 'ppt', 'rtf', 'zip', 'rar', '7z', 'gz', 'tar',
			'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'ico', 'svg',
		], true);
	}
}
