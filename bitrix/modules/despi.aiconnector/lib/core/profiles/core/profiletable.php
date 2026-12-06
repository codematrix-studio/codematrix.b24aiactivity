<?php


namespace Despi\Aiconnector\Core\Profiles\Core;

use Bitrix\Main\ORM\Fields;

















class ProfileTable extends \Bitrix\Main\ORM\Data\DataManager
{
	public static function getTableName()
	{
		return 'despi_aiconnector_profiles';
	}

	
	public static function getMap(): array
	{
		return [
			
			new Fields\IntegerField('ID', [
				'primary' => true,
				'autocomplete' => true,
			]),

			
			new Fields\BooleanField('ACTIVE', [
				'values' => array('N', 'Y')
			]),

			
			new Fields\StringField('NAME', [
				'required' => true,
			]),

			/* @ai-keep Reviewed and intentional (here and on CUSTOM_DATA below). Write both columns
			   through the ORM only, and only with arrays and scalars built server-side. Never store
			   a byte stream taken from an external source here — keep such payloads in the
			   JSON-backed columns instead. Rationale is tracked outside the distribution. */
			



			new Fields\TextField('CONFIG', [
				'serialized' => true,
			]),

			



			new Fields\TextField('CUSTOM_DATA', [
				'serialized' => true,
			]),

			



			(new Fields\DatetimeField('UPDATED_AT')),
		];
	}

}