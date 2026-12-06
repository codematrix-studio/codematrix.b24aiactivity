<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use DateTimeImmutable;
use DateTimeZone;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'main:date')]
final class MainDate extends AbstractCommand
{
	/**
	 * GNU date specifier => PHP date format.
	 *
	 * @var array<string, string>
	 */
	private const FORMAT_MAP = [
		'A' => 'l',
		'B' => 'F',
		'F' => 'Y-m-d',
		'H' => 'H',
		'M' => 'i',
		'S' => 's',
		'T' => 'H:i:s',
		'V' => 'W',
		'Y' => 'Y',
		'a' => 'D',
		'b' => 'M',
		'd' => 'd',
		'j' => 'z',
		'm' => 'm',
		's' => 'U',
		'u' => 'N',
		'w' => 'w',
		'y' => 'y',
		'z' => 'O',
		'Z' => 'T',
	];

	public function getTitle(): string
	{
		return $this->loc('TITLE');
	}

	public function getDescription(): string
	{
		return $this->loc('DESCRIPTION');
	}

	public function getParameters(): array
	{
		return [
			'additionalProperties' => false,
			'properties' => [
				'args' => [
					'description' => $this->loc('PARAM_ARGS'),
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'lines' => [
					'default' => false,
					'description' => $this->loc('PARAM_LINES'),
					'type' => 'boolean',
				],
			],
			'required' => ['args'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'result' => [
					'additionalProperties' => true,
					'type' => 'object',
				],
			],
			'type' => 'object',
		];
	}

	/**
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [
			$this->loc('HINT_FORMAT'),
			$this->loc('HINT_UTC'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['args' => ['+%F %T %z']];
	}

	protected function doExecute(array $params): array
	{
		$args = $params['args'] ?? null;

		if (!is_array($args)) {
			$args = [];
		}

		$utc = false;
		$format = '%a %b %e %H:%M:%S %Z %Y';

		foreach ($args as $argument) {
			if (!is_scalar($argument)) {
				continue;
			}

			$argument = (string)$argument;

			if ($argument === '-u') {
				$utc = true;
				continue;
			}

			if ($argument === '-I') {
				$format = '%F';
				continue;
			}

			if (str_starts_with($argument, '+')) {
				$format = substr($argument, 1);
			}
		}

		$timezone = $utc
			? new DateTimeZone('UTC')
			: new DateTimeZone(date_default_timezone_get());
		$now = new DateTimeImmutable('now', $timezone);
		$formatted = $this->format($now, $format);

		return $this->textResult($formatted, ($params['lines'] ?? false) === true);
	}

	/**
	 * @return array{result: array{output: string|list<string>}}
	 */
	private function textResult(string $output, bool $lines): array
	{
		return [
			'result' => [
				'output' => $lines
					? ($output === '' ? [] : explode("\n", rtrim($output, "\n")))
					: $output,
			],
		];
	}

	private function format(DateTimeImmutable $date, string $format): string
	{
		$result = '';
		$length = strlen($format);

		for ($index = 0; $index < $length; $index++) {
			$char = $format[$index];

			if ($char !== '%') {
				$result .= $char;
				continue;
			}

			$index++;

			if ($index >= $length) {
				$result .= '%';
				break;
			}

			$specifier = $format[$index];

			if ($specifier === '%') {
				$result .= '%';
				continue;
			}

			if ($specifier === 'e') {
				$result .= sprintf('%2d', (int)$date->format('j'));
				continue;
			}

			if ($specifier === 'j') {
				$result .= sprintf('%03d', (int)$date->format('z') + 1);
				continue;
			}

			$phpFormat = self::FORMAT_MAP[$specifier] ?? null;

			$result .= $phpFormat === null
				? '%' . $specifier
				: $date->format($phpFormat);
		}

		return $result;
	}
}
