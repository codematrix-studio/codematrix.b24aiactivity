<?php


namespace Bestrank\BusinessAiHelper\Handlers;

use Bitrix\Main\Localization\Loc;

class BuildGlobalMenu
{
    public static function addMenuItem(&$aGlobalMenu, &$aModuleMenu): void
    {
        global $USER;
        global $APPLICATION;

        if (!$USER->IsAdmin() || is_array($aGlobalMenu['global_menu_bestrank'])) {
            return;
        }

        $aGlobalMenu['global_menu_bestrank'] = [
            "menu_id" => "bestrank",
            "text" => Loc::getMessage('GLOBAL_MENU_BESTRANK_TEXT'),
            "title" => Loc::getMessage('GLOBAL_MENU_BESTRANK_TITLE'),
            "sort" => 1000,
            "items_id" => "global_menu_bestrank",
            "items" => []
        ];

        $APPLICATION->SetAdditionalCSS("/bitrix/css/bestrank.globalmenu/style.css");
    }
}