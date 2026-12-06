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
 * File snapshots linked to a journal entry.
 */
final class FileRevisionTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'wd_ai_file_revision';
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
			new IntegerField('CHANGE_ID', [
				'required' => true,
			]),
			new DatetimeField('CREATED_AT', [
				'required' => true,
			]),
			new StringField('SCOPE', [
				'required' => true,
				'size' => 16,
			]),
			new StringField('SITE_ROOT_HASH', [
				'default_value' => '',
				'size' => 40,
			]),
			new StringField('PATH', [
				'required' => true,
				'size' => 1000,
			]),
			new TextField('STORAGE_ROOT'),
			new StringField('BEFORE_HASH', [
				'default_value' => '',
				'size' => 64,
			]),
			new StringField('AFTER_HASH', [
				'default_value' => '',
				'size' => 64,
			]),
			new IntegerField('BEFORE_SIZE', [
				'default_value' => 0,
			]),
			new IntegerField('AFTER_SIZE', [
				'default_value' => 0,
			]),
			new BooleanField('BEFORE_STORED', [
				'default_value' => false,
				'values' => ['N', 'Y'],
			]),
			new BooleanField('AFTER_STORED', [
				'default_value' => false,
				'values' => ['N', 'Y'],
			]),
			new BooleanField('IS_BINARY', [
				'default_value' => false,
				'values' => ['N', 'Y'],
			]),
		];
	}
}
