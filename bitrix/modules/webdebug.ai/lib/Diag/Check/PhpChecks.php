<?php

declare(strict_types=1);

namespace WD\AI\Diag\Check;

use WD\AI\Localization\Loc;

final class PhpChecks implements CheckGroupInterface
{
	private const MIN_VERSION = '8.1.0';

	/**
	 * @return list<CheckResult>
	 */
	public function run(): array
	{
		return [
			$this->extensions(),
			$this->version(),
			$this->settings(),
			$this->mbstring(),
			$this->pcre(),
			$this->gd(),
			$this->compression(),
		];
	}

	private function extensions(): CheckResult
	{
		$required = [
			'fsockopen',
			'gzcompress',
			'hash',
			'highlight_file',
			'imagecreatetruecolor',
			'imagecreatefromjpeg',
			'imagettftext',
			'mb_substr',
			'openssl_encrypt',
			'xml_parser_create',
		];
		$missing = [];

		foreach ($required as $function) {
			if (!function_exists($function)) {
				$missing[] = $function;
			}
		}

		if (!in_array('ssl', stream_get_transports(), true)) {
			$missing[] = 'ssl transport';
		}

		if ($missing !== []) {
			return $this->result('extensions', CheckResult::STATUS_ERROR, 'MISSING_EXTENSIONS', $missing);
		}

		return $this->result('extensions', CheckResult::STATUS_OK, 'ALL_EXTENSIONS');
	}

	private function version(): CheckResult
	{
		if (version_compare(PHP_VERSION, self::MIN_VERSION, '<')) {
			return $this->result('version', CheckResult::STATUS_ERROR, 'VERSION_FAIL', [
				$this->msg('CURRENT', ['#CURRENT#' => PHP_VERSION, '#REQUIRED#' => self::MIN_VERSION]),
			]);
		}

		return $this->result('version', CheckResult::STATUS_OK, 'VERSION_OK', [
			$this->msg('CURRENT', ['#CURRENT#' => PHP_VERSION, '#REQUIRED#' => self::MIN_VERSION]),
		]);
	}

	private function settings(): CheckResult
	{
		$errors = [];
		$warnings = [];

		$required = [
			'arg_separator.output' => '&',
			'file_uploads' => '1',
			'session.auto_start' => '0',
			'zend.multibyte' => '0',
		];

		foreach ($required as $name => $expected) {
			$actual = $this->normalizeIni((string)ini_get($name));

			if ($actual !== $expected) {
				$errors[] = $this->msg('INI_VALUE', [
					'#NAME#' => $name,
					'#CURRENT#' => $actual,
					'#REQUIRED#' => $expected,
				]);
			}
		}

		$revalidate = (int)ini_get('opcache.revalidate_freq');

		if ($revalidate !== 0) {
			$warnings[] = $this->msg('INI_VALUE', [
				'#NAME#' => 'opcache.revalidate_freq',
				'#CURRENT#' => (string)$revalidate,
				'#REQUIRED#' => '0',
			]);
		}

		$socketTimeout = (int)ini_get('default_socket_timeout');

		if ($socketTimeout < 60) {
			$warnings[] = $this->msg('INI_MIN', [
				'#NAME#' => 'default_socket_timeout',
				'#CURRENT#' => (string)$socketTimeout,
				'#REQUIRED#' => '60',
			]);
		}

		$maxInputVars = (int)ini_get('max_input_vars');

		if ($maxInputVars > 0 && $maxInputVars < 10000) {
			$warnings[] = $this->msg('INI_MIN', [
				'#NAME#' => 'max_input_vars',
				'#CURRENT#' => (string)$maxInputVars,
				'#REQUIRED#' => '10000',
			]);
		}

		if (localeconv()['decimal_point'] !== '.') {
			$errors[] = $this->msg('DECIMAL_POINT', [
				'#VALUE#' => (string)localeconv()['decimal_point'],
			]);
		}

		if ($errors !== []) {
			return $this->result('settings', CheckResult::STATUS_ERROR, 'SETTINGS_FAIL', [...$errors, ...$warnings]);
		}

		if ($warnings !== []) {
			return $this->result('settings', CheckResult::STATUS_WARNING, 'SETTINGS_WARN', $warnings);
		}

		return $this->result('settings', CheckResult::STATUS_OK, 'SETTINGS_OK');
	}

	private function mbstring(): CheckResult
	{
		if (!extension_loaded('mbstring')) {
			return $this->result('mbstring', CheckResult::STATUS_ERROR, 'MBSTRING_MISSING');
		}

		$encoding = strtolower((string)ini_get('mbstring.internal_encoding'));

		if ($encoding !== '' && $encoding !== 'utf-8') {
			return $this->result('mbstring', CheckResult::STATUS_ERROR, 'MBSTRING_ENCODING', [
				$encoding,
			]);
		}

		return $this->result('mbstring', CheckResult::STATUS_OK, 'MBSTRING_OK');
	}

	private function pcre(): CheckResult
	{
		$warnings = [];
		$backtrack = (int)ini_get('pcre.backtrack_limit');
		$recursion = (int)ini_get('pcre.recursion_limit');

		if ($backtrack > 0 && $backtrack < 100000) {
			$warnings[] = $this->msg('INI_MIN', [
				'#NAME#' => 'pcre.backtrack_limit',
				'#CURRENT#' => (string)$backtrack,
				'#REQUIRED#' => '100000',
			]);
		}

		if ($recursion > 0 && $recursion < 100000) {
			$warnings[] = $this->msg('INI_MIN', [
				'#NAME#' => 'pcre.recursion_limit',
				'#CURRENT#' => (string)$recursion,
				'#REQUIRED#' => '100000',
			]);
		}

		if ($warnings !== []) {
			return $this->result('pcre', CheckResult::STATUS_WARNING, 'PCRE_WARN', $warnings);
		}

		return $this->result('pcre', CheckResult::STATUS_OK, 'PCRE_OK');
	}

	private function gd(): CheckResult
	{
		if (!function_exists('getimagesize')) {
			return $this->result('gd', CheckResult::STATUS_ERROR, 'GD_MISSING');
		}

		$info = function_exists('gd_info') ? gd_info() : [];

		if (($info['JPEG Support'] ?? false) !== true) {
			return $this->result('gd', CheckResult::STATUS_WARNING, 'GD_NO_JPEG');
		}

		return $this->result('gd', CheckResult::STATUS_OK, 'GD_OK');
	}

	private function compression(): CheckResult
	{
		if (!function_exists('gzcompress')) {
			return $this->result('compression', CheckResult::STATUS_ERROR, 'ZLIB_MISSING');
		}

		return $this->result('compression', CheckResult::STATUS_OK, 'ZLIB_OK');
	}

	private function normalizeIni(string $value): string
	{
		return match (strtolower($value)) {
			'on' => '1',
			'off', '' => '0',
			default => $value,
		};
	}

	/**
	 * @param list<string> $details
	 */
	private function result(string $code, string $status, string $message, array $details = []): CheckResult
	{
		return new CheckResult(
			'php.' . $code,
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
