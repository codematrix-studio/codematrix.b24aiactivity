<?php




namespace Despi\Aiconnector\Orm\Crud\Tables;

use \Despi\Aiconnector\Main\Storage\Orm\PipelineResultCostTable;

final class PipelineResultCost
{
	public const BASE = 'PipelineResultCost';
	public const TABLE = 'despi_aiconnector_pipeline_result_costs';
	public const TABLE_FQN = PipelineResultCostTable::class;
	public const TABLE_SHORT = 'pipeline_result_costs';
	
	public const LABEL_LANG_ID = 'ORM_TABLE_PIPELINERESULTCOST_LABEL';
	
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
		['id' => 'PIPELINE_RESULT_ID', 'type' => 'int', 'required' => true, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'INPUT_TOKENS', 'type' => 'int', 'required' => false, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'OUTPUT_TOKENS', 'type' => 'int', 'required' => false, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'TOTAL_TOKENS', 'type' => 'int', 'required' => false, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'CACHED_TOKENS', 'type' => 'int', 'required' => false, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'REASONING_TOKENS', 'type' => 'int', 'required' => false, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'COST', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => 24, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'CURRENCY', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => 8, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'COST_DETAILS', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'WEB_USAGE', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'GEN_TIME_SECONDS', 'type' => 'float', 'required' => false, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'CREATED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => 'on-add'],
	];

	
	public const FIELD_IDS = ['ID', 'PIPELINE_RESULT_ID', 'INPUT_TOKENS', 'OUTPUT_TOKENS', 'TOTAL_TOKENS', 'CACHED_TOKENS', 'REASONING_TOKENS', 'COST', 'CURRENCY', 'COST_DETAILS', 'WEB_USAGE', 'GEN_TIME_SECONDS', 'CREATED_AT'];

	
	public const FILTER = ['ID', 'PIPELINE_RESULT_ID', 'INPUT_TOKENS', 'OUTPUT_TOKENS', 'TOTAL_TOKENS', 'CACHED_TOKENS', 'REASONING_TOKENS', 'COST', 'CURRENCY', 'GEN_TIME_SECONDS', 'CREATED_AT'];

	
	public const ORDER = ['ID', 'PIPELINE_RESULT_ID', 'INPUT_TOKENS', 'OUTPUT_TOKENS', 'TOTAL_TOKENS', 'CACHED_TOKENS', 'REASONING_TOKENS', 'COST', 'CURRENCY', 'GEN_TIME_SECONDS', 'CREATED_AT'];

	
	public const LIST_FIELDS = ['ID', 'PIPELINE_RESULT_ID', 'INPUT_TOKENS', 'OUTPUT_TOKENS', 'TOTAL_TOKENS', 'CACHED_TOKENS', 'REASONING_TOKENS', 'COST', 'CURRENCY', 'COST_DETAILS', 'WEB_USAGE', 'GEN_TIME_SECONDS', 'CREATED_AT'];
}
