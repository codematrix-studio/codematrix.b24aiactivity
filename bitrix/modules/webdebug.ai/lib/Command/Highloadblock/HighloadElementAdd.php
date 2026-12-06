<?php

declare(strict_types=1);

namespace WD\AI\Command\Highloadblock;

use WD\AI\Access\HighloadBlock as HighloadAccess;
use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'highloadblock:element.add')]
final class HighloadElementAdd extends AbstractCommand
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
			'required' => ['block_id', 'fields'],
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
			$this->loc('HINT_ID'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['block_id' => 147, 'fields' => ['UF_NAME' => $this->loc('EXAMPLE_VALUE')]];
	}

	protected function doExecute(array $params): array
	{
		$blockId = (int)($params['block_id'] ?? 0);

		if (!HighloadData::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canUpdate('highloadblock') || !HighloadAccess::canWrite($blockId)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$fields = is_array($params['fields'] ?? null) ? $params['fields'] : [];
		$dataClass = HighloadData::getDataClass($blockId);
		$result = $dataClass::add($fields);

		if (!$result->isSuccess()) {
			throw new CommandException(implode('; ', $result->getErrorMessages()));
		}

		$elementId = (int)$result->getId();
		$element = $dataClass::getByPrimary($elementId)->fetch();

		if (!is_array($element)) {
			throw new CommandException($this->loc('ERROR_LOST'));
		}

		return ['element' => $element];
	}
}
