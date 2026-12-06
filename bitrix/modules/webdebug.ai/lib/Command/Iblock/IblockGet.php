<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlock;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Bitrix\IBlock;

#[ReadCommand(id: 'iblock:iblock.get')]
final class IblockGet extends AbstractCommand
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
			],
			'required' => ['iblock_id'],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'iblock' => [
					'properties' => [
						'active' => ['type' => 'boolean'],
						'code' => ['type' => 'string'],
						'description' => ['type' => 'string'],
						'detail_page_url' => ['type' => 'string'],
						'id' => ['type' => 'integer'],
						'list_page_url' => ['type' => 'string'],
						'name' => ['type' => 'string'],
						'section_page_url' => ['type' => 'string'],
						'sites' => [
							'items' => ['type' => 'string'],
							'type' => 'array',
						],
						'sort' => ['type' => 'integer'],
						'type' => ['type' => 'string'],
					],
					'type' => 'object',
				],
				'fields' => [
					'items' => [
						'properties' => [
							'CODE' => ['type' => 'string'],
							'DEFAULT_VALUE' => ['type' => ['string', 'array', 'null']],
							'IS_REQUIRED' => ['type' => 'boolean'],
							'NAME' => ['type' => 'string'],
							'VISIBLE' => ['type' => 'boolean'],
						],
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
			$this->loc('HINT_CHECK'),
			$this->loc('HINT_FIELDS'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return ['iblock_id' => 2];
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$iblockId = (int)($params['iblock_id'] ?? 0);

		if (!IblockAccess::canReadIblock($iblockId)) {
			throw new CommandException($this->loc('ERROR_NOT_FOUND'));
		}

		return [
			'fields' => $this->fields($iblockId),
			'iblock' => IblockSnapshot::read($iblockId),
		];
	}

	/**
	 * Read the iblock field settings.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function fields(int $iblockId): array
	{
		$result = [];

		foreach (CIBlock::GetFields($iblockId) as $code => $field) {
			$result[] = [
				'CODE' => (string)$code,
				'DEFAULT_VALUE' => $field['DEFAULT_VALUE'] ?? null,
				'IS_REQUIRED' => (string)($field['IS_REQUIRED'] ?? 'N') === 'Y',
				'NAME' => (string)($field['NAME'] ?? ''),
				'VISIBLE' => (string)($field['VISIBLE'] ?? 'N') === 'Y',
			];
		}

		return $result;
	}
}
