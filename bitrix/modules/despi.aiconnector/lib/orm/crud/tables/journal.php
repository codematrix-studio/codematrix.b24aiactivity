<?php




namespace Despi\Aiconnector\Orm\Crud\Tables;

use \Despi\Aiconnector\Core\Journal\Core\JournalTable;

final class Journal
{
	public const BASE = 'Journal';
	public const TABLE = 'despi_aiconnector_journal';
	public const TABLE_FQN = JournalTable::class;
	public const TABLE_SHORT = 'journal';
	
	public const LABEL_LANG_ID = 'ORM_TABLE_JOURNAL_LABEL';
	
	public const LABEL_LANG_LAYER = 'core';
	public const LAYER = 'core';
	public const PROFILE_SCOPED = true;
	public const PRIMARY_KEY = 'ID';

	
	public const HOOKS_FQN = null;

	
	public const ACTIONS = [
		'list' => true,
		'get' => false,
		'add' => false,
		'update' => false,
		'delete' => false,
	];

	
	public const JOURNAL_EVENTS = [];

	


	public const FIELDS = [
		['id' => 'ID', 'type' => 'int', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => null],
		['id' => 'ENTITY_TYPE', 'type' => 'string', 'required' => true, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'ENTITY_ID', 'type' => 'int', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'ACTION', 'type' => 'enum', 'required' => true, 'default' => null, 'values' => ['create', 'update', 'delete', 'other'], 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'PAYLOAD', 'type' => 'array', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'CREATED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => 'on-add'],
		['id' => 'USER_ID', 'type' => 'int', 'required' => true, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
	];

	
	public const FIELD_IDS = ['ID', 'ENTITY_TYPE', 'ENTITY_ID', 'ACTION', 'PAYLOAD', 'CREATED_AT', 'USER_ID'];

	
	public const FILTER = ['ID', 'ENTITY_TYPE', 'ENTITY_ID', 'ACTION', 'CREATED_AT', 'USER_ID'];

	
	public const ORDER = ['ID', 'CREATED_AT', 'USER_ID'];

	
	public const LIST_FIELDS = ['ID', 'ENTITY_TYPE', 'ENTITY_ID', 'ACTION', 'PAYLOAD', 'CREATED_AT', 'USER_ID'];
}
