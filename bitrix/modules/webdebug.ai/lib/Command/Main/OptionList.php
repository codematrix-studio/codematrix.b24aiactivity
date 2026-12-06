<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use Bitrix\Main\Config\Option as BxOption;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'main:option.list')]
final class OptionList extends AbstractCommand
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
					'items' => [
						'minLength' => 1,
						'type' => 'string',
					],
					'maxItems' => 20,
					'minItems' => 1,
					'minLength' => 1,
					'type' => ['array', 'string'],
				],
				'site_id' => [
					'description' => $this->loc('PARAM_SITE_ID'),
					'type' => 'string',
				],
				'prefix' => [
					'description' => $this->loc('PARAM_PREFIX'),
					'type' => 'string',
				],
				'names' => [
					'description' => $this->loc('PARAM_NAMES'),
					'items' => ['type' => 'string'],
					'type' => 'array',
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
				'options' => [
					'additionalProperties' => [
						'additionalProperties' => ['type' => 'string'],
						'type' => 'object',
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
			$this->loc('HINT_MODULES'),
			$this->loc('HINT_SITE_ID'),
			$this->loc('HINT_SECRETS'),
			$this->loc('HINT_FILTERS'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['module_id' => ['main', 'security']];
	}

	protected function doExecute(array $params): array
	{
		$raw = $params['module_id'] ?? null;
		$modules = is_array($raw) ? $raw : [$raw];
		$moduleIds = [];

		foreach ($modules as $moduleId) {
			$moduleId = trim((string)$moduleId);

			if ($moduleId !== '') {
				$moduleIds[$moduleId] = true;
			}
		}

		$moduleIds = array_keys($moduleIds);
		$siteId = (string)($params['site_id'] ?? '');

		if ($moduleIds === []) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$prefix = trim((string)($params['prefix'] ?? ''));
		$names = array_values(array_filter(
			array_map('strval', is_array($params['names'] ?? null) ? $params['names'] : []),
			static fn(string $name): bool => $name !== ''
		));
		$result = [];

		foreach ($moduleIds as $moduleId) {
			if (!ModuleAccess::canRead($moduleId, $siteId)) {
				throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
			}

			$options = BxOption::getForModule($moduleId, $siteId);
			ksort($options);
			$result[$moduleId] = [];

			foreach ($options as $name => $value) {
				$name = (string)$name;

				if (OptionData::isForbidden($name)) {
					continue;
				}

				if ($names !== [] && !in_array($name, $names, true)) {
					continue;
				}

				if ($prefix !== '' && !str_starts_with($name, $prefix)) {
					continue;
				}

				$result[$moduleId][$name] = (string)$value;
			}
		}

		return ['options' => $result];
	}
}
