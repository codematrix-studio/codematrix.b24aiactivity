<?php




namespace Despi\Aiconnector\Orm\Crud\Tables;

use \Despi\Aiconnector\Core\Profiles\Core\ProfileTable;
use \Despi\Aiconnector\Core\Profiles\Core\ProfileHooks;

final class Profile
{
	public const BASE = 'Profile';
	public const TABLE = 'despi_aiconnector_profiles';
	public const TABLE_FQN = ProfileTable::class;
	public const TABLE_SHORT = 'profiles';
	
	public const LABEL_LANG_ID = 'ORM_TABLE_PROFILE_LABEL';
	
	public const LABEL_LANG_LAYER = 'core';
	public const LAYER = 'core';
	public const PROFILE_SCOPED = false;
	public const PRIMARY_KEY = 'ID';

	
	public const HOOKS_FQN = ProfileHooks::class;

	
	public const ACTIONS = [
		'list' => true,
		'get' => true,
		'add' => true,
		'update' => true,
		'delete' => true,
	];

	
	public const JOURNAL_EVENTS = [];

	


	public const FIELDS = [
		['id' => 'ID', 'type' => 'int', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => null],
		['id' => 'ACTIVE', 'type' => 'bool', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'NAME', 'type' => 'string', 'required' => true, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => false, 'autoFillStrategy' => null],
		['id' => 'UPDATED_AT', 'type' => 'datetime', 'required' => false, 'default' => null, 'values' => null, 'size' => null, 'autoFilled' => true, 'autoFillStrategy' => 'always'],
	];

	
	public const FIELD_IDS = ['ID', 'ACTIVE', 'NAME', 'UPDATED_AT'];

	
	public const FILTER = ['ID'];

	
	public const ORDER = ['ID'];

	
	public const LIST_FIELDS = ['ID', 'ACTIVE', 'NAME', 'UPDATED_AT'];
}
