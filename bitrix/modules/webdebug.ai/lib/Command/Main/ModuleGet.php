<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CMain as BxApp;

use WD\AI\Bitrix\Module as ModuleHelper;
use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'main:module.get')]
final class ModuleGet extends AbstractCommand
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
					'type' => 'string',
				],
			],
			'required' => ['module_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'module' => [
					'properties' => [
						'CONNECTED' => ['type' => 'boolean'],
						'ID' => ['type' => 'string'],
						'INSTALLED' => ['type' => 'boolean'],
						'NAME' => ['type' => ['string', 'null']],
						'PATH' => ['type' => ['string', 'null']],
						'RIGHTS' => ['type' => 'string'],
						'VERSION' => ['type' => ['string', 'null']],
					],
					'type' => 'object',
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::isAdmin()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$moduleId = trim((string)($params['module_id'] ?? ''));

		if (!ModuleHelper::isValid($moduleId)) {
			throw new CommandException($this->loc('ERROR_MODULE_ID'));
		}

		return [
			'module' => [
				'CONNECTED' => ModuleHelper::load($moduleId),
				'ID' => $moduleId,
				'INSTALLED' => ModuleHelper::isInstalled($moduleId),
				'NAME' => ModuleHelper::getModuleName($moduleId),
				'PATH' => ModuleHelper::getModulePath($moduleId),
				'RIGHTS' => (string)BxApp::GetUserRight($moduleId),
				'VERSION' => ModuleHelper::getModuleVersion($moduleId),
			],
		];
	}
}
