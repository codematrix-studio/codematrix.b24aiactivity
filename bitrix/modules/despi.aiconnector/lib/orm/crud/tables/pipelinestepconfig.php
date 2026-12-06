<?php




namespace Despi\Aiconnector\Orm\Crud\Tables;

use \Despi\Aiconnector\Main\Storage\Orm\PipelineStepConfigTable;

final class PipelineStepConfig
{
	public const BASE = 'PipelineStepConfig';
	public const TABLE = 'despi_aiconnector_pipeline_step_configs';
	public const TABLE_FQN = PipelineStepConfigTable::class;
	public const TABLE_SHORT = 'pipeline_step_configs';
	
	public const LABEL_LANG_ID = 'ORM_TABLE_PIPELINESTEPCONFIG_LABEL';
	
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
		['id' => 'HASH', 'type' => 'string', 'required' => true, 'default' => null, 'values' => null, 'size' => 64, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'NAME', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => 255, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'SYSTEM_PROMPT', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'USER_PROMPT', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'WEB_SEARCH_PROMPT', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'PROVIDER', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => 50, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'MODEL', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => 100, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'DATA', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'CREATED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => 'on-add'],
		['id' => 'UPDATED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => 'always'],
	];

	
	public const FIELD_IDS = ['ID', 'HASH', 'NAME', 'SYSTEM_PROMPT', 'USER_PROMPT', 'WEB_SEARCH_PROMPT', 'PROVIDER', 'MODEL', 'DATA', 'CREATED_AT', 'UPDATED_AT'];

	
	public const FILTER = ['ID', 'HASH', 'NAME', 'PROVIDER', 'MODEL', 'CREATED_AT', 'UPDATED_AT'];

	
	public const ORDER = ['ID', 'HASH', 'NAME', 'PROVIDER', 'MODEL', 'CREATED_AT', 'UPDATED_AT'];

	
	public const LIST_FIELDS = ['ID', 'HASH', 'NAME', 'SYSTEM_PROMPT', 'USER_PROMPT', 'WEB_SEARCH_PROMPT', 'PROVIDER', 'MODEL', 'DATA', 'CREATED_AT', 'UPDATED_AT'];
}
