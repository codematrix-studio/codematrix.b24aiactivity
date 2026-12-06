<?php

declare(strict_types=1);

namespace WD\AI\Diag\Check;

interface CheckGroupInterface
{
	/**
	 * @return list<CheckResult>
	 */
	public function run(): array;
}
