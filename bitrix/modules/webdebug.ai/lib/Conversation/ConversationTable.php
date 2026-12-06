<?php

declare(strict_types=1);

namespace WD\AI\Conversation;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\BooleanField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;

/**
 * Chat conversations.
 */
final class ConversationTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'wd_ai_conversation';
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
			new IntegerField('USER_ID', [
				'default_value' => 0,
			]),
			new StringField('TITLE', [
				'default_value' => '',
				'size' => 255,
			]),
			new StringField('MODE', [
				'default_value' => 'plan',
				'size' => 16,
			]),
			new StringField('SITE_ID', [
				'default_value' => '',
				'size' => 16,
			]),
			new StringField('INSTANCE_ID', [
				'default_value' => '',
				'size' => 64,
			]),
			new StringField('CONFIRM', [
				'default_value' => '',
				'size' => 16,
			]),
			new TextField('APPROVALS'),
			new TextField('SYSTEM_PROMPT'),
			new BooleanField('ARCHIVED', [
				'default_value' => 'N',
				'values' => ['N', 'Y'],
			]),
			new BooleanField('PINNED', [
				'default_value' => 'N',
				'values' => ['N', 'Y'],
			]),
			new DatetimeField('CREATED_AT', [
				'required' => true,
			]),
			new DatetimeField('UPDATED_AT', [
				'required' => true,
			]),
		];
	}
}
