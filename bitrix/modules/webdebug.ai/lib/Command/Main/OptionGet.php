<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use Bitrix\Main\Config\Option as BxOption;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'main:option.get')]
final class OptionGet extends AbstractCommand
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
				'site_id' => [
					'description' => $this->loc('PARAM_SITE_ID'),
					'type' => 'string',
				],
			],
			'required' => ['module_id', 'name'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'option' => [
					'properties' => [
						'IS_SET' => ['type' => 'boolean'],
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
			$this->loc('HINT_MODULE_ID'),
			$this->loc('HINT_BEFORE_UPDATE'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['module_id' => 'main', 'name' => 'site_name'];
	}

	protected function doExecute(array $params): array
	{
		$moduleId = trim((string)($params['module_id'] ?? ''));
		$name = trim((string)($params['name'] ?? ''));
		$siteId = (string)($params['site_id'] ?? '');

		if ($moduleId === '') {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if ($name === '') {
			throw new CommandException($this->loc('ERROR_NAME'));
		}

		OptionData::assertAllowed($name);

		if (!ModuleAccess::canRead($moduleId, $siteId)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$value = BxOption::getRealValue($moduleId, $name, $siteId);

		return [
			'option' => [
				'IS_SET' => $value !== null,
				'NAME' => $name,
				'VALUE' => $value,
			],
		];
	}
}
