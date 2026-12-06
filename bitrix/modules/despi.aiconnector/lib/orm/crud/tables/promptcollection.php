<?php




namespace Despi\Aiconnector\Orm\Crud\Tables;

use \Despi\Aiconnector\Main\PromptCollection\PromptCollectionTable;
use \Despi\Aiconnector\Main\PromptCollection\PromptCollectionHooks;

final class PromptCollection
{
	public const BASE = 'PromptCollection';
	public const TABLE = 'despi_aiconnector_prompt_collection';
	public const TABLE_FQN = PromptCollectionTable::class;
	public const TABLE_SHORT = 'prompt_collection';
	
	public const LABEL_LANG_ID = 'ORM_TABLE_PROMPTCOLLECTION_LABEL';
	
	public const LABEL_LANG_LAYER = 'main';
	public const LAYER = 'main';
	public const PROFILE_SCOPED = false;
	public const PRIMARY_KEY = 'ID';

	
	public const HOOKS_FQN = PromptCollectionHooks::class;

	
	public const ACTIONS = [
		'list' => true,
		'get' => true,
		'add' => true,
		'update' => true,
		'delete' => true,
	];

	
	public const JOURNAL_EVENTS = ['add', 'update', 'delete'];

	


	public const FIELDS = [
		['id' => 'ID', 'type' => 'int', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => null],
		['id' => 'NAME', 'type' => 'string', 'required' => true, 'default' => null, 'values' => null, 'size' => 255, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'PURPOSE', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'PROMPT', 'type' => 'string', 'required' => true, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'TAGS', 'type' => 'array', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'CREATED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => 'on-add'],
		['id' => 'UPDATED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => 'always'],
	];

	
	public const FIELD_IDS = ['ID', 'NAME', 'PURPOSE', 'PROMPT', 'TAGS', 'CREATED_AT', 'UPDATED_AT'];

	
	public const FILTER = ['ID'];

	
	public const ORDER = ['ID'];

	
	public const LIST_FIELDS = ['ID', 'NAME', 'PURPOSE', 'PROMPT', 'TAGS', 'CREATED_AT', 'UPDATED_AT'];
}
