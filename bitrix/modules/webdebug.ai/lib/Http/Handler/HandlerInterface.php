<?php

declare(strict_types=1);

namespace WD\AI\Http\Handler;

use WD\AI\Http\Document;
use WD\AI\Http\Format;
use WD\AI\Http\Response;

/**
 * Converts one response format into a text representation.
 */
interface HandlerInterface
{
	/**
	 * Convert the response body.
	 *
	 * @param Response $response
	 * @param Format $format
	 * @return Document
	 */
	public function handle(Response $response, Format $format): Document;
}
