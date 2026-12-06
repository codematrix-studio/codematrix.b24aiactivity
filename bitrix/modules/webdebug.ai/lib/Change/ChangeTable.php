<?php

declare(strict_types=1);

namespace WD\AI\Change;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\BooleanField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;

/**
 * Journal of mutating command executions.
 */
final class ChangeTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'wd_ai_change';
	}

	/**
	 * @return array<int, \Bitrix\Main\ORM\Fields\Field>
	 */
	public static function getMap(): array
	{
		return [
			new IntegerField('ID', [
				'autocomplete' => true,
				'primary' => true,
			]),
			new DatetimeField('CREATED_AT', [
				'required' => true,
			]),
			new DatetimeField('FINISHED_AT'),
			new IntegerField('USER_ID', [
				'default_value' => 0,
			]),
			new StringField('SITE_ID', [
				'default_value' => '',
				'size' => 2,
			]),
			new StringField('SOURCE', [
				'default_value' => '',
				'size' => 16,
			]),
			new IntegerField('CONVERSATION_ID', [
				'default_value' => 0,
			]),
			new IntegerField('TASK_ID', [
				'default_value' => 0,
			]),
			new StringField('TOOL_CALL_ID', [
				'default_value' => '',
				'size' => 64,
			]),
			new StringField('CORRELATION_ID', [
				'required' => true,
				'size' => 32,
			]),
			new StringField('COMMAND_ID', [
				'required' => true,
				'size' => 64,
			]),
			new StringField('MODE', [
				'default_value' => '',
				'size' => 16,
			]),
			new StringField('STATUS', [
				'required' => true,
				'size' => 16,
			]),
			new TextField('REQUEST_JSON'),
			new TextField('RESULT_JSON'),
			new TextField('ERROR'),
			new TextField('STORAGE_ERROR'),
			new DatetimeField('REVERTED_AT'),
			new BooleanField('REVERTIBLE', [
				'default_value' => false,
				'values' => ['N', 'Y'],
			]),
		];
	}
}
