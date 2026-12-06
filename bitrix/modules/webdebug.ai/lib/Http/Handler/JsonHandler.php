<?php

declare(strict_types=1);

namespace WD\AI\Http\Handler;

use WD\AI\Support\Encoding;
use WD\AI\Http\Document;
use WD\AI\Http\Format;
use WD\AI\Http\Response;

/**
 * Formats JSON for reading.
 */
final class JsonHandler implements HandlerInterface
{
	/**
	 * @param Response $response
	 * @param Format $format
	 * @return Document
	 */
	public function handle(Response $response, Format $format): Document
	{
		$text = Encoding::toUtf8($response->body, $response->charset);
		$data = json_decode($text, true);

		if (!is_array($data)) {
			return new Document($format, $text);
		}

		$encoded = json_encode(
			$data,
			JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);

		return new Document($format, is_string($encoded) ? $encoded : $text);
	}
}
