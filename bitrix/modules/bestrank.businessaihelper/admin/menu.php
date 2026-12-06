<?php

defined('B_PROLOG_INCLUDED') and (B_PROLOG_INCLUDED === true) or die();

/** @var $APPLICATION CMain */

use Bitrix\Main\Localization\Loc;

Bitrix\Main\Localization\Loc::loadMessages(__FILE__);

if ($APPLICATION->getGroupRight('bestrank.businessaihelper') >= 'R') {
    return [
        "parent_menu" => "global_menu_bestrank",
        "section" => "bestrank_businessaihelper",
        "sort" => "ii_dlya_biznesa",
        "text" => Loc::getMessage('BR_BAH_MENU_TITLE'),
        "title" => Loc::getMessage('BR_BAH_MENU_TITLE'),
        "items_id" => "menu_bestrank_bushestore",
        "items" => [
            [
                "text" => Loc::getMessage('BR_BAH_MENU_PROFILES_MODEL'),
                "title" => Loc::getMessage('BR_BAH_MENU_PROFILES_MODEL'),
                "url" => "bestrank_businessaihelper_model_profile.php?lang=" . LANGUAGE_ID,
            ],
            [
                "text" => Loc::getMessage('BR_BAH_MENU_PROMPTS'),
                "title" => Loc::getMessage('BR_BAH_MENU_PROMPTS'),
                "url" => "bestrank_businessaihelper_prompt.php?lang=" . LANGUAGE_ID,
            ],
            [
                "text" => Loc::getMessage('BR_BAH_MENU_HISTORY'),
                "title" => Loc::getMessage('BR_BAH_MENU_HISTORY'),
                "url" => "bestrank_businessaihelper_history.php?lang=" . LANGUAGE_ID,
            ],
        ]
    ];
}

return false;