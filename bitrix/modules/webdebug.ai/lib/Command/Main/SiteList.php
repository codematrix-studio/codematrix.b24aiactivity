<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\ReadCommand;
use WD\AI\Bitrix\Site as SiteHelper;

#[ReadCommand(id: 'main:site.list')]
final class SiteList extends AbstractCommand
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
				'def' => [
					'default' => false,
					'description' => $this->loc('PARAM_DEF'),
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
						'additionalProperties' => true,
						'type' => 'object',
					],
					'type' => 'array',
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		if (($params['def'] ?? false) === true) {
			$site = SiteHelper::getDefaultSite();

			return ['items' => $site === null ? [] : [$site]];
		}

		return ['items' => array_values(SiteHelper::getList())];
	}
}
