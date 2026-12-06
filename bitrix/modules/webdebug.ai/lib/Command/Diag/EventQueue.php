<?php

declare(strict_types=1);

namespace WD\AI\Command\Diag;

use Bitrix\Main\Mail\Internal\EventTable as BxEvent;
use Bitrix\Main\ORM\Fields\ExpressionField;

use WD\AI\Bitrix\Site as SiteHelper;
use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\CommandException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;

#[ReadCommand(id: 'diag:event.queue')]
final class EventQueue extends AbstractCommand
{
	private const STATUS_NAMES = [
		'0' => 'no template',
		'Y' => 'success',
		'N' => 'in queue',
		'F' => 'failed',
	];

	private const EVENT_HEADERS = [
		'ID',
		'EVENT_NAME',
		'MESSAGE_ID',
		'DATE_INSERT',
		'DATE_EXEC',
		'DUPLICATE',
		'LANGUAGE_ID',
	];

	/**
	 * @var array<string, string>
	 */
	private const EVENT_FIELDS = [
		'ID' => 'int',
		'EVENT_NAME' => 'string',
		'MESSAGE_ID' => 'int',
		'DATE_INSERT' => 'datetime',
		'DATE_EXEC' => 'datetime',
		'DUPLICATE' => 'string',
		'LANGUAGE_ID' => 'string',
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
				'site_id' => [
					'description' => $this->loc('PARAM_SITE_ID'),
					'type' => 'string',
				],
			],
			'type' => 'object',
		];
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
					'additionalProperties' => [
						'properties' => [
							'0' => $this->statusSchema(),
							'F' => $this->statusSchema(),
							'N' => $this->statusSchema(),
							'Y' => $this->statusSchema(),
							'total' => ['type' => 'integer'],
						],
						'type' => 'object',
					],
					'type' => 'object',
				],
				'statuses' => [
					'additionalProperties' => ['type' => 'string'],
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
			$this->loc('HINT_FILTER'),
			$this->loc('HINT_STATUSES'),
			$this->loc('HINT_FORMAT'),
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::canViewOtherSettings()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$siteId = is_string($params['site_id'] ?? null)
			? trim($params['site_id'])
			: '';
		$sites = SiteHelper::getList(['ACTIVE' => 'Y']);

		if ($siteId !== '' && !isset($sites[$siteId])) {
			throw new CommandException($this->loc('ERROR_SITE_NOT_FOUND', [
				'#SITE#' => $siteId,
			]));
		}

		$items = [];
		$siteIds = $siteId !== '' ? [$siteId] : array_keys($sites);

		foreach ($siteIds as $id) {
			$id = (string)$id;

			if ($id === '') {
				continue;
			}

			$items[$id] = $this->siteStatuses($id);
		}

		return [
			'headers' => self::EVENT_HEADERS,
			'items' => $items,
			'statuses' => self::STATUS_NAMES,
		];
	}

	/**
	 * Build status counters and the last events for a site.
	 *
	 * @return array<int|string, array<string, int|list<string>>|int>
	 */
	private function siteStatuses(string $siteId): array
	{
		$counts = $this->siteCounts($siteId);
		$result = [];
		$total = 0;

		foreach (array_keys(self::STATUS_NAMES) as $status) {
			$statusTotal = $counts[$status] ?? 0;
			$total += $statusTotal;
			$result[$status] = [
				'total' => $statusTotal,
				'last' => $statusTotal > 0 ? $this->lastEvents($siteId, (string)$status) : [],
			];
		}

		$result['total'] = $total;

		return $result;
	}

	/**
	 * Get the last 10 events of a site and status.
	 *
	 * @return list<string>
	 */
	private function lastEvents(string $siteId, string $status): array
	{
		$rows = BxEvent::query()
			->setSelect(array_keys(self::EVENT_FIELDS))
			->setFilter([
				'=LID' => $siteId,
				'=SUCCESS_EXEC' => $status,
			])
			->setOrder(['DATE_INSERT' => 'DESC', 'ID' => 'DESC'])
			->setLimit(10)
			->fetchAll();


		$result = [];

		foreach ($rows as $row) {
			$event = RowSchema::normalize($row, self::EVENT_FIELDS);
			$result[] = $this->formatCells([
				$event['ID'] ?? null,
				$event['EVENT_NAME'] ?? null,
				$event['MESSAGE_ID'] ?? null,
				$event['DATE_INSERT'] ?? null,
				$event['DATE_EXEC'] ?? null,
				$event['DUPLICATE'] ?? null,
				$event['LANGUAGE_ID'] ?? null,
			]);
		}

		return $result;
	}

	/**
	 * Render values as a tab-separated row.
	 *
	 * @param list<mixed> $values
	 * @return string
	 */
	private function formatCells(array $values): string
	{
		$result = [];

		foreach ($values as $value) {
			if ($value === null || $value === false || $value === '') {
				$result[] = '—';
			} elseif ($value === true) {
				$result[] = 'Y';
			} else {
				$result[] = str_replace(["\t", "\r", "\n"], ' ', (string)$value);
			}
		}

		return implode("\t", $result);
	}

	/**
	 * Count events of a site by status.
	 *
	 * @return array<int|string, int>
	 */
	private function siteCounts(string $siteId): array
	{
		$query = BxEvent::query()
			->setSelect([
				'SUCCESS_EXEC',
				'CNT' => new ExpressionField('CNT', 'COUNT(*)'),
			])
			->setFilter([
				'=LID' => $siteId,
				'@SUCCESS_EXEC' => array_keys(self::STATUS_NAMES),
			])
			->setGroup(['SUCCESS_EXEC']);
		$rows = $query->fetchAll();

		$result = [];

		foreach ($rows as $row) {
			$status = (string)($row['SUCCESS_EXEC'] ?? '');

			if (array_key_exists($status, self::STATUS_NAMES)) {
				$result[$status] = (int)($row['CNT'] ?? 0);
			}
		}

		return $result;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function statusSchema(): array
	{
		return [
			'properties' => [
				'last' => [
					'items' => ['type' => 'string'],
					'type' => 'array',
				],
				'total' => ['type' => 'integer'],
			],
			'type' => 'object',
		];
	}
}
