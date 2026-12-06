<?php

declare(strict_types=1);

namespace WD\AI\Http;

/**
 * Builds a readable message from HTTP client transport errors.
 */
final class TransportError
{
	private const GENERIC_MESSAGE = 'Provider connection failed.';

	/**
	 * @param array<int|string, mixed> $errors
	 * @return string
	 */
	public static function describe(array $errors): string
	{
		$messages = [];

		foreach ($errors as $error) {
			if (!is_string($error)) {
				continue;
			}

			$message = trim($error);

			if ($message === '') {
				continue;
			}

			$position = stripos($message, 'Unable');

			if ($position !== false) {
				$message = substr($message, $position);
			} else {
				$message = preg_replace('/^\[\d+\]\s*[^\s:]+\(\):\s*/', '', $message) ?? $message;
			}

			$message = trim($message);

			if ($message !== '') {
				$messages[] = $message;
			}
		}

		return $messages === [] ? self::GENERIC_MESSAGE : implode('; ', $messages);
	}
}
