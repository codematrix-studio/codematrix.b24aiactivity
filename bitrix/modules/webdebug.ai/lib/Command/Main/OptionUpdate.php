<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use Bitrix\Main\Config\Option as BxOption;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'main:option.update')]
final class OptionUpdate extends AbstractCommand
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
				'module_id' => [
					'description' => $this->loc('PARAM_MODULE_ID'),
					'minLength' => 1,
					'type' => 'string',
				],
				'name' => [
					'description' => $this->loc('PARAM_NAME'),
					'minLength' => 1,
					'type' => 'string',
				],
				'value' => [
					'description' => $this->loc('PARAM_VALUE'),
					'type' => 'string',
				],
				'site_id' => [
					'description' => $this->loc('PARAM_SITE_ID'),
					'type' => 'string',
				],
			],
			'required' => ['module_id', 'name', 'value'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'option' => [
					'properties' => [
						'NAME' => ['type' => 'string'],
						'VALUE' => ['type' => ['string', 'null']],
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
			$this->loc('HINT_READ'),
			$this->loc('HINT_STRING'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['module_id' => 'main', 'name' => 'site_name', 'value' => $this->loc('EXAMPLE_VALUE')];
	}

	protected function doExecute(array $params): array
	{
		$moduleId = trim((string)($params['module_id'] ?? ''));
		$name = trim((string)($params['name'] ?? ''));
		$value = (string)($params['value'] ?? '');
		$siteId = (string)($params['site_id'] ?? '');

		if ($moduleId === '') {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if ($name === '') {
			throw new CommandException($this->loc('ERROR_NAME'));
		}

		OptionData::assertAllowed($name);

		if (!ModuleAccess::canUpdate($moduleId, $siteId)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		BxOption::set($moduleId, $name, $value, $siteId);

		return [
			'option' => [
				'NAME' => $name,
				'VALUE' => BxOption::getRealValue($moduleId, $name, $siteId),
			],
		];
	}
}
