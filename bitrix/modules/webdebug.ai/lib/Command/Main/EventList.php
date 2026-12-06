<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use Bitrix\Main\Mail\Internal\EventTable as BxEvent;

use WD\AI\Command\AbstractCommand;
use WD\AI\Command\CommandAccessDeniedException;
use WD\AI\Command\ReadCommand;
use WD\AI\Command\RowSchema;
use WD\AI\Bitrix\User as UserHelper;

#[ReadCommand(id: 'main:event.list')]
final class EventList extends AbstractCommand
{
	/**
	 * @var array<string, string>
	 */
	private const FIELDS = [
		'ID' => 'int',
		'EVENT_NAME' => 'string',
		'MESSAGE_ID' => 'int',
		'LID' => 'string',
		'C_FIELDS' => 'array',
		'DATE_INSERT' => 'datetime',
		'DATE_EXEC' => 'datetime',
		'SUCCESS_EXEC' => 'string',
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
				'event_name' => [
					'description' => $this->loc('PARAM_EVENT_NAME'),
					'type' => 'string',
				],
				'site_id' => [
					'description' => $this->loc('PARAM_SITE_ID'),
					'type' => 'string',
				],
				'success_exec' => [
					'description' => $this->loc('PARAM_SUCCESS_EXEC'),
					'enum' => ['Y', 'N', '0'],
					'type' => 'string',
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

	protected function doExecute(array $params): array
	{
		if (!UserHelper::canViewOtherSettings()) {
			throw new CommandAccessDeniedException($this->loc('ERROR_ACCESS'));
		}

		$filter = [];
		$eventName = trim((string)($params['event_name'] ?? ''));

		if ($eventName !== '') {
			$filter['=EVENT_NAME'] = $eventName;
		}

		$siteId = trim((string)($params['site_id'] ?? ''));

		if ($siteId !== '') {
			$filter['=LID'] = $siteId;
		}

		$successExec = trim((string)($params['success_exec'] ?? ''));

		if ($successExec !== '') {
			$filter['=SUCCESS_EXEC'] = $successExec;
		}

		$limit = max(1, min((int)($params['limit'] ?? 100), 500));
		$items = [];

		$result = BxEvent::getList([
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
