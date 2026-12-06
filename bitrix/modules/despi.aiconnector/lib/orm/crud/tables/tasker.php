<?php




namespace Despi\Aiconnector\Orm\Crud\Tables;

use \Despi\Aiconnector\Core\Tasker\Storage\TaskerTable;

final class Tasker
{
	public const BASE = 'Tasker';
	public const TABLE = 'despi_aiconnector_tasker_table';
	public const TABLE_FQN = TaskerTable::class;
	public const TABLE_SHORT = 'tasker_table';
	
	public const LABEL_LANG_ID = 'ORM_TABLE_TASKER_LABEL';
	
	public const LABEL_LANG_LAYER = 'core';
	public const LAYER = 'core';
	public const PROFILE_SCOPED = false;
	public const PRIMARY_KEY = 'ID';

	
	public const HOOKS_FQN = null;

	
	public const ACTIONS = [
		'list' => true,
		'get' => true,
		'add' => false,
		'update' => false,
		'delete' => false,
	];

	
	public const JOURNAL_EVENTS = [];

	


	public const FIELDS = [
		['id' => 'ID', 'type' => 'int', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => null],
		['id' => 'LINE_ID', 'type' => 'string', 'required' => true, 'default' => 'DEFAULT', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'TAG', 'type' => 'string', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'STATUS', 'type' => 'enum', 'required' => false, 'default' => 'PENDING', 'values' => ['PENDING', 'PROCESSING', 'COMPLETED', 'FAILED', 'CANCELLED'], 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'DATA', 'type' => 'array', 'required' => true, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'RESULT', 'type' => 'array', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'MAX_ATTEMPTS', 'type' => 'int', 'required' => true, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'TIMEOUT_SECONDS', 'type' => 'int', 'required' => true, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'IS_LOCKED', 'type' => 'bool', 'required' => true, 'default' => false, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'ATTEMPT', 'type' => 'int', 'required' => true, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'LAST_ERROR', 'type' => 'string', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'NEXT_RETRY_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'STARTED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'RECLAIM_COUNT', 'type' => 'int', 'required' => true, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'DEFER_COUNT', 'type' => 'int', 'required' => true, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'EXPIRES_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'FINISHED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'ATTEMPTS_LOG', 'type' => 'string', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'CREATED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => 'on-add'],
		['id' => 'UPDATED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => 'always'],
	];

	
	public const FIELD_IDS = ['ID', 'LINE_ID', 'TAG', 'STATUS', 'DATA', 'RESULT', 'MAX_ATTEMPTS', 'TIMEOUT_SECONDS', 'IS_LOCKED', 'ATTEMPT', 'LAST_ERROR', 'NEXT_RETRY_AT', 'STARTED_AT', 'RECLAIM_COUNT', 'DEFER_COUNT', 'EXPIRES_AT', 'FINISHED_AT', 'ATTEMPTS_LOG', 'CREATED_AT', 'UPDATED_AT'];

	
	public const FILTER = ['ID', 'LINE_ID', 'TAG', 'STATUS', 'DATA', 'RESULT', 'MAX_ATTEMPTS', 'TIMEOUT_SECONDS', 'IS_LOCKED', 'ATTEMPT', 'LAST_ERROR', 'NEXT_RETRY_AT', 'STARTED_AT', 'RECLAIM_COUNT', 'DEFER_COUNT', 'EXPIRES_AT', 'FINISHED_AT', 'CREATED_AT', 'UPDATED_AT'];

	
	public const ORDER = ['ID', 'LINE_ID', 'TAG', 'STATUS', 'MAX_ATTEMPTS', 'IS_LOCKED', 'ATTEMPT', 'LAST_ERROR', 'NEXT_RETRY_AT', 'STARTED_AT', 'RECLAIM_COUNT', 'DEFER_COUNT', 'EXPIRES_AT', 'FINISHED_AT', 'CREATED_AT', 'UPDATED_AT'];

	
	public const LIST_FIELDS = ['ID', 'LINE_ID', 'TAG', 'STATUS', 'DATA', 'RESULT', 'MAX_ATTEMPTS', 'TIMEOUT_SECONDS', 'IS_LOCKED', 'ATTEMPT', 'LAST_ERROR', 'NEXT_RETRY_AT', 'STARTED_AT', 'RECLAIM_COUNT', 'DEFER_COUNT', 'EXPIRES_AT', 'FINISHED_AT', 'ATTEMPTS_LOG', 'CREATED_AT', 'UPDATED_AT'];
}
