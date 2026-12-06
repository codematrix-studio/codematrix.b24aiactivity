<?php

declare(strict_types=1);

namespace WD\AI\Audit;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;

/**
 * Provider request diagnostics linked to conversations and tasks.
 */
final class ProviderLogTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'wd_ai_provider_log';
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
			new IntegerField('USER_ID', [
				'default_value' => 0,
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
			new StringField('INSTANCE_ID', [
				'default_value' => '',
				'size' => 64,
			]),
			new IntegerField('TOKENS', [
				'default_value' => 0,
			]),
			new TextField('REQUEST'),
			new TextField('RESPONSE'),
			new TextField('ERROR'),
		];
	}
}
