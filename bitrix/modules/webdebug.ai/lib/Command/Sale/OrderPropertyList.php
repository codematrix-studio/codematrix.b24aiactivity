<?php

declare(strict_types=1);

namespace WD\AI\Command\Sale;

use Bitrix\Main\Loader as BxLoader;
use Bitrix\Sale\Internals\OrderPropsTable as BxOrderProps;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;

#[ReadCommand(id: 'sale:order-property.list')]
final class OrderPropertyList extends AbstractCommand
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
				'person_type_id' => [
					'description' => $this->loc('PARAM_PERSON_TYPE_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'active' => [
					'description' => $this->loc('PARAM_ACTIVE'),
					'type' => 'boolean',
				],
				'limit' => [
					'default' => 100,
					'description' => $this->loc('PARAM_LIMIT'),
					'maximum' => 500,
					'minimum' => 1,
					'type' => 'integer',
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
						'additionalProperties' => true,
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
		$personTypeId = (int)($params['person_type_id'] ?? 0);

		if ($personTypeId > 0) {
			$filter['=PERSON_TYPE_ID'] = $personTypeId;
		}

		if (is_bool($params['active'] ?? null)) {
			$filter['=ACTIVE'] = $params['active'] ? 'Y' : 'N';
		}

		$limit = max(1, min((int)($params['limit'] ?? 100), 500));
		$rows = BxOrderProps::getList([
			'filter' => $filter,
			'limit' => $limit,
			'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
			'select' => ['*'],
		])->fetchAll();
		$entity = BxOrderProps::getEntity();

		return [
			'items' => array_map(
				static fn(array $row): array => SaleData::normalize($row, $entity),
				$rows
			),
		];
	}
}
