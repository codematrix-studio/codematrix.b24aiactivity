<?php

declare(strict_types=1);

namespace WD\AI\Chat;

use WD\AI\Protocol\Action;

/**
 * Prepared actions of one provider response.
 */
final class StepPlan
{
	/**
	 * @param list<Action> $actions
	 * @param array{message: string, mode: string}|null $modeRequest
	 * @param array{input: int, output: int, total: int} $usage
	 */
	public function __construct(
		public readonly array $actions,
		public readonly ?array $modeRequest,
		public readonly array $usage,
	) {
	}
}
