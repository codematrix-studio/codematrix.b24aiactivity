<?php

declare(strict_types=1);

namespace WD\AI\Command\Diag;

use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\ReadCommand;
use WD\AI\Diag\SiteChecker;

#[ReadCommand(id: 'diag:site.check')]
final class SiteCheck extends AbstractCommand
{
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
				'only_issues' => [
					'default' => true,
					'description' => $this->loc('PARAM_ONLY_ISSUES'),
					'type' => 'boolean',
				],
			],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'properties' => [
							'code' => ['type' => 'string'],
							'details' => [
								'items' => ['type' => 'string'],
								'type' => 'array',
							],
							'message' => ['type' => 'string'],
							'status' => [
								'enum' => ['ok', 'warning', 'error', 'skipped'],
								'type' => 'string',
							],
							'title' => ['type' => 'string'],
						],
						'type' => 'object',
					],
					'type' => 'array',
				],
				'summary' => [
					'properties' => [
						'error' => ['type' => 'integer'],
						'ok' => ['type' => 'integer'],
						'skipped' => ['type' => 'integer'],
						'total' => ['type' => 'integer'],
						'warning' => ['type' => 'integer'],
					],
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
			$this->loc('HINT_SCOPE'),
			$this->loc('HINT_STATUSES'),
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		return (new SiteChecker())->run(($params['only_issues'] ?? true) === true);
	}
}
