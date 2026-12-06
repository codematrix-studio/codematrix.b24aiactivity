<?php




namespace Despi\Aiconnector\Orm\Crud\Tables;

use \Despi\Aiconnector\Main\Storage\Orm\PipelineResultTable;

final class PipelineResult
{
	public const BASE = 'PipelineResult';
	public const TABLE = 'despi_aiconnector_pipeline_results';
	public const TABLE_FQN = PipelineResultTable::class;
	public const TABLE_SHORT = 'pipeline_results';
	
	public const LABEL_LANG_ID = 'ORM_TABLE_PIPELINERESULT_LABEL';
	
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
		['id' => 'PIPELINE_RUN_ID', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => 36, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'TASKER_TASK_ID', 'type' => 'int', 'required' => false, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'PIPELINE_STEP_CONFIG_ID', 'type' => 'int', 'required' => true, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'CONFIG_HASH', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => 64, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'STEP_INDEX', 'type' => 'int', 'required' => true, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'ATTEMPT', 'type' => 'int', 'required' => false, 'default' => 0, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'STEP_TYPE', 'type' => 'enum', 'required' => false, 'default' => 'text', 'values' => ['text', 'image', 'video', 'audio'], 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'INPUT_TEMPLATE', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'RAW_RESPONSE', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'OUTPUT_TEXT', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'GENERATION_ID', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => 64, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'ERROR', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'CREATED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => 'on-add'],
		['id' => 'UPDATED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => 'always'],
	];

	
	public const FIELD_IDS = ['ID', 'ENTITY_TYPE', 'ENTITY_TYPE_ID', 'ENTITY_ID', 'PIPELINE_RUN_ID', 'TASKER_TASK_ID', 'PIPELINE_STEP_CONFIG_ID', 'CONFIG_HASH', 'STEP_INDEX', 'ATTEMPT', 'STEP_TYPE', 'INPUT_TEMPLATE', 'RAW_RESPONSE', 'OUTPUT_TEXT', 'GENERATION_ID', 'ERROR', 'CREATED_AT', 'UPDATED_AT'];

	
	public const FILTER = ['ID', 'ENTITY_TYPE', 'ENTITY_TYPE_ID', 'ENTITY_ID', 'PIPELINE_RUN_ID', 'TASKER_TASK_ID', 'PIPELINE_STEP_CONFIG_ID', 'STEP_INDEX', 'ATTEMPT', 'STEP_TYPE', 'GENERATION_ID', 'CREATED_AT', 'UPDATED_AT'];

	
	public const ORDER = ['ID', 'ENTITY_TYPE', 'ENTITY_TYPE_ID', 'ENTITY_ID', 'PIPELINE_RUN_ID', 'TASKER_TASK_ID', 'PIPELINE_STEP_CONFIG_ID', 'STEP_INDEX', 'ATTEMPT', 'STEP_TYPE', 'GENERATION_ID', 'CREATED_AT', 'UPDATED_AT'];

	
	public const LIST_FIELDS = ['ID', 'ENTITY_TYPE', 'ENTITY_TYPE_ID', 'ENTITY_ID', 'PIPELINE_RUN_ID', 'TASKER_TASK_ID', 'PIPELINE_STEP_CONFIG_ID', 'CONFIG_HASH', 'STEP_INDEX', 'ATTEMPT', 'STEP_TYPE', 'INPUT_TEMPLATE', 'RAW_RESPONSE', 'OUTPUT_TEXT', 'GENERATION_ID', 'ERROR', 'CREATED_AT', 'UPDATED_AT'];
}
