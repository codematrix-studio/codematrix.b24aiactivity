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

#[MutatingCommand(id: 'main:agent.set-active')]
final class AgentSetActive extends AbstractCommand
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
				'active' => [
					'description' => $this->loc('PARAM_ACTIVE'),
					'type' => 'boolean',
				],
			],
			'required' => ['id', 'active'],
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
			$this->loc('HINT_ONLY_ACTIVE'),
			$this->loc('HINT_RECREATE'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['id' => 1, 'active' => false];
	}

	protected function doExecute(array $params): array
	{
		if (!ModuleAccess::canUpdate('main')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$agentId = (int)($params['id'] ?? 0);

		if ($agentId <= 0 || AgentData::get($agentId) === null) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $agentId]));
		}

		$updated = CAgent::Update($agentId, [
			'ACTIVE' => ($params['active'] ?? true) === true ? 'Y' : 'N',
		]);

		if ($updated === false) {
			throw new CommandException($this->loc('ERROR_UPDATE'));
		}

		$agent = AgentData::get($agentId);

		return ['agent' => $agent];
	}
}
