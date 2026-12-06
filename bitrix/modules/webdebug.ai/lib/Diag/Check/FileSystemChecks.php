<?php

declare(strict_types=1);

namespace WD\AI\Diag\Check;

use WD\AI\Localization\Loc;
use WD\AI\Support\File;

final class FileSystemChecks implements CheckGroupInterface
{
	/**
	 * @return list<CheckResult>
	 */
	public function run(): array
	{
		$root = File::documentRoot();

		return [
			$this->access($root),
			$this->cache($root),
			$this->upload($root),
			$this->tmp($root),
		];
	}

	private function access(string $root): CheckResult
	{
		$required = [
			'',
			'/bitrix',
			'/bitrix/modules',
			'/bitrix/components',
			'/bitrix/templates',
			'/bitrix/php_interface',
			'/upload',
			'/bitrix/.settings.php',
			'/bitrix/php_interface/dbconn.php',
			'/bitrix/license_key.php',
			'/index.php',
			'/404.php',
			'/urlrewrite.php',
		];
		$optional = [
			'/local',
			'/local/modules',
			'/local/components',
			'/local/templates',
			'/local/php_interface',
		];
		$writable = [
			'/bitrix/cache',
			'/bitrix/managed_cache',
			'/bitrix/stack_cache',
			'/bitrix/tmp',
			'/bitrix/backup',
			'/bitrix/updates',
			'/upload',
		];
		$errors = [];

		foreach ($required as $path) {
			$full = $root . $path;

			if (!file_exists($full)) {
				$errors[] = $full . ': ' . $this->msg('PATH_NOT_EXISTS');
			} elseif (!is_readable($full)) {
				$errors[] = $full . ': ' . $this->msg('PATH_NOT_READABLE');
			}
		}

		foreach ($optional as $path) {
			$full = $root . $path;

			if (file_exists($full) && !is_readable($full)) {
				$errors[] = $full . ': ' . $this->msg('PATH_NOT_READABLE');
			}
		}

		foreach ($writable as $path) {
			$full = $root . $path;

			if (file_exists($full) && !is_writable($full)) {
				$errors[] = $full . ': ' . $this->msg('PATH_NOT_WRITABLE');
			}
		}

		if ($errors !== []) {
			return $this->result('access', CheckResult::STATUS_ERROR, 'ACCESS_FAIL', array_slice($errors, 0, 10));
		}

		return $this->result('access', CheckResult::STATUS_OK, 'ACCESS_OK');
	}

	private function cache(string $root): CheckResult
	{
		$base = $root . (defined('BX_PERSONAL_ROOT') ? (string)BX_PERSONAL_ROOT : '/bitrix');
		$directories = [
			$base . '/cache',
			$base . '/managed_cache',
			$base . '/stack_cache',
		];
		$errors = [];

		foreach ($directories as $directory) {
			$error = $this->writeTest($directory);

			if ($error !== null) {
				$errors[] = $directory . ': ' . $error;
			}
		}

		if ($errors !== []) {
			return $this->result('cache', CheckResult::STATUS_ERROR, 'CACHE_FAIL', $errors);
		}

		return $this->result('cache', CheckResult::STATUS_OK, 'CACHE_OK');
	}

	private function upload(string $root): CheckResult
	{
		$directory = $root . '/upload';
		$error = $this->writeTest($directory);

		if ($error !== null) {
			return $this->result('upload', CheckResult::STATUS_ERROR, 'UPLOAD_FAIL', [
				$directory . ': ' . $error,
			]);
		}

		if ((string)ini_get('upload_max_filesize') === '0' || (string)ini_get('file_uploads') !== '1') {
			return $this->result('upload', CheckResult::STATUS_WARNING, 'UPLOAD_DISABLED');
		}

		return $this->result('upload', CheckResult::STATUS_OK, 'UPLOAD_OK', [
			$this->msg('UPLOAD_LIMITS', [
				'#UPLOAD#' => (string)ini_get('upload_max_filesize'),
				'#POST#' => (string)ini_get('post_max_size'),
			]),
		]);
	}

	private function tmp(string $root): CheckResult
	{
		$directory = $root . '/bitrix/tmp';
		$error = $this->writeTest($directory);

		if ($error !== null) {
			return $this->result('tmp', CheckResult::STATUS_ERROR, 'TMP_FAIL', [
				$directory . ': ' . $error,
			]);
		}

		return $this->result('tmp', CheckResult::STATUS_OK, 'TMP_OK');
	}

	private function writeTest(string $directory): ?string
	{
		if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
			return $this->msg('WRITE_NO_DIR');
		}

		$name = $directory . '/.wd_ai_check_' . bin2hex(random_bytes(6));
		$handle = fopen($name, 'wb');

		if ($handle === false) {
			return $this->msg('WRITE_NO_FILE');
		}

		fwrite($handle, 'test');
		fclose($handle);

		if (!rename($name, $name . '.tmp')) {
			unlink($name);
			return $this->msg('WRITE_NO_RENAME');
		}

		if (!unlink($name . '.tmp')) {
			return $this->msg('WRITE_NO_DELETE');
		}

		return null;
	}

	/**
	 * @param list<string> $details
	 */
	private function result(string $code, string $status, string $message, array $details = []): CheckResult
	{
		return new CheckResult(
			'filesystem.' . $code,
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
