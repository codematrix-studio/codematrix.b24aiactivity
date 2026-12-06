<?php

declare(strict_types=1);

namespace WD\AI\Command;

/**
 * Command with a human-readable confirmation preview.
 *
 * Commands implement this interface when raw JSON arguments are inconvenient
 * for the confirmation dialog. Commands without it fall back to JSON.
 */
interface ConfirmationPreviewInterface
{
	/**
	 * Build the confirmation fields.
	 *
	 * @param array<string, mixed> $arguments
	 * @return list<array{label: string, value: string, type?: string, language?: string}>
	 */
	public function getConfirmationPreview(array $arguments): array;
}
