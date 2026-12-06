<?php



namespace Despi\Aiconnector\Core\Services\Module;

use Bitrix\Main\Localization\Loc;

Loc::loadLanguageFile(__FILE__);
Loc::setCurrentLang('ru');

class LangMsg
{
	


	public static function get(string $messId = '', array $params = [], string $defaultMsg = ''): string
	{
		$locMsg = Loc::getMessage($messId, $params);
		if ($locMsg !== null && mb_strlen($locMsg) > 0) {
			return $locMsg;
		}

		$replace = array_map(static fn(mixed $v): string => (string)$v, array_values($params));

		return str_replace(array_keys($params), $replace, $defaultMsg);
	}
}
