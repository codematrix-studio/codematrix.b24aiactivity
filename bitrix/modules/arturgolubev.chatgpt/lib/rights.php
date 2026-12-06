<?
namespace Arturgolubev\Chatgpt;

use \Bitrix\Main\Loader;

class Rights {
	static function getElementsIblocksID($elements, $type = 'E'){
		Loader::includeModule('iblock');

		$iblocks = [];
		
		if($type == 'E'){
			$rdb = \CIBlockElement::GetList([], ['=ID' => $elements], ['IBLOCK_ID'], false, ['IBLOCK_ID']);
			while($dctElement = $rdb->fetch()) {
				$iblocks[] = intval($dctElement['IBLOCK_ID']);
			}
		}else{
			$rdb = \CIBlockSection::GetList([], ['ID' => $elements], false, ['IBLOCK_ID']);
			while($dctSection = $rdb->fetch()) {
				$iblocks[] = intval($dctSection['IBLOCK_ID']);
			}

			$iblocks = array_values(array_unique($iblocks));
		}

		return $iblocks;
	}

	static function getElementIblockID($elementID, $type = 'E'){ // todo?
		$iblockID = 0;

		$elementID = intval($elementID);
		if(!$elementID || !Loader::includeModule('iblock')){
			return $iblockID;
		}

		if($type == 'E'){
			$element = \CIBlockElement::GetByID($elementID)->GetNext(true, false);
			if(is_array($element)){
				$iblockID = $element['IBLOCK_ID'];
			}
		}else{
			$section = \CIBlockSection::GetByID($elementID)->GetNext(true, false);
			if(is_array($section)){
				$iblockID = $section['IBLOCK_ID'];
			}
		}

		return $iblockID;
	}

	static function checkIblockRights($iblockID){
		$iblockID = intval($iblockID);
		if(!$iblockID || !Loader::includeModule('iblock')){
			return false;
		}

		return \CIBlock::GetPermission($iblockID) >= 'W';
	}
}
