<?php

declare(strict_types=1);

namespace WD\AI\Http;

/**
 * Text representation of a fetched document.
 */
final class Document
{
	public function __construct(
		public readonly Format $format,
		public readonly string $text,
		public readonly ?string $title = null,
		public readonly string $charset = 'UTF-8',
	) {
	}
}
