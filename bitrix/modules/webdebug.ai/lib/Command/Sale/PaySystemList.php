<?php

declare(strict_types=1);

namespace WD\AI\Command\Sale;

use Bitrix\Main\Loader as BxLoader;
use Bitrix\Sale\PaySystem\Manager as BxPaySystem;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;

#[ReadCommand(id: 'sale:pay-system.list')]
final class PaySystemList extends AbstractCommand
{
	/**
	 * @var array<string, string>
	 */
	private const FIELDS = [
		'ID' => 'int',
		'PAY_SYSTEM_ID' => 'int',
		'PERSON_TYPE_ID' => 'int',
		'NAME' => 'string',
		'PSA_NAME' => 'string',
		'CODE' => 'string',
		'ACTIVE' => 'bool',
		'SORT' => 'int',
		'DESCRIPTION' => 'string',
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
				'active' => [
					'description' => $this->loc('PARAM_ACTIVE'),
					'type' => 'boolean',
				],
			],
			'type' => 'object',
		];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'items' => [
					'items' => [
						'properties' => RowSchema::schema(self::FIELDS),
						'type' => 'object',
					],
					'type' => 'array',
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		if (!BxLoader::includeModule('sale')) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		if (!ModuleAccess::canRead('sale')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$filter = [];

		if (is_bool($params['active'] ?? null)) {
			$filter['=ACTIVE'] = $params['active'] ? 'Y' : 'N';
		}

		$items = [];

		$result = BxPaySystem::getList([
			'filter' => $filter,
			'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
			'select' => array_keys(self::FIELDS),
		]);

		while ($row = $result->fetch()) {
			$items[] = RowSchema::normalize($row, self::FIELDS);
		}

		return ['items' => $items];
	}
}
