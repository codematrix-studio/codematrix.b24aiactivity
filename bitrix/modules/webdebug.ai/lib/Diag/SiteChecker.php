<?php

declare(strict_types=1);

namespace WD\AI\Diag;

use WD\AI\Diag\Check\BackgroundChecks;
use WD\AI\Diag\Check\CheckGroupInterface;
use WD\AI\Diag\Check\CheckResult;
use WD\AI\Diag\Check\DatabaseChecks;
use WD\AI\Diag\Check\FileSystemChecks;
use WD\AI\Diag\Check\PerformanceChecks;
use WD\AI\Diag\Check\PhpChecks;
use WD\AI\Diag\Check\ServerChecks;
use WD\AI\Localization\Loc;

final class SiteChecker
{
	/**
	 * @var list<CheckGroupInterface>
	 */
	private array $groups;

	/**
	 * @param list<CheckGroupInterface>|null $groups
	 */
	public function __construct(?array $groups = null)
	{
		$this->groups = $groups ?? [
			new PhpChecks(),
			new ServerChecks(),
			new DatabaseChecks(),
			new FileSystemChecks(),
			new BackgroundChecks(),
			new PerformanceChecks(),
		];
	}

	/**
	 * @return array{
	 *     summary: array<string, int>,
	 *     items: list<array<string, mixed>>
	 * }
	 */
	public function run(bool $onlyIssues = false): array
	{
		$items = [];
		$allItems = [];

		foreach ($this->groups as $group) {
			try {
				$results = $group->run();
			} catch (\Throwable $error) {
				$results = [
					new CheckResult(
						'check.error',
						$this->msg('GROUP_ERROR_TITLE'),
						CheckResult::STATUS_ERROR,
						$this->msg('GROUP_ERROR_MESSAGE', ['#ERROR#' => $error->getMessage()])
					),
				];
			}

			foreach ($results as $result) {
				$allItems[] = $result->toArray();

				if ($onlyIssues && $result->status === CheckResult::STATUS_OK) {
					continue;
				}

				$items[] = $result->toArray();
			}
		}

		return [
			'summary' => $this->summary($allItems),
			'items' => $items,
		];
	}

	/**
	 * @param list<array<string, mixed>> $items
	 * @return array<string, int>
	 */
	private function summary(array $items): array
	{
		$result = [
			CheckResult::STATUS_ERROR => 0,
			CheckResult::STATUS_OK => 0,
			CheckResult::STATUS_SKIPPED => 0,
			CheckResult::STATUS_WARNING => 0,
			'total' => count($items),
		];

		foreach ($items as $item) {
			$status = (string)($item['status'] ?? '');

			if (array_key_exists($status, $result)) {
				$result[$status]++;
			}
		}

		return $result;
	}

	/**
	 * @param array<string, string>|null $replace
	 */
	private function msg(string $name, ?array $replace = null): string
	{
		return (string)Loc::getMessage($name, $replace, class: self::class);
	}
}
