<?php

declare(strict_types=1);

namespace WD\AI\Command\Highloadblock;

use WD\AI\Access\HighloadBlock as HighloadAccess;
use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;

#[MutatingCommand(id: 'highloadblock:element.delete')]
final class HighloadElementDelete extends AbstractCommand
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
			],
			'required' => ['id', 'block_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'element' => [
					'properties' => [
						'DELETED' => ['type' => 'boolean'],
						'ID' => ['type' => 'integer'],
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
			$this->loc('HINT_IRREVERSIBLE'),
			$this->loc('HINT_BLOCK'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['id' => 1, 'block_id' => 147];
	}

	protected function doExecute(array $params): array
	{
		$blockId = (int)($params['block_id'] ?? 0);
		$elementId = (int)($params['id'] ?? 0);

		if (!HighloadData::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canUpdate('highloadblock') || !HighloadAccess::canDelete($blockId)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$dataClass = HighloadData::getDataClass($blockId);
		$result = $dataClass::delete($elementId);

		if (!$result->isSuccess()) {
			throw new CommandException(implode('; ', $result->getErrorMessages()));
		}

		return [
			'element' => [
				'DELETED' => true,
				'ID' => $elementId,
			],
		];
	}
}
