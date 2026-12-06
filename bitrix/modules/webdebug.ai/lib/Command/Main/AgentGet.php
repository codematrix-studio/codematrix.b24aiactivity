<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;

#[ReadCommand(id: 'main:agent.get')]
final class AgentGet extends AbstractCommand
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

	protected function doExecute(array $params): array
	{
		if (!ModuleAccess::canRead('main')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$agentId = (int)($params['id'] ?? 0);
		$agent = $agentId > 0 ? AgentData::get($agentId) : null;

		if ($agent === null) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $agentId]));
		}

		return ['agent' => $agent];
	}
}
