<?php

declare(strict_types=1);

namespace WD\AI\Diag\Check;

use Bitrix\Main\Config\Option as BxOption;
use Bitrix\Main\Mail\Internal\EventTable as BxEvent;
use Bitrix\Main\ORM\Fields\ExpressionField;

use WD\AI\Localization\Loc;

final class BackgroundChecks implements CheckGroupInterface
{
	/**
	 * @return list<CheckResult>
	 */
	public function run(): array
	{
		return [
			$this->mail(),
			$this->mailQueue(),
		];
	}

	private function mail(): CheckResult
	{
		if (!function_exists('mail')) {
			return $this->result('mail', CheckResult::STATUS_ERROR, 'MAIL_MISSING');
		}

		$sendmail = (string)ini_get('sendmail_path');

		if ($sendmail === '') {
			return $this->result('mail', CheckResult::STATUS_WARNING, 'MAIL_NO_SENDMAIL');
		}

		return $this->result('mail', CheckResult::STATUS_OK, 'MAIL_OK', [
			$this->msg('MAIL_SENDMAIL', ['#VALUE#' => $sendmail]),
			$this->msg('MAIL_PARAMS', [
				'#VALUE#' => (string)BxOption::get('main', 'mail_additional_parameters', ''),
			]),
		]);
	}

	private function mailQueue(): CheckResult
	{
		$rows = BxEvent::query()
			->setSelect([
				'SUCCESS_EXEC',
				'CNT' => new ExpressionField('CNT', 'COUNT(*)'),
			])
			->setGroup(['SUCCESS_EXEC'])
			->fetchAll();

		$counts = [];

		foreach ($rows as $row) {
			$counts[(string)($row['SUCCESS_EXEC'] ?? '')] = (int)($row['CNT'] ?? 0);
		}

		$pending = (int)($counts['N'] ?? 0);
		$errors = (int)($counts['F'] ?? 0);
		$details = [
			$this->msg('MAIL_QUEUE_VALUES', [
				'#PENDING#' => (string)$pending,
				'#ERRORS#' => (string)$errors,
			]),
		];

		if ($errors > 0) {
			return $this->result('mail_queue', CheckResult::STATUS_ERROR, 'MAIL_QUEUE_ERRORS', $details);
		}

		if ($pending > 0) {
			return $this->result('mail_queue', CheckResult::STATUS_WARNING, 'MAIL_QUEUE_PENDING', $details);
		}

		return $this->result('mail_queue', CheckResult::STATUS_OK, 'MAIL_QUEUE_OK', $details);
	}

	/**
	 * @param list<string> $details
	 */
	private function result(string $code, string $status, string $message, array $details = []): CheckResult
	{
		return new CheckResult(
			'background.' . $code,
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
