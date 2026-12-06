<?php

declare(strict_types=1);

namespace WD\AI\Conversation;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;

/**
 * Conversation tasks.
 */
final class TaskTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'wd_ai_task';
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
			new IntegerField('CONVERSATION_ID', [
				'required' => true,
			]),
			new IntegerField('USER_ID', [
				'default_value' => 0,
			]),
			new StringField('STATUS', [
				'default_value' => 'running',
				'size' => 32,
			]),
			new TextField('GOAL'),
			new TextField('PLAN'),
			new IntegerField('STEP_COUNT', [
				'default_value' => 0,
			]),
			new TextField('RESULT'),
			new TextField('APPROVALS'),
			new TextField('PENDING_ACTION'),
			new TextField('PENDING_QUESTION'),
			new DatetimeField('CREATED_AT', [
				'required' => true,
			]),
			new DatetimeField('UPDATED_AT', [
				'required' => true,
			]),
		];
	}
}
