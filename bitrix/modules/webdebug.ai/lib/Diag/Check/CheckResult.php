<?php

declare(strict_types=1);

namespace WD\AI\Diag\Check;

/**
 * Result of a single diagnostic check.
 */
final class CheckResult
{
	public const STATUS_ERROR = 'error';

	public const STATUS_OK = 'ok';

	public const STATUS_SKIPPED = 'skipped';

	public const STATUS_WARNING = 'warning';

	/**
	 * @param list<string> $details
	 */
	public function __construct(
		public readonly string $code,
		public readonly string $title,
		public readonly string $status,
		public readonly string $message = '',
		public readonly array $details = [],
	) {
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array
	{
		$result = [
			'code' => $this->code,
			'status' => $this->status,
			'title' => $this->title,
			'message' => $this->message,
		];

		if ($this->details !== []) {
			$result['details'] = $this->details;
		}

		return $result;
	}
}
