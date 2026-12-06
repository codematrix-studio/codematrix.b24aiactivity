<?php

declare(strict_types=1);

namespace WD\AI\Command\Diag;

use CAgent;

use WD\AI\Access\Module as ModuleAccess;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\Main\AgentData;

#[ReadCommand(id: 'diag:agent.list')]
final class AgentList extends AbstractCommand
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
				'module_id' => [
					'description' => $this->loc('PARAM_MODULE_ID'),
					'type' => 'string',
				],
				'active' => [
					'description' => $this->loc('PARAM_ACTIVE'),
					'type' => 'boolean',
				],
				'running' => [
					'description' => $this->loc('PARAM_RUNNING'),
					'type' => 'boolean',
				],
				'search' => [
					'description' => $this->loc('PARAM_SEARCH'),
					'type' => 'string',
				],
				'limit' => [
					'default' => 100,
					'description' => $this->loc('PARAM_LIMIT'),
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
			'type' => 'object',
		];
	}

	/**
	 * @return list<string>
	 */
	public function getHints(): array
	{
		return [$this->loc('HINT_FORMAT')];
	}

	public function getResult(): array
	{
		return [
			'properties' => [
				'headers' => [
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'items' => [
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'summary' => [
					'properties' => [
						'active' => ['type' => 'integer'],
						'inactive' => ['type' => 'integer'],
						'overdue' => ['type' => 'integer'],
						'retry' => ['type' => 'integer'],
						'running' => ['type' => 'integer'],
						'total' => ['type' => 'integer'],
					],
					'type' => 'object',
				],
			],
			'type' => 'object',
		];
	}

	protected function doExecute(array $params): array
	{
		if (!ModuleAccess::canRead('main')) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$filter = [];
		$moduleId = trim((string)($params['module_id'] ?? ''));

		if ($moduleId !== '') {
			$filter['MODULE_ID'] = $moduleId;
		}

		if (is_bool($params['active'] ?? null)) {
			$filter['ACTIVE'] = $params['active'] ? 'Y' : 'N';
		}

		if (is_bool($params['running'] ?? null)) {
			$filter['RUNNING'] = $params['running'] ? 'Y' : 'N';
		}

		$search = trim((string)($params['search'] ?? ''));

		if ($search !== '') {
			$filter['NAME'] = '%' . $search . '%';
		}

		$limit = max(1, (int)($params['limit'] ?? 100));
		$offset = max(0, (int)($params['offset'] ?? 0));
		$items = [];
		$skipped = 0;
		$result = CAgent::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], $filter);

		while ($row = $result->Fetch()) {
			if ($skipped < $offset) {
				$skipped++;
				continue;
			}

			$items[] = $this->formatItem(AgentData::normalize($row));

			if (count($items) >= $limit) {
				break;
			}
		}

		return [
			'headers' => array_keys(AgentData::FIELDS),
			'items' => $items,
			'summary' => $this->summary(),
		];
	}

	/**
	 * Render an agent as a tab-separated row.
	 *
	 * @param array<string, mixed> $item
	 * @return string
	 */
	private function formatItem(array $item): string
	{
		$values = [];

		foreach (array_keys(AgentData::FIELDS) as $field) {
			$value = $item[$field] ?? null;

			if ($value === null || $value === false || $value === '') {
				$values[] = '—';
			} elseif ($value === true) {
				$values[] = 'Y';
			} else {
				$values[] = str_replace(["\t", "\r", "\n"], ' ', (string)$value);
			}
		}

		return implode("\t", $values);
	}

	/**
	 * Build a summary over all agents, ignoring filters and limit.
	 *
	 * @return array<string, int>
	 */
	private function summary(): array
	{
		$result = [
			'active' => 0,
			'inactive' => 0,
			'overdue' => 0,
			'retry' => 0,
			'running' => 0,
			'total' => 0,
		];
		$now = time();
		$agents = CAgent::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], []);

		while ($row = $agents->Fetch()) {
			$item = AgentData::normalize($row);
			$result['total']++;

			if (($item['ACTIVE'] ?? false) === true) {
				$result['active']++;
			} else {
				$result['inactive']++;
			}

			if (($item['RUNNING'] ?? false) === true) {
				$result['running']++;
			}

			if (($item['RETRY_COUNT'] ?? 0) > 0) {
				$result['retry']++;
			}

			$next = $item['NEXT_EXEC'] ?? null;

			if (
				($item['ACTIVE'] ?? false) === true
				&& is_string($next)
				&& $next !== ''
				&& (strtotime($next) ?: 0) < $now
			) {
				$result['overdue']++;
			}
		}

		return $result;
	}
}
