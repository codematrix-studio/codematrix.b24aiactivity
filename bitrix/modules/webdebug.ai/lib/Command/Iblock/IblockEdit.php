<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlock;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\MutatingCommand;
use WD\AI\Bitrix\IBlock;

#[MutatingCommand(id: 'iblock:iblock.edit')]
final class IblockEdit extends AbstractCommand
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
				'iblock_id' => [
					'description' => $this->loc('PARAM_IBLOCK_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'fields' => [
					'additionalProperties' => false,
					'description' => $this->loc('PARAM_FIELDS'),
					'properties' => [
						'active' => [
							'description' => $this->loc('PARAM_ACTIVE'),
							'type' => 'boolean',
						],
						'code' => [
							'description' => $this->loc('PARAM_CODE'),
							'type' => 'string',
						],
						'description' => [
							'description' => $this->loc('PARAM_DESCRIPTION'),
							'type' => 'string',
						],
						'name' => [
							'description' => $this->loc('PARAM_NAME'),
							'minLength' => 1,
							'type' => 'string',
						],
						'sort' => [
							'description' => $this->loc('PARAM_SORT'),
							'maximum' => 1000000,
							'minimum' => 0,
							'type' => 'integer',
						],
					],
					'type' => 'object',
				],
			],
			'required' => ['iblock_id', 'fields'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return (new IblockGet())->getResult();
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$iblockId = (int)($params['iblock_id'] ?? 0);
		$fields = $this->buildFields($params['fields'] ?? null);

		if ($fields === []) {
			throw new CommandException($this->loc('ERROR_FIELDS'));
		}

		if (!IblockAccess::canEditIblock($iblockId)) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND_WRITE'));
		}

		$iblock = new CIBlock();

		if (!$iblock->Update($iblockId, $fields)) {
			throw new CommandException(
				trim($iblock->LAST_ERROR) !== ''
					? $iblock->LAST_ERROR
					: $this->loc('ERROR_UPDATE')
			);
		}

		return ['iblock' => IblockSnapshot::read($iblockId)];
	}

	/**
	 * Build the Bitrix fields from the command parameters.
	 *
	 * @return array<string, mixed>
	 */
	private function buildFields(mixed $fields): array
	{
		if (!is_array($fields)) {
			return [];
		}

		$result = [];

		if (array_key_exists('active', $fields)) {
			$result['ACTIVE'] = $fields['active'] === true ? 'Y' : 'N';
		}

		if (array_key_exists('sort', $fields)) {
			$result['SORT'] = max(0, min((int)$fields['sort'], 1000000));
		}

		foreach (['code' => 'CODE', 'description' => 'DESCRIPTION', 'name' => 'NAME'] as $name => $field) {
			if (!array_key_exists($name, $fields) || !is_string($fields[$name])) {
				continue;
			}

			$value = trim($fields[$name]);

			if ($name === 'name' && $value === '') {
				throw new CommandException($this->loc('ERROR_NAME_EMPTY'));
			}

			$result[$field] = $value;
		}

		return $result;
	}
}
