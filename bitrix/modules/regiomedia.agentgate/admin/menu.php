<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

use Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

/** @global CMain $APPLICATION */
if ($APPLICATION->GetGroupRight('regiomedia.agentgate') < 'R') {
    return false;
}

return [
    'parent_menu' => 'global_menu_services',
    'section' => 'regiomedia_agentgate',
    'sort' => 520,
    'text' => Loc::getMessage('OVERPLAN_AG_MENU'),
    'title' => Loc::getMessage('OVERPLAN_AG_MENU_TITLE'),
    'url' => 'regiomedia_agentgate_keys.php?lang=' . LANGUAGE_ID,
    'icon' => 'sys_menu_icon',
    'page_icon' => 'sys_page_icon',
    'items_id' => 'menu_regiomedia_agentgate',
    'more_url' => ['regiomedia_agentgate_keys.php', 'regiomedia_agentgate_yandex.php', 'regiomedia_agentgate_profiles.php', 'regiomedia_agentgate_style.php', 'regiomedia_agentgate_shop.php'],
    'items' => [
        ['text' => Loc::getMessage('OVERPLAN_AG_MENU_KEYS'), 'url' => 'regiomedia_agentgate_keys.php?lang=' . LANGUAGE_ID],
        ['text' => Loc::getMessage('OVERPLAN_AG_MENU_PROFILES'), 'url' => 'regiomedia_agentgate_profiles.php?lang=' . LANGUAGE_ID],
        ['text' => Loc::getMessage('OVERPLAN_AG_MENU_STYLE'), 'url' => 'regiomedia_agentgate_style.php?lang=' . LANGUAGE_ID],
        ['text' => Loc::getMessage('OVERPLAN_AG_MENU_SHOP'), 'url' => 'regiomedia_agentgate_shop.php?lang=' . LANGUAGE_ID],
        ['text' => Loc::getMessage('OVERPLAN_AG_MENU_LOG'), 'url' => 'regiomedia_agentgate_log.php?lang=' . LANGUAGE_ID],
        ['text' => Loc::getMessage('OVERPLAN_AG_MENU_YANDEX'), 'url' => 'regiomedia_agentgate_yandex.php?lang=' . LANGUAGE_ID],
    ],
];
