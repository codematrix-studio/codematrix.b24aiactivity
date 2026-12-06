<?php

declare(strict_types=1);

namespace WD\AI\Diag\Check;

use WD\AI\Bitrix\Site as SiteHelper;
use WD\AI\Localization\Loc;
use WD\AI\Support\File;

final class ServerChecks implements CheckGroupInterface
{
	/**
	 * @return list<CheckResult>
	 */
	public function run(): array
	{
		return [
			$this->serverVars(),
			$this->session(),
			$this->security(),
			$this->installScripts(),
			$this->exec(),
			$this->sites(),
		];
	}

	private function serverVars(): CheckResult
	{
		$host = (string)($_SERVER['HTTP_HOST'] ?? '');

		if ($host === '') {
			return $this->result('server.vars', CheckResult::STATUS_SKIPPED, 'SERVER_VARS_CLI');
		}

		[$host] = explode(':', $host);

		if (
			$host !== 'localhost'
			&& filter_var($host, FILTER_VALIDATE_IP) === false
			&& !preg_match('#^[a-z0-9\-.]{1,192}\.(xn--)?[a-z0-9]{2,63}$#i', $host)
		) {
			return $this->result('server.vars', CheckResult::STATUS_ERROR, 'SERVER_VARS_FAIL', [$host]);
		}

		return $this->result('server.vars', CheckResult::STATUS_OK, 'SERVER_VARS_OK');
	}

	private function session(): CheckResult
	{
		$warnings = [];
		$savePath = (string)session_save_path();

		if (str_contains($savePath, ';')) {
			$savePath = (string)substr($savePath, strrpos($savePath, ';') + 1);
		}

		if ($savePath === '') {
			$savePath = (string)sys_get_temp_dir();
		}

		if (!is_dir($savePath) || !is_writable($savePath)) {
			return $this->result('server.session', CheckResult::STATUS_ERROR, 'SESSION_PATH_FAIL', [$savePath]);
		}

		if ((string)ini_get('session.auto_start') === '1') {
			$warnings[] = $this->msg('SESSION_AUTO_START');
		}

		if ((string)ini_get('session.use_strict_mode') !== '1') {
			$warnings[] = $this->msg('SESSION_STRICT');
		}

		if ($warnings !== []) {
			return $this->result('server.session', CheckResult::STATUS_WARNING, 'SESSION_WARN', $warnings);
		}

		return $this->result('server.session', CheckResult::STATUS_OK, 'SESSION_OK', [$savePath]);
	}

	private function security(): CheckResult
	{
		if (!function_exists('apache_get_modules')) {
			return $this->result('server.security', CheckResult::STATUS_SKIPPED, 'SECURITY_NOT_APACHE');
		}

		$modules = apache_get_modules();
		$errors = [];
		$warnings = [];

		if (!in_array('mod_rewrite', $modules, true)) {
			$errors[] = $this->msg('SECURITY_REWRITE');
		}

		if (in_array('mod_security', $modules, true)) {
			$warnings[] = $this->msg('SECURITY_MOD_SECURITY');
		}

		if (in_array('mod_dav', $modules, true) || in_array('mod_dav_fs', $modules, true)) {
			$warnings[] = $this->msg('SECURITY_DAV');
		}

		if ($errors !== []) {
			return $this->result(
				'server.security',
				CheckResult::STATUS_ERROR,
				'SECURITY_FAIL',
				[...$errors, ...$warnings]
			);
		}

		if ($warnings !== []) {
			return $this->result('server.security', CheckResult::STATUS_WARNING, 'SECURITY_WARN', $warnings);
		}

		return $this->result('server.security', CheckResult::STATUS_OK, 'SECURITY_OK');
	}

	private function installScripts(): CheckResult
	{
		$files = [
			'restore.php',
			'bitrix_server_test.php',
			'bitrixsetup.php',
			'bitrix_install.php',
			'bitrix_setup.php',
			'bitrix6setup.php',
			'bitrix7setup.php',
			'bitrix8setup.php',
			'export_file.csv',
			'1c_bx_import.php',
		];
		$root = File::documentRoot();
		$found = [];

		foreach ($files as $file) {
			foreach (['', '/bitrix', '/upload'] as $dir) {
				$path = $root . $dir . '/' . $file;

				if (is_file($path)) {
					$found[] = $path;
				}
			}
		}

		if ($found !== []) {
			return $this->result('server.install_scripts', CheckResult::STATUS_ERROR, 'INSTALL_SCRIPTS_FOUND', $found);
		}

		return $this->result('server.install_scripts', CheckResult::STATUS_OK, 'INSTALL_SCRIPTS_OK');
	}

	private function exec(): CheckResult
	{
		if (function_exists('exec')) {
			return $this->result('server.exec', CheckResult::STATUS_OK, 'EXEC_ENABLED');
		}

		return $this->result('server.exec', CheckResult::STATUS_WARNING, 'EXEC_DISABLED');
	}

	private function sites(): CheckResult
	{
		$sites = SiteHelper::getList(['ACTIVE' => 'Y']);
		$errors = [];
		$hasUtf = false;
		$hasOther = false;
		$docRoots = [];

		foreach ($sites as $site) {
			$charset = strtolower((string)($site['CHARSET'] ?? ''));

			if (str_contains($charset, 'utf')) {
				$hasUtf = true;
			} else {
				$hasOther = true;
			}

			$docRoot = trim((string)($site['DOC_ROOT'] ?? ''));

			if ($docRoot !== '') {
				$docRoots[] = $docRoot;
			}
		}

		if (count($sites) === 1 && $docRoots !== []) {
			$errors[] = $this->msg('SITE_DOC_ROOT_SINGLE', ['#PATH#' => $docRoots[0]]);
		}

		if (count($sites) > 1) {
			foreach ($docRoots as $docRoot) {
				if (!is_readable($docRoot . '/bitrix')) {
					$errors[] = $this->msg('SITE_DOC_ROOT_ACCESS', ['#PATH#' => $docRoot]);
				}
			}
		}

		if ($hasUtf && $hasOther) {
			$errors[] = $this->msg('SITE_CHARSET_MIX');
		}

		if ($errors !== []) {
			return $this->result('server.sites', CheckResult::STATUS_ERROR, 'SITES_FAIL', $errors);
		}

		return $this->result('server.sites', CheckResult::STATUS_OK, 'SITES_OK', [
			$this->msg('SITES_COUNT', ['#COUNT#' => (string)count($sites)]),
		]);
	}

	/**
	 * @param list<string> $details
	 */
	private function result(string $code, string $status, string $message, array $details = []): CheckResult
	{
		$titleCode = str_contains($code, '.')
			? substr($code, (int)strrpos($code, '.') + 1)
			: $code;

		return new CheckResult(
			$code,
			$this->msg('TITLE_' . strtoupper($titleCode)),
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
