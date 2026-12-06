<?php

declare(strict_types=1);

namespace WD\AI\Permission;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\TextField;

/**
 * Per-user disabled command list.
 */
final class PermissionTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'wd_ai_permission';
	}

	/**
	 * @return array<int, \Bitrix\Main\ORM\Fields\Field>
	 */
	public static function getMap(): array
	{
		return [
			new IntegerField('USER_ID', [
				'primary' => true,
				'required' => true,
			]),
			new TextField('DISABLED'),
			new DatetimeField('CREATED_AT', [
				'required' => true,
			]),
			new DatetimeField('UPDATED_AT', [
				'required' => true,
			]),
		];
	}
}
