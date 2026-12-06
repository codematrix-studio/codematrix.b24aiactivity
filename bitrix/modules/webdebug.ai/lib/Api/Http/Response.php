<?php

declare(strict_types=1);

namespace WD\AI\Api\Http;

use Bitrix\Main\Web\Http\Stream as BxStream;
use Bitrix\Main\Web\Http\Response as BxResponse;

use WD\AI\Support\Json;

/**
 * JSON HTTP response.
 */
final class Response extends BxResponse
{
	/**
	 * Create a response with the given status and headers.
	 * @param array<string, string|string[]>|null $headers
	 * @return self
	 */
	public static function create(int $status, ?array $headers = null, ?BxStream $body = null): self
	{
		return new self($status, $headers, $body);
	}

	/**
	 * Write JSON into the response body.
	 * @param array<mixed> $json
	 * @return static
	 */
	public function withJson(array $json): static
	{
		$new = clone $this;

		$new->body = new BxStream('php://temp', 'r+');
		$new->body->write(Json::encode($json));

		if ($new->body->isSeekable()) {
			$new->body->rewind();
		}

		return $new;
	}
}
