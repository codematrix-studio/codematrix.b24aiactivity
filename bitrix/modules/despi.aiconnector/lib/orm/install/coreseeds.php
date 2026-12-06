<?php


namespace Despi\Aiconnector\Orm\Install;

use Despi\Aiconnector\Core\Profiles\Core\ProfileTable;
use Despi\Aiconnector\Core\Services\Module\LangMsg;

class CoreSeeds
{
	public static function seedDefaults(): void
	{
		self::seedDefaultProfile();
	}

	private static function seedDefaultProfile(): void
	{
		$existing = ProfileTable::getList([
			'select' => ['ID'],
			'limit' => 1,
		])->fetch();

		if ($existing !== false) {
			return;
		}

		ProfileTable::add([
			'NAME' => LangMsg::get('PROFILE_DEFAULT_NAME'),
			'ACTIVE' => true,
		]);
	}
}
