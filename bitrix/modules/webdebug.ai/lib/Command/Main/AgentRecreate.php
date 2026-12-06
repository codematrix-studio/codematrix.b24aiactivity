<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CAgent;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Command\RowSchema;

#[MutatingCommand(id: 'main:agent.recreate')]
final class AgentRecreate extends AbstractCommand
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
				'id' => [
					'description' => $this->loc('PARAM_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'interval' => [
					'description' => $this->loc('PARAM_INTERVAL'),
					'minimum' => 0,
					'type' => 'integer',
				],
				'next_exec' => [
					'description' => $this->loc('PARAM_NEXT_EXEC'),
					'type' => 'string',
				],
				'is_period' => [
					'description' => $this->loc('PARAM_IS_PERIOD'),
					'type' => 'boolean',
				],
				'sort' => [
					'description' => $this->loc('PARAM_SORT'),
					'minimum' => 0,
					'type' => 'integer',
				],
				'active' => [
					'description' => $this->loc('PARAM_ACTIVE'),
					'type' => 'boolean',
				],
			],
			'required' => ['id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'agent' => [
					'properties' => RowSchema::schema(AgentData::FIELDS),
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
			$this->loc('HINT_USE'),
			$this->loc('HINT_LIST'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['id' => 1, 'interval' => 3600, 'active' => true];
	}

	protected function doExecute(array $params): array
	{
		if (!ModuleAccess::canUpdate('main')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$agentId = (int)($params['id'] ?? 0);
		$agent = $agentId > 0 ? AgentData::get($agentId) : null;

		if ($agent === null) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $agentId]));
		}

		$interval = max(0, (int)($params['interval'] ?? $agent['AGENT_INTERVAL'] ?? 86400));
		$nextExec = array_key_exists('next_exec', $params)
			? (string)$params['next_exec']
			: (string)($agent['NEXT_EXEC'] ?? '');
		$isPeriod = array_key_exists('is_period', $params)
			? (bool)$params['is_period']
			: (bool)($agent['IS_PERIOD'] ?? false);
		$sort = max(0, (int)($params['sort'] ?? $agent['SORT'] ?? 100));
		$active = array_key_exists('active', $params)
			? (bool)$params['active']
			: (bool)($agent['ACTIVE'] ?? true);
		$userId = (int)($agent['USER_ID'] ?? 0);

		if (!CAgent::Delete($agentId)) {
			throw new CommandException($this->loc('ERROR_DELETE'));
		}

		$newId = (int)CAgent::AddAgent(
			(string)$agent['NAME'],
			(string)$agent['MODULE_ID'],
			$isPeriod ? 'Y' : 'N',
			$interval,
			'',
			$active ? 'Y' : 'N',
			$nextExec,
			$sort,
			$userId > 0 ? $userId : false
		);

		if ($newId <= 0) {
			throw new CommandException($this->loc('ERROR_CREATE'));
		}

		$created = AgentData::get($newId);

		if ($created === null) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return ['agent' => $created];
	}
}
