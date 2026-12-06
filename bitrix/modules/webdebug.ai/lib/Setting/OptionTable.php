<?php

declare(strict_types=1);

namespace WD\AI\Setting;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;

/**
 * Options: one row per name for a user or for the whole module.
 *
 * A NULL `USER_ID` means a global option.
 */
final class OptionTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'wd_ai_option';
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
				'nullable' => true,
			]),
			new StringField('NAME', [
				'required' => true,
				'size' => 255,
			]),
			new TextField('VALUE'),
			new DatetimeField('UPDATED_AT', [
				'required' => true,
			]),
		];
	}
}
