<?php

declare(strict_types=1);

namespace WD\AI\Conversation;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;

/**
 * Conversation messages.
 */
final class MessageTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'wd_ai_message';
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
			new StringField('ROLE', [
				'default_value' => '',
				'size' => 16,
			]),
			new StringField('TYPE', [
				'default_value' => '',
				'size' => 16,
			]),
			new TextField('CONTENT', [
				'required' => true,
			]),
			new StringField('TOOL_CALL_ID', [
				'default_value' => '',
				'size' => 64,
			]),
			new StringField('PROVIDER', [
				'default_value' => '',
				'size' => 64,
			]),
			new StringField('MODEL', [
				'default_value' => '',
				'size' => 128,
			]),
			new IntegerField('PROVIDER_LOG_ID', [
				'default_value' => 0,
			]),
			new DatetimeField('CREATED_AT', [
				'required' => true,
			]),
		];
	}
}
