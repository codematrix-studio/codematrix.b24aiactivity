<?php

declare(strict_types=1);

namespace WD\AI\Command\Diag;

use Bitrix\Main\EventLog\Internal\EventLogTable as BxEventLog;

use WD\AI\Bitrix\User as UserHelper;
use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;

#[ReadCommand(id: 'diag:eventlog.list')]
final class EventLogList extends AbstractCommand
{
	private const FIELDS = [
		'ID' => 'int',
		'TIMESTAMP_X' => 'datetime',
		'SEVERITY' => 'string',
		'AUDIT_TYPE_ID' => 'string',
		'MODULE_ID' => 'string',
		'ITEM_ID' => 'string',
		'REMOTE_ADDR' => 'string',
		'USER_AGENT' => 'string',
		'REQUEST_URI' => 'string',
		'SITE_ID' => 'string',
		'USER_ID' => 'int',
		'GUEST_ID' => 'int',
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
				'severity' => [
					'description' => $this->loc('PARAM_SEVERITY'),
					'type' => 'string',
				],
				'audit_type_id' => [
					'description' => $this->loc('PARAM_AUDIT_TYPE_ID'),
					'type' => 'string',
				],
				'module_id' => [
					'description' => $this->loc('PARAM_MODULE_ID'),
					'type' => 'string',
				],
				'user_id' => [
					'description' => $this->loc('PARAM_USER_ID'),
					'minimum' => 1,
					'type' => 'integer',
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
						'properties' => RowSchema::schema(self::FIELDS),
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
			$this->loc('HINT_SEVERITY'),
			$this->loc('HINT_FILTERS'),
		];
	}

	protected function doExecute(array $params): array
	{
		if (!UserHelper::canViewOtherSettings()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$filter = [];

		$map = [
			'SEVERITY' => 'severity',
			'AUDIT_TYPE_ID' => 'audit_type_id',
			'MODULE_ID' => 'module_id',
		];

		foreach ($map as $field => $name) {
			$value = trim((string)($params[$name] ?? ''));

			if ($value !== '') {
				$filter['=' . $field] = $value;
			}
		}

		$userId = (int)($params['user_id'] ?? 0);

		if ($userId > 0) {
			$filter['=USER_ID'] = $userId;
		}

		$limit = max(1, min((int)($params['limit'] ?? 100), 500));
		$items = [];
		$result = BxEventLog::getList([
			'filter' => $filter,
			'limit' => $limit,
			'order' => ['ID' => 'DESC'],
			'select' => array_keys(self::FIELDS),
		]);

		while ($row = $result->fetch()) {
			$items[] = RowSchema::normalize($row, self::FIELDS);
		}

		return ['items' => $items];
	}
}
