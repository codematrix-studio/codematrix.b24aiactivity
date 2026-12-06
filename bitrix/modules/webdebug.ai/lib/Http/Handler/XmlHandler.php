<?php

declare(strict_types=1);

namespace WD\AI\Http\Handler;

use WD\AI\Http\Document;
use WD\AI\Http\Format;
use WD\AI\Http\MarkupText;
use WD\AI\Http\Response;

/**
 * Converts XML feeds and documents into plain text.
 */
final class XmlHandler implements HandlerInterface
{
	/**
	 * @param Response $response
	 * @param Format $format
	 * @return Document
	 */
	public function handle(Response $response, Format $format): Document
	{
		return new Document(
			$format,
			MarkupText::xmlToText($response->body, $response->charset),
		);
	}
}
