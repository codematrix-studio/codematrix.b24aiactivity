<?php

declare(strict_types=1);

namespace WD\AI\Command\Main;

use CAgent;

use WD\AI\Command\RowSchema;

/**
 * Shared agent fields and read helpers.
 */
final class AgentData
{
	/**
	 * Agent fields and their normalization types.
	 *
	 * @var array<string, string>
	 */
	public const FIELDS = [
		'ID' => 'int',
		'MODULE_ID' => 'string',
		'NAME' => 'string',
		'ACTIVE' => 'bool',
		'LAST_EXEC' => 'datetime',
		'NEXT_EXEC' => 'datetime',
		'DATE_CHECK' => 'datetime',
		'AGENT_INTERVAL' => 'int',
		'IS_PERIOD' => 'bool',
		'USER_ID' => 'int',
		'RUNNING' => 'bool',
		'RETRY_COUNT' => 'int',
	];

	private function __construct()
	{
	}

	/**
	 * Get an agent by ID.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get(int $agentId): ?array
	{
		$result = CAgent::GetById($agentId);
		$row = $result->Fetch();

		return is_array($row) ? self::normalize($row) : null;
	}

	/**
	 * Normalize an agent row, keeping only declared fields.
	 *
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	public static function normalize(array $row): array
	{
		return RowSchema::normalize(
			array_intersect_key($row, self::FIELDS),
			self::FIELDS
		);
	}
}
