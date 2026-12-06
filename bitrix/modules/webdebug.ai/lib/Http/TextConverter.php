<?php

declare(strict_types=1);

namespace WD\AI\Http;

use WD\AI\Http\Handler\CsvHandler;
use WD\AI\Http\Handler\HandlerInterface;
use WD\AI\Http\Handler\HtmlHandler;
use WD\AI\Http\Handler\JsonHandler;
use WD\AI\Http\Handler\PresentationHandler;
use WD\AI\Http\Handler\SpreadsheetHandler;
use WD\AI\Http\Handler\TextHandler;
use WD\AI\Http\Handler\WordHandler;
use WD\AI\Http\Handler\XmlHandler;

/**
 * Selects a handler for the detected response format.
 */
final class TextConverter
{
	/**
	 * Convert a response into a text document.
	 *
	 * @param Response $response
	 * @return Document
	 */
	public function convert(Response $response): Document
	{
		$format = (new FormatDetector())->detect($response);

		return $this->handler($format)->handle($response, $format);
	}

	/**
	 * @return HandlerInterface
	 */
	private function handler(Format $format): HandlerInterface
	{
		return match ($format) {
			Format::Html => new HtmlHandler(),
			Format::Text => new TextHandler(),
			Format::Csv => new CsvHandler(),
			Format::Json => new JsonHandler(),
			Format::Xml => new XmlHandler(),
			Format::Docx, Format::Odt => new WordHandler(),
			Format::Xlsx, Format::Ods => new SpreadsheetHandler(),
			Format::Pptx, Format::Odp => new PresentationHandler(),
		};
	}
}
