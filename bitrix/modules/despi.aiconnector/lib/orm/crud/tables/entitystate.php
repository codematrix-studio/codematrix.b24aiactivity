<?php




namespace Despi\Aiconnector\Orm\Crud\Tables;

use \Despi\Aiconnector\Main\Storage\Orm\EntityStateTable;

final class EntityState
{
	public const BASE = 'EntityState';
	public const TABLE = 'despi_aiconnector_entity_state';
	public const TABLE_FQN = EntityStateTable::class;
	public const TABLE_SHORT = 'entity_state';
	
	public const LABEL_LANG_ID = 'ORM_TABLE_ENTITYSTATE_LABEL';
	
	public const LABEL_LANG_LAYER = 'main';
	public const LAYER = 'main';
	public const PROFILE_SCOPED = true;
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
		['id' => 'ENTITY_TYPE', 'type' => 'enum', 'required' => true, 'default' => 'iblock_element', 'values' => ['iblock_element', 'iblock_section', 'hlblock_element'], 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'ENTITY_TYPE_ID', 'type' => 'int', 'required' => true, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'ENTITY_ID', 'type' => 'int', 'required' => true, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'LAST_STATUS', 'type' => 'enum', 'required' => true, 'default' => 'completed', 'values' => ['completed', 'failed'], 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'LAST_TASK_ID', 'type' => 'int', 'required' => true, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'LAST_ATTEMPT', 'type' => 'int', 'required' => false, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'LAST_ERROR', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'RUN_COUNT', 'type' => 'int', 'required' => false, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'FINISHED_AT', 'type' => 'datetime', 'required' => true, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
	];

	
	public const FIELD_IDS = ['ID', 'ENTITY_TYPE', 'ENTITY_TYPE_ID', 'ENTITY_ID', 'LAST_STATUS', 'LAST_TASK_ID', 'LAST_ATTEMPT', 'LAST_ERROR', 'RUN_COUNT', 'FINISHED_AT'];

	
	public const FILTER = ['ID', 'ENTITY_TYPE', 'ENTITY_TYPE_ID', 'ENTITY_ID', 'LAST_STATUS', 'LAST_TASK_ID', 'LAST_ATTEMPT', 'RUN_COUNT', 'FINISHED_AT'];

	
	public const ORDER = ['ID', 'ENTITY_TYPE', 'ENTITY_TYPE_ID', 'ENTITY_ID', 'LAST_STATUS', 'LAST_TASK_ID', 'LAST_ATTEMPT', 'RUN_COUNT', 'FINISHED_AT'];

	
	public const LIST_FIELDS = ['ID', 'ENTITY_TYPE', 'ENTITY_TYPE_ID', 'ENTITY_ID', 'LAST_STATUS', 'LAST_TASK_ID', 'LAST_ATTEMPT', 'LAST_ERROR', 'RUN_COUNT', 'FINISHED_AT'];
}
