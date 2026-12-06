<?php

declare(strict_types=1);

namespace WD\AI\Audit;

use Bitrix\Main\Type\DateTime as BxDateTime;

use WD\AI\Support\Json;

/**
 * Read model for the admin audit panel.
 */
final class AuditQuery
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
		$total = count(AuditTable::query()
			->setSelect(['ID'])
			->setFilter($filter)
			->fetchAll());

		$rows = AuditTable::query()
			->setSelect($this->getSelect())
			->setFilter($filter)
			->setOrder(['ID' => 'DESC'])
			->setLimit($limit)
			->setOffset(($page - 1) * $limit)
			->fetchAll();

		return [
			'items' => array_values(array_map(
				fn(array $row): array => $this->formatEvent($row),
				$rows
			)),
			'limit' => $limit,
			'page' => $page,
			'total' => $total,
		];
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function getAttempt(string $correlationId): array
	{
		$rows = AuditTable::query()
			->setSelect($this->getSelect())
			->setFilter(['=CORRELATION_ID' => $correlationId])
			->setOrder(['ID' => 'ASC'])
			->fetchAll();

		return array_values(array_map(
			fn(array $row): array => $this->formatEvent($row),
			$rows
		));
	}

	/**
	 * @param array<string, mixed> $filters
	 * @return array<string, mixed>
	 */
	private function buildFilter(array $filters): array
	{
		$filter = [
			'@EVENT' => AuditEventType::finalValues(),
		];

		$exact = [
			'command_id' => 'COMMAND_ID',
			'conversation_id' => 'CONVERSATION_ID',
			'reason' => 'REASON',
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

		$from = $this->parseDate($filters['date_from'] ?? null);

		if ($from !== null) {
			$filter['>=CREATED_AT'] = $from;
		}

		$to = $this->parseDate($filters['date_to'] ?? null, true);

		if ($to !== null) {
			$filter['<=CREATED_AT'] = $to;
		}

		$search = is_string($filters['search'] ?? null) ? trim($filters['search']) : '';

		if ($search !== '') {
			$filter['%ERROR'] = $search;
		}

		return $filter;
	}

	/**
	 * @return list<string>
	 */
	private function getSelect(): array
	{
		return [
			'COMMAND_ID',
			'CONVERSATION_ID',
			'CORRELATION_ID',
			'CREATED_AT',
			'DURATION_MS',
			'ERROR',
			'EVENT',
			'ID',
			'MODE',
			'REASON',
			'REQUEST',
			'RESULT',
			'SOURCE',
			'STAGE',
			'STATUS',
			'TASK_ID',
			'TOOL_CALL_ID',
			'USER_ID',
		];
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private function formatEvent(array $row): array
	{
		return [
			'COMMAND_ID' => (string)($row['COMMAND_ID'] ?? ''),
			'CONVERSATION_ID' => (int)($row['CONVERSATION_ID'] ?? 0),
			'CORRELATION_ID' => (string)($row['CORRELATION_ID'] ?? ''),
			'CREATED_AT' => $row['CREATED_AT'] instanceof BxDateTime
				? $row['CREATED_AT']->format('c')
				: null,
			'DURATION_MS' => (int)($row['DURATION_MS'] ?? 0),
			'ERROR' => is_string($row['ERROR'] ?? null) ? $row['ERROR'] : '',
			'EVENT' => (string)($row['EVENT'] ?? ''),
			'ID' => (int)($row['ID'] ?? 0),
			'MODE' => (string)($row['MODE'] ?? ''),
			'REASON' => (string)($row['REASON'] ?? ''),
			'REQUEST' => Json::tryDecode((string)($row['REQUEST'] ?? '')),
			'RESULT' => Json::tryDecode((string)($row['RESULT'] ?? '')),
			'SOURCE' => (string)($row['SOURCE'] ?? ''),
			'STAGE' => (string)($row['STAGE'] ?? ''),
			'STATUS' => (string)($row['STATUS'] ?? ''),
			'TASK_ID' => (int)($row['TASK_ID'] ?? 0),
			'TOOL_CALL_ID' => (string)($row['TOOL_CALL_ID'] ?? ''),
			'USER_ID' => (int)($row['USER_ID'] ?? 0),
		];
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
