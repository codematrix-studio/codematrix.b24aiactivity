<?php

declare(strict_types=1);

namespace WD\AI\Command\Iblock;

use CIBlockElement;
use CIBlockResult;

use Bitrix\Main\Type\Date as BxDate;
use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Access\Iblock as IblockAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\IBlock;

#[ReadCommand(id: 'iblock:element.list')]
final class IblockElementList extends AbstractCommand
{
	private const FORBIDDEN_FILTER_FIELDS = [
		'CHECK_PERMISSIONS',
		'IBLOCK_ID',
		'MIN_PERMISSION',
		'PERMISSIONS_BY',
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
				'iblock_id' => [
					'description' => $this->loc('PARAM_IBLOCK_ID'),
					'minimum' => 1,
					'type' => 'integer',
				],
				'filter' => [
					'additionalProperties' => true,
					'description' => $this->loc('PARAM_FILTER'),
					'type' => 'object',
				],
				'order' => [
					'additionalProperties' => true,
					'default' => ['ID' => 'ASC'],
					'description' => $this->loc('PARAM_ORDER'),
					'type' => 'object',
				],
				'select' => [
					'description' => $this->loc('PARAM_SELECT'),
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'limit' => [
					'default' => 10,
					'description' => $this->loc('PARAM_LIMIT'),
					'maximum' => 500,
					'minimum' => 1,
					'type' => 'integer',
				],
				'offset' => [
					'default' => 0,
					'description' => $this->loc('PARAM_OFFSET'),
					'minimum' => 0,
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
				'items' => [
					'items' => [
						'additionalProperties' => true,
						'properties' => RowSchema::schema(IblockData::ELEMENT_FIELDS),
						'type' => 'object',
					],
					'type' => 'array',
				],
				'total' => ['type' => 'integer'],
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
			$this->loc('HINT_FILTER'),
			$this->loc('HINT_SKILL'),
			$this->loc('HINT_ORDER'),
			$this->loc('HINT_SELECT'),
			$this->loc('HINT_LIMIT'),
			$this->loc('HINT_PROPERTIES'),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getExample(): array
	{
		return [
			'iblock_id' => 2,
			'filter' => [
				'ACTIVE' => 'Y',
				'PROPERTY_BRAND' => 'brand-x',
			],
			'limit' => 20,
			'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
			'select' => ['ID', 'NAME', 'SORT'],
		];
	}

	protected function doExecute(array $params): array
	{
		if (!IBlock::includeModule()) {
			throw new CommandException($this->loc('ERROR_MODULE'));
		}

		$iblockId = (int)($params['iblock_id'] ?? 0);

		if ($iblockId <= 0 || !IblockAccess::canReadIblock($iblockId)) {
			throw new CommandException($this->loc('ERROR_IBLOCK_NOT_FOUND', ['#ID#' => $iblockId]));
		}

		$filter = $this->sanitizeFilter(
			is_array($params['filter'] ?? null) ? $params['filter'] : [],
			$iblockId
		);
		$order = $this->buildOrder(is_array($params['order'] ?? null) ? $params['order'] : []);
		$select = $this->buildSelect($params['select'] ?? null);
		$limit = max(1, min((int)($params['limit'] ?? 10), 500));
		$offset = max(0, (int)($params['offset'] ?? 0));
		$nav = ['nTopCount' => $limit];

		if ($offset > 0) {
			$nav['nOffset'] = $offset;
		}

		$result = CIBlockElement::GetList(
			$order,
			$filter,
			false,
			$nav,
			$select
		);

		if (!($result instanceof CIBlockResult)) {
			throw new CommandException($this->loc('ERROR_LIST'));
		}

		$items = [];

		while ($row = $result->Fetch()) {
			$items[] = $this->normalizeRow($row);
		}

		return [
			'items' => $items,
			'total' => $this->count($filter),
		];
	}

	/**
	 * Build and validate the selected fields.
	 *
	 * @return list<string>
	 */
	private function buildSelect(mixed $select): array
	{
		if ($select === null) {
			return array_keys(IblockData::ELEMENT_FIELDS);
		}

		if (!is_array($select)) {
			throw new CommandException($this->loc('ERROR_SELECT'));
		}

		if ($select === []) {
			return array_keys(IblockData::ELEMENT_FIELDS);
		}

		$result = ['ID', 'IBLOCK_ID'];

		foreach ($select as $field) {
			if (!is_string($field)) {
				throw new CommandException($this->loc('ERROR_SELECT'));
			}

			$field = strtoupper(trim($field));

			if ($field === '') {
				continue;
			}

			if (
				!array_key_exists($field, IblockData::ELEMENT_FIELDS)
				&& preg_match(
					'#^(?:PROPERTY_[A-Z0-9_]+(?:\.[A-Z0-9_]+)?|CATALOG_GROUP_[A-Z0-9_]+)$#',
					$field
				) !== 1
			) {
				throw new CommandException($this->loc('ERROR_SELECT'));
			}

			if (!in_array($field, $result, true)) {
				$result[] = $field;
			}
		}

		return $result;
	}

	/**
	 * Normalize known element fields and keep property/catalog fields as-is.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function normalizeRow(array $row): array
	{
		$result = [];

		foreach ($row as $name => $value) {
			if (isset(IblockData::ELEMENT_FIELDS[$name])) {
				$result += RowSchema::normalize([$name => $value], IblockData::ELEMENT_FIELDS);
				continue;
			}

			$result[$name] = $this->normalizeValue($value);
		}

		return $result;
	}

	private function normalizeValue(mixed $value): mixed
	{
		if ($value instanceof BxDateTime) {
			return $value->format('Y-m-d H:i:s');
		}

		if ($value instanceof BxDate) {
			return $value->format('Y-m-d');
		}

		return $value;
	}

	/**
	 * Force the module filter restrictions and remove unsafe keys at any depth.
	 *
	 * @param array<mixed> $filter
	 * @return array<mixed>
	 */
	private function sanitizeFilter(array $filter, int $iblockId): array
	{
		$result = [
			'CHECK_PERMISSIONS' => 'Y',
			'IBLOCK_ID' => $iblockId,
		];
		$userFilter = $this->removeRestrictedFilter($filter);

		if ($userFilter !== []) {
			$result[] = $userFilter;
		}

		return $result;
	}

	/**
	 * Remove fields that can bypass iblock and permission restrictions.
	 *
	 * @param array<mixed> $filter
	 * @return array<mixed>
	 */
	private function removeRestrictedFilter(array $filter): array
	{
		$result = [];

		foreach ($filter as $key => $value) {
			if (is_int($key) && is_array($value)) {
				$result[$key] = $this->removeRestrictedFilter($value);
				continue;
			}

			$name = $this->filterField((string)$key);

			if (in_array($name, self::FORBIDDEN_FILTER_FIELDS, true)) {
				continue;
			}

			if ($name === 'SUBQUERY' && is_array($value)) {
				$value = $this->sanitizeSubquery($value);
			}

			$result[$key] = $value;
		}

		return $result;
	}

	/**
	 * @param array<mixed> $subquery
	 * @return array<mixed>
	 */
	private function sanitizeSubquery(array $subquery): array
	{
		if (is_array($subquery['FILTER'] ?? null)) {
			$subquery['FILTER'] = $this->removeRestrictedFilter($subquery['FILTER']);
		}

		return $subquery;
	}

	/**
	 * Strip filter operators to get the field name.
	 */
	private function filterField(string $key): string
	{
		return strtoupper((string)preg_replace('#^[!%<>=?]+#', '', $key));
	}

	/**
	 * @param array<mixed> $order
	 * @return array<string, mixed>
	 */
	private function buildOrder(array $order): array
	{
		$result = [];

		foreach ($order as $field => $direction) {
			$field = trim((string)$field);

			if ($field === '') {
				continue;
			}

			if (preg_match('#^[A-Za-z0-9_.\-]+$#', $field) !== 1) {
				throw new CommandException($this->loc('ERROR_ORDER'));
			}

			if (is_array($direction)) {
				$ids = array_values(array_filter(
					array_map('intval', $direction),
					static fn(int $id): bool => $id > 0
				));

				if ($field !== 'ID' || $ids === []) {
					throw new CommandException($this->loc('ERROR_ORDER'));
				}

				$result[$field] = $ids;
				continue;
			}

			$value = strtoupper(trim((string)$direction));

			if (!in_array($value, ['ASC', 'DESC', 'NULLS,ASC', 'ASC,NULLS', 'NULLS,DESC', 'DESC,NULLS'], true)) {
				throw new CommandException($this->loc('ERROR_ORDER'));
			}

			$result[$field] = $value;
		}

		return $result === [] ? ['ID' => 'ASC'] : $result;
	}

	/**
	 * Count all elements matching the filter.
	 *
	 * @param array<mixed> $filter
	 */
	private function count(array $filter): int
	{
		$result = CIBlockElement::GetList([], $filter, []);

		// An empty group-by switches GetList() to a COUNT(*) query and returns
		// the value as a numeric string; a CIBlockResult means access was denied.
		return is_numeric($result) ? (int)$result : 0;
	}
}
