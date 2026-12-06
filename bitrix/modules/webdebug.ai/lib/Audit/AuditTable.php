<?php

declare(strict_types=1);

namespace WD\AI\Audit;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;

/**
 * Append-only security audit events.
 */
final class AuditTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'wd_ai_audit';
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
			new StringField('CORRELATION_ID', [
				'required' => true,
				'size' => 32,
			]),
			new DatetimeField('CREATED_AT', [
				'required' => true,
			]),
			new IntegerField('USER_ID', [
				'default_value' => 0,
			]),
			new StringField('EVENT', [
				'required' => true,
				'size' => 32,
			]),
			new StringField('STATUS', [
				'required' => true,
				'size' => 16,
			]),
			new StringField('SOURCE', [
				'required' => true,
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
			new StringField('COMMAND_ID', [
				'default_value' => '',
				'size' => 64,
			]),
			new StringField('MODE', [
				'default_value' => '',
				'size' => 16,
			]),
			new StringField('STAGE', [
				'required' => true,
				'size' => 16,
			]),
			new StringField('REASON', [
				'default_value' => '',
				'size' => 32,
			]),
			new TextField('REQUEST'),
			new TextField('RESULT'),
			new TextField('ERROR'),
			new IntegerField('DURATION_MS', [
				'default_value' => 0,
			]),
		];
	}
}
