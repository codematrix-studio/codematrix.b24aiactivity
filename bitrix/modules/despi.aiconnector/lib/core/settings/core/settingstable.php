<?php


namespace Despi\Aiconnector\Core\Settings\Core;

use Bitrix\Main\ORM\Fields;






class SettingsTable extends \Bitrix\Main\ORM\Data\DataManager
{
	public static function getTableName()
	{
		return 'despi_aiconnector_settings';
	}

	
	public static function getMap(): array
	{
		return [
			
			new Fields\IntegerField('ID', [
				'primary' => true,
				'autocomplete' => true,
			]),
			
			new Fields\IntegerField('PROFILE_ID', [
				'required' => true,
			]),
			
			new Fields\StringField('CODE', [
				'required' => true,
			]),
			/* @ai-keep Reviewed and intentional. Write this column through the ORM only, and only
			   with arrays and scalars built server-side. Never store a byte stream taken from an
			   external source here — keep such payloads in the JSON-backed columns instead.
			   Rationale is tracked outside the distribution. */
			
			new Fields\TextField('VALUE', [
                'serialized' => true,
			]),
			
			new Fields\DatetimeField('UPDATED_AT', [
				'default_value' => new \Bitrix\Main\Type\DateTime()
			]),
            
            new Fields\IntegerField('MODIFIED_BY_USER_ID', [
				'required' => true,
				'default_value' => function() {
					global $USER;
					if($USER instanceof \CUser) {
						return $USER->GetID();
					}
					return 0;
				},
			]),
		];
	}

	
	public static function getIndexes(): array
	{
		return [
			'idx_settings_profile_code' => ['PROFILE_ID', 'CODE'],
		];
	}

}