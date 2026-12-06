<?php

declare(strict_types=1);

namespace WD\AI\Diag\Check;

use WD\AI\Bitrix\Database as DatabaseHelper;
use WD\AI\Localization\Loc;
use WD\AI\Support\File;

final class PerformanceChecks implements CheckGroupInterface
{
	private const CPU_ITERATIONS = 200_000;

	private const DB_QUERIES = 20;

	private const DISK_SIZE = 1_048_576;

	/**
	 * @return list<CheckResult>
	 */
	public function run(): array
	{
		return [
			$this->cpu(),
			$this->database(),
			$this->disk(),
		];
	}

	private function cpu(): CheckResult
	{
		$start = hrtime(true);
		$value = 'seed';

		for ($i = 0; $i < self::CPU_ITERATIONS; $i++) {
			$value = hash('sha256', $value . 'x');
		}

		$ms = (hrtime(true) - $start) / 1_000_000;

		if ($ms > 3000) {
			return $this->result('cpu', CheckResult::STATUS_ERROR, 'CPU_SLOW', [
				$this->msg('CPU_VALUE', ['#VALUE#' => number_format($ms, 2, '.', '')]),
			]);
		}

		if ($ms > 1500) {
			return $this->result('cpu', CheckResult::STATUS_WARNING, 'CPU_WARN', [
				$this->msg('CPU_VALUE', ['#VALUE#' => number_format($ms, 2, '.', '')]),
			]);
		}

		return $this->result('cpu', CheckResult::STATUS_OK, 'CPU_OK', [
			$this->msg('CPU_VALUE', ['#VALUE#' => number_format($ms, 2, '.', '')]),
		]);
	}

	private function database(): CheckResult
	{
		try {
			$connection = DatabaseHelper::connect();
			$start = hrtime(true);

			for ($i = 0; $i < self::DB_QUERIES; $i++) {
				$connection->query('SELECT 1')->fetch();
			}

			$ms = (hrtime(true) - $start) / 1_000_000 / self::DB_QUERIES;
		} catch (\Throwable $error) {
			return $this->result('database', CheckResult::STATUS_ERROR, 'DB_FAIL', [
				$error->getMessage(),
			]);
		}

		if ($ms > 200) {
			return $this->result('database', CheckResult::STATUS_ERROR, 'DB_SLOW', [
				$this->msg('DB_VALUE', ['#VALUE#' => number_format($ms, 2, '.', '')]),
			]);
		}

		if ($ms > 50) {
			return $this->result('database', CheckResult::STATUS_WARNING, 'DB_WARN', [
				$this->msg('DB_VALUE', ['#VALUE#' => number_format($ms, 2, '.', '')]),
			]);
		}

		return $this->result('database', CheckResult::STATUS_OK, 'DB_OK', [
			$this->msg('DB_VALUE', ['#VALUE#' => number_format($ms, 2, '.', '')]),
		]);
	}

	private function disk(): CheckResult
	{
		$directory = File::documentRoot() . '/bitrix/tmp';

		if (!is_dir($directory) || !is_writable($directory)) {
			$directory = sys_get_temp_dir();
		}

		$file = tempnam($directory, 'wd_ai_perf_');

		if ($file === false) {
			return $this->result('disk', CheckResult::STATUS_SKIPPED, 'DISK_SKIPPED', [$directory]);
		}

		$data = str_repeat('x', self::DISK_SIZE);
		$start = hrtime(true);

		try {
			$handle = fopen($file, 'wb');

			if ($handle === false) {
				return $this->result('disk', CheckResult::STATUS_ERROR, 'DISK_FAIL', [$file]);
			}

			fwrite($handle, $data);
			fflush($handle);
			fsync($handle);
			fclose($handle);
			file_get_contents($file);
			$ms = (hrtime(true) - $start) / 1_000_000;
		} catch (\Throwable $error) {
			return $this->result('disk', CheckResult::STATUS_ERROR, 'DISK_FAIL', [
				$error->getMessage(),
			]);
		} finally {
			unlink($file);
		}

		$details = [
			$this->msg('DISK_VALUE', [
				'#PATH#' => $directory,
				'#VALUE#' => number_format($ms, 2, '.', ''),
			]),
		];

		if ($ms > 2000) {
			return $this->result('disk', CheckResult::STATUS_ERROR, 'DISK_SLOW', $details);
		}

		if ($ms > 500) {
			return $this->result('disk', CheckResult::STATUS_WARNING, 'DISK_WARN', $details);
		}

		return $this->result('disk', CheckResult::STATUS_OK, 'DISK_OK', $details);
	}

	/**
	 * @param list<string> $details
	 */
	private function result(string $code, string $status, string $message, array $details = []): CheckResult
	{
		return new CheckResult(
			'performance.' . $code,
			$this->msg('TITLE_' . strtoupper($code)),
			$status,
			$this->msg($message),
			$details
		);
	}

	/**
	 * @param array<string, string>|null $replace
	 */
	private function msg(string $name, ?array $replace = null): string
	{
		return (string)Loc::getMessage($name, $replace, class: self::class);
	}
}
