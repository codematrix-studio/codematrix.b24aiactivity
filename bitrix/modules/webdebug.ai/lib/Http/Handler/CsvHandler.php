<?php

declare(strict_types=1);

namespace WD\AI\Http\Handler;

use WD\AI\Support\Encoding;
use WD\AI\Http\Document;
use WD\AI\Http\Format;
use WD\AI\Http\Response;

/**
 * Keeps CSV and TSV data readable without changing its structure.
 */
final class CsvHandler implements HandlerInterface
{
	/**
	 * @param Response $response
	 * @param Format $format
	 * @return Document
	 */
	public function handle(Response $response, Format $format): Document
	{
		$text = Encoding::toUtf8($response->body, $response->charset);
		$text = str_replace(["\r\n", "\r"], "\n", $text);

		return new Document($format, trim($text));
	}
}
