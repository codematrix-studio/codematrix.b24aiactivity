<?php

declare(strict_types=1);

namespace WD\AI\Change;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Support\Json;

/**
 * Read model of the change history.
 */
final class ChangeQuery
{
	private const DEFAULT_LIMIT = 50;

	private const MAX_LIMIT = 200;

	/**
	 * @param array<string, mixed> $filters
	 * @return array{items: list<array<string, mixed>>, total: int, page: int, limit: int}
	 */
	public function getList(array $filters, int $page = 1, int $limit = self::DEFAULT_LIMIT): array
	{
		$limit = max(1, min($limit, self::MAX_LIMIT));
		$page = max(1, $page);
		$filter = $this->buildFilter($filters);
		$total = count(ChangeTable::query()
			->setSelect(['ID'])
			->setFilter($filter)
			->fetchAll());

		$rows = ChangeTable::query()
			->setSelect($this->getListSelect())
			->setFilter($filter)
			->setOrder(['ID' => 'DESC'])
			->setLimit($limit)
			->setOffset(($page - 1) * $limit)
			->fetchAll();

		return [
			'items' => array_values(array_map(
				fn(array $row): array => $this->formatChange($row),
				$rows
			)),
			'limit' => $limit,
			'page' => $page,
			'total' => $total,
		];
	}

	/**
	 * @return array{change: array<string, mixed>, files: list<array<string, mixed>>}|null
	 */
	public function getChange(int $id): ?array
	{
		$row = ChangeTable::query()
			->setSelect($this->getDetailSelect())
			->setFilter(['=ID' => $id])
			->setLimit(1)
			->fetch();

		if (!is_array($row)) {
			return null;
		}

		$files = FileRevisionTable::query()
			->setSelect([
				'AFTER_HASH',
				'AFTER_SIZE',
				'AFTER_STORED',
				'BEFORE_HASH',
				'BEFORE_SIZE',
				'BEFORE_STORED',
				'CHANGE_ID',
				'ID',
				'IS_BINARY',
				'PATH',
				'SCOPE',
				'SITE_ROOT_HASH',
				'STORAGE_ROOT',
			])
			->setFilter(['=CHANGE_ID' => $id])
			->setOrder(['ID' => 'ASC'])
			->fetchAll();

		return [
			'change' => $this->formatChange($row),
			'files' => array_values(array_map(
				fn(array $file): array => $this->formatFile($file),
				$files
			)),
		];
	}

	/**
	 * @param array<string, mixed> $filters
	 * @return array<string, mixed>
	 */
	private function buildFilter(array $filters): array
	{
		$filter = [];
		$exact = [
			'command_id' => 'COMMAND_ID',
			'conversation_id' => 'CONVERSATION_ID',
			'source' => 'SOURCE',
			'status' => 'STATUS',
			'task_id' => 'TASK_ID',
			'user_id' => 'USER_ID',
		];

		foreach ($exact as $input => $field) {
			$value = $filters[$input] ?? null;

			if ($value !== null && $value !== '' && $value !== 0) {
				$filter['=' . $field] = is_int($value) ? $value : (string)$value;
			}
		}

		$revertible = $filters['revertible'] ?? null;

		if ($revertible === 'Y' || $revertible === 'N') {
			$filter['=REVERTIBLE'] = $revertible;
		}

		$from = $this->parseDate($filters['date_from'] ?? null);

		if ($from !== null) {
			$filter['>=CREATED_AT'] = $from;
		}

		$to = $this->parseDate($filters['date_to'] ?? null, true);

		if ($to !== null) {
			$filter['<=CREATED_AT'] = $to;
		}

		return $filter;
	}

	/**
	 * @return list<string>
	 */
	private function getListSelect(): array
	{
		return [
			'COMMAND_ID',
			'CONVERSATION_ID',
			'CREATED_AT',
			'ERROR',
			'FINISHED_AT',
			'ID',
			'MODE',
			'REVERTED_AT',
			'REVERTIBLE',
			'SITE_ID',
			'SOURCE',
			'STATUS',
			'STORAGE_ERROR',
			'TASK_ID',
			'TOOL_CALL_ID',
			'USER_ID',
		];
	}

