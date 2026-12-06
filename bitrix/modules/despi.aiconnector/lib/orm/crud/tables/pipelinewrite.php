<?php




namespace Despi\Aiconnector\Orm\Crud\Tables;

use \Despi\Aiconnector\Main\Storage\Orm\PipelineWriteTable;

final class PipelineWrite
{
	public const BASE = 'PipelineWrite';
	public const TABLE = 'despi_aiconnector_pipeline_writes';
	public const TABLE_FQN = PipelineWriteTable::class;
	public const TABLE_SHORT = 'pipeline_writes';
	
	public const LABEL_LANG_ID = 'ORM_TABLE_PIPELINEWRITE_LABEL';
	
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
		['id' => 'TARGET_FIELD', 'type' => 'string', 'required' => true, 'default' => null, 'values' => null, 'size' => 100, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'PIPELINE_RUN_ID', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => 36, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'SOURCE_PIPELINE_RESULT_ID', 'type' => 'int', 'required' => true, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'SOURCE_STEP_CODE', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => 100, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'EFFECTIVE_WRITE_MODE', 'type' => 'enum', 'required' => true, 'default' => 'overwrite', 'values' => ['overwrite', 'append', 'only_if_empty'], 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'EFFECTIVE_TEXT_TYPE', 'type' => 'enum', 'required' => true, 'default' => 'auto', 'values' => ['auto', 'text', 'html'], 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'PROPOSED_VALUE', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'APPLIED_VALUE', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'PREVIOUS_VALUE', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'PREVIOUS_TEXT_TYPE', 'type' => 'string', 'required' => false, 'default' => null, 'values' => null, 'size' => 10, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'STATUS', 'type' => 'enum', 'required' => true, 'default' => 'pending_review', 'values' => ['pending_review', 'applied', 'rejected', 'rolled_back'], 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'REJECT_REASON', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'CREATED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => 'on-add'],
		['id' => 'APPLIED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'APPLIED_BY', 'type' => 'string', 'required' => false, 'default' => '', 'values' => null, 'size' => 100, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'HISTORY', 'type' => 'array', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'UPDATED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => 'always'],
	];

	
	public const FIELD_IDS = ['ID', 'ENTITY_TYPE', 'ENTITY_TYPE_ID', 'ENTITY_ID', 'TARGET_FIELD', 'PIPELINE_RUN_ID', 'SOURCE_PIPELINE_RESULT_ID', 'SOURCE_STEP_CODE', 'EFFECTIVE_WRITE_MODE', 'EFFECTIVE_TEXT_TYPE', 'PROPOSED_VALUE', 'APPLIED_VALUE', 'PREVIOUS_VALUE', 'PREVIOUS_TEXT_TYPE', 'STATUS', 'REJECT_REASON', 'CREATED_AT', 'APPLIED_AT', 'APPLIED_BY', 'HISTORY', 'UPDATED_AT'];

	
	public const FILTER = ['ID', 'ENTITY_TYPE', 'ENTITY_TYPE_ID', 'ENTITY_ID', 'TARGET_FIELD', 'PIPELINE_RUN_ID', 'SOURCE_PIPELINE_RESULT_ID', 'SOURCE_STEP_CODE', 'EFFECTIVE_WRITE_MODE', 'EFFECTIVE_TEXT_TYPE', 'PROPOSED_VALUE', 'APPLIED_VALUE', 'PREVIOUS_VALUE', 'STATUS', 'REJECT_REASON', 'CREATED_AT', 'APPLIED_AT', 'APPLIED_BY', 'UPDATED_AT'];

	
	public const ORDER = ['ID', 'ENTITY_TYPE', 'ENTITY_TYPE_ID', 'ENTITY_ID', 'TARGET_FIELD', 'PIPELINE_RUN_ID', 'SOURCE_PIPELINE_RESULT_ID', 'SOURCE_STEP_CODE', 'EFFECTIVE_WRITE_MODE', 'STATUS', 'CREATED_AT', 'APPLIED_AT', 'APPLIED_BY', 'UPDATED_AT'];

	
	public const LIST_FIELDS = ['ID', 'ENTITY_TYPE', 'ENTITY_TYPE_ID', 'ENTITY_ID', 'TARGET_FIELD', 'PIPELINE_RUN_ID', 'SOURCE_PIPELINE_RESULT_ID', 'SOURCE_STEP_CODE', 'EFFECTIVE_WRITE_MODE', 'EFFECTIVE_TEXT_TYPE', 'PROPOSED_VALUE', 'APPLIED_VALUE', 'PREVIOUS_VALUE', 'PREVIOUS_TEXT_TYPE', 'STATUS', 'REJECT_REASON', 'CREATED_AT', 'APPLIED_AT', 'APPLIED_BY', 'HISTORY', 'UPDATED_AT'];
}
