<?php

declare(strict_types=1);

namespace WD\AI\Http\Handler;

use WD\AI\Http\Document;
use WD\AI\Http\Format;
use WD\AI\Http\MarkupText;
use WD\AI\Http\Response;

/**
 * Converts HTML pages into plain text.
 */
final class HtmlHandler implements HandlerInterface
{
	/**
	 * @param Response $response
	 * @param Format $format
	 * @return Document
	 */
	public function handle(Response $response, Format $format): Document
	{
		$title = MarkupText::title($response->body, $response->charset);

		return new Document(
			$format,
			MarkupText::htmlToText($response->body, $response->charset),
			$title,
		);
	}
}