	/**
	 * @return list<string>
	 */
	private function getDetailSelect(): array
	{
		return [
			...$this->getListSelect(),
			'CORRELATION_ID',
			'REQUEST_JSON',
			'RESULT_JSON',
		];
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function formatChange(array $row): array
	{
		return [
			'COMMAND_ID' => (string)($row['COMMAND_ID'] ?? ''),
			'CONVERSATION_ID' => (int)($row['CONVERSATION_ID'] ?? 0),
			'CORRELATION_ID' => (string)($row['CORRELATION_ID'] ?? ''),
			'CREATED_AT' => $this->formatDate($row['CREATED_AT'] ?? null),
			'ERROR' => (string)($row['ERROR'] ?? ''),
			'FINISHED_AT' => $this->formatDate($row['FINISHED_AT'] ?? null),
			'ID' => (int)($row['ID'] ?? 0),
			'MODE' => (string)($row['MODE'] ?? ''),
			'REQUEST' => Json::tryDecode((string)($row['REQUEST_JSON'] ?? '')),
			'RESULT' => Json::tryDecode((string)($row['RESULT_JSON'] ?? '')),
			'REVERTED_AT' => $this->formatDate($row['REVERTED_AT'] ?? null),
			'REVERTIBLE' => (string)($row['REVERTIBLE'] ?? 'N') === 'Y',
			'SITE_ID' => (string)($row['SITE_ID'] ?? ''),
			'SOURCE' => (string)($row['SOURCE'] ?? ''),
			'STATUS' => (string)($row['STATUS'] ?? ''),
			'STORAGE_ERROR' => (string)($row['STORAGE_ERROR'] ?? ''),
			'TASK_ID' => (int)($row['TASK_ID'] ?? 0),
			'TOOL_CALL_ID' => (string)($row['TOOL_CALL_ID'] ?? ''),
			'USER_ID' => (int)($row['USER_ID'] ?? 0),
		];
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function formatFile(array $row): array
	{
		return [
			'AFTER_HASH' => (string)($row['AFTER_HASH'] ?? ''),
			'AFTER_SIZE' => (int)($row['AFTER_SIZE'] ?? 0),
			'AFTER_STORED' => (string)($row['AFTER_STORED'] ?? 'N') === 'Y',
			'BEFORE_HASH' => (string)($row['BEFORE_HASH'] ?? ''),
			'BEFORE_SIZE' => (int)($row['BEFORE_SIZE'] ?? 0),
			'BEFORE_STORED' => (string)($row['BEFORE_STORED'] ?? 'N') === 'Y',
			'CHANGE_ID' => (int)($row['CHANGE_ID'] ?? 0),
			'ID' => (int)($row['ID'] ?? 0),
			'IS_BINARY' => (string)($row['IS_BINARY'] ?? 'N') === 'Y',
			'PATH' => (string)($row['PATH'] ?? ''),
			'SCOPE' => (string)($row['SCOPE'] ?? ''),
			'SITE_ROOT_HASH' => (string)($row['SITE_ROOT_HASH'] ?? ''),
			'STORAGE_ROOT' => (string)($row['STORAGE_ROOT'] ?? ''),
		];
	}

	private function formatDate(mixed $value): ?string
	{
		return $value instanceof BxDateTime ? $value->format('c') : null;
	}

	private function parseDate(mixed $value, bool $endOfDay = false): ?BxDateTime
	{
		if (!is_string($value) || trim($value) === '') {
			return null;
		}

		$value = trim($value);

		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
			$value .= $endOfDay ? ' 23:59:59' : ' 00:00:00';
		}

		try {
			return new BxDateTime($value, 'Y-m-d H:i:s');
		} catch (\Throwable) {
			return null;
		}
	}
}
