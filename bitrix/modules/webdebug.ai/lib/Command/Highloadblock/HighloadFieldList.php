<?php

declare(strict_types=1);

namespace WD\AI\Command\Highloadblock;

use CUserTypeManager;

use WD\AI\Access\HighloadBlock as HighloadAccess;
use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'highloadblock:field.list')]
final class HighloadFieldList extends AbstractCommand
{
	/**
	 * @var list<string>
	 */
	private const BOOL_FIELDS = [
		'EDIT_IN_LIST',
		'IS_SEARCHABLE',
		'MANDATORY',
		'MULTIPLE',
		'SHOW_IN_LIST',
	];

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
			],
			'required' => ['block_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'additionalProperties' => true,
						'type' => 'object',
					],
					'type' => 'array',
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
			$this->loc('HINT_KEYS'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['block_id' => 147];
	}

	protected function doExecute(array $params): array
	{
		$blockId = (int)($params['block_id'] ?? 0);

		if (!HighloadData::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canRead('highloadblock') || !HighloadAccess::canRead($blockId)) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		/** @var CUserTypeManager $USER_FIELD_MANAGER */
		global $USER_FIELD_MANAGER;

		$fields = $USER_FIELD_MANAGER->GetUserFields(
			'HLBLOCK_' . $blockId,
			0,
			LANGUAGE_ID
		);
		$items = [];

		foreach ($fields as $name => $field) {
			$field['FIELD_NAME'] = (string)($field['FIELD_NAME'] ?? $name);
			$field['ID'] = (int)($field['ID'] ?? 0);
			$field['SORT'] = (int)($field['SORT'] ?? 0);

			foreach (self::BOOL_FIELDS as $boolField) {
				if (array_key_exists($boolField, $field)) {
					$field[$boolField] = (string)$field[$boolField] === 'Y';
				}
			}

			$items[] = $field;
		}

		return ['items' => $items];
	}
}
