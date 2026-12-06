<?php

declare(strict_types=1);

namespace WD\AI\Command\Highloadblock;

use WD\AI\Access\HighloadBlock as HighloadAccess;
use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'highloadblock:element.edit')]
final class HighloadElementEdit extends AbstractCommand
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
				'block_id' => [
					'description' => $this->loc('PARAM_BLOCK_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'fields' => [
					'additionalProperties' => true,
					'description' => $this->loc('PARAM_FIELDS'),
					'type' => 'object',
				],
			],
			'required' => ['id', 'block_id', 'fields'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'element' => [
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
			$this->loc('HINT_FIELDS'),
			$this->loc('HINT_SYSTEM'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['id' => 1, 'block_id' => 147, 'fields' => ['UF_NAME' => $this->loc('EXAMPLE_VALUE')]];
	}

	protected function doExecute(array $params): array
	{
		$blockId = (int)($params['block_id'] ?? 0);
		$elementId = (int)($params['id'] ?? 0);

		if (!HighloadData::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canUpdate('highloadblock') || !HighloadAccess::canWrite($blockId)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$dataClass = HighloadData::getDataClass($blockId);
		$element = $elementId > 0
			? $dataClass::getByPrimary($elementId)->fetch()
			: false;

		if (!is_array($element)) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND', ['#ID#' => $elementId]));
		}

		$fields = is_array($params['fields'] ?? null) ? $params['fields'] : [];
		$result = $dataClass::update($elementId, $fields);

		if (!$result->isSuccess()) {
			throw new CommandException(implode('; ', $result->getErrorMessages()));
		}

		$updated = $dataClass::getByPrimary($elementId)->fetch();

		if (!is_array($updated)) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return ['element' => $updated];
	}
}
