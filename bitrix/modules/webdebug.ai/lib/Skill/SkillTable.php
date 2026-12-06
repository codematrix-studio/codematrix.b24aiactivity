<?php

declare(strict_types=1);

namespace WD\AI\Skill;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\BooleanField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;

/**
 * User-created skills.
 */
final class SkillTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'wd_ai_skill';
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
			new IntegerField('AUTHOR_ID', [
				'required' => true,
			]),
			new StringField('CODE', [
				'required' => true,
				'size' => 64,
			]),
			new StringField('NAME', [
				'required' => true,
				'size' => 255,
			]),
			new StringField('GROUP_CODE', [
				'size' => 64,
			]),
			new TextField('DESCRIPTION', [
				'required' => true,
			]),
			new TextField('CONTENT', [
				'required' => true,
			]),
			new BooleanField('IS_ACTIVE', [
				'default_value' => true,
				'values' => ['N', 'Y'],
			]),
			new BooleanField('IS_EXECUTABLE', [
				'default_value' => false,
				'values' => ['N', 'Y'],
			]),
			new IntegerField('SORT', [
				'default_value' => 500,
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
