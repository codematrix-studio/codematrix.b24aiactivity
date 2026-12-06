<?
/**
 * Created by @aviseen
 * mitup.ru
 */

namespace Mitup\Ai;

use \Bitrix\Main\Localization\Loc;

Loc::loadMessages(__FILE__);

class globalMenu
{
    const MODULE_ID = 'mitup.ai';

    //Icons https://gist.github.com/geff21st/aa4ee371e77c6a07e4b4fac852571d41
    public static function AddGlobalMenuItem(&$aGlobalMenu, &$aModuleMenu)
    {
        global $APPLICATION;
        if($APPLICATION->GetGroupRight(self::MODULE_ID) > "D") {

            if (!isset($aGlobalMenu['global_menu_mitup'])) {
                $aGlobalMenu['global_menu_mitup'] = array(
                    'menu_id' => 'mitup',
                    'text' => Loc::getMessage("MITUP_AI_MENU_TITLE"),
                    'title' => Loc::getMessage("MITUP_AI_MENU_TITLE"),
                    'url' => '',
                    'sort' => 1000,
                    'help_section' => 'custom',
                    'items_id' => 'global_menu_mitup',
                    'items' => array(
                        array(
                            'parent_menu' => 'global_menu_mitup',
                            'sort' => 10,
                            'url' => 'mitup.ai_tasks.php?lang=ru',
                            'text' => Loc::getMessage("MITUP_AI_GENERATION_TITLE"),
                            'title' => Loc::getMessage("MITUP_AI_GENERATION_TITLE"),
                            'icon' => 'fileman_menu_icon',
                            'page_icon' => 'fileman_menu_icon',
                            'items_id' => 'menu_generation',
                            'items' => array(
                                array(
                                    'parent_menu' => 'menu_generation',
                                    'sort' => 10,
                                    'url' => 'mitup.ai_tasks.php?lang=ru',
                                    'text' => Loc::getMessage("MITUP_AI_SECTION1_TITLE"),
                                    'title' => Loc::getMessage("MITUP_AI_SECTION1_TITLE"),
                                    'icon' => 'fileman_menu_icon',
                                    'page_icon' => 'fileman_menu_icon',
                                    'more_url' => array(
                                        "mitup.ai_tasks_view.php",
                                    ),
                                ),
                                array(
                                    'parent_menu' => 'menu_generation',
                                    'sort' => 20,
                                    'url' => 'mitup.ai_template.php?lang=ru',
                                    'text' => Loc::getMessage("MITUP_AI_SECTION2_TITLE"),
                                    'title' => Loc::getMessage("MITUP_AI_SECTION2_TITLE"),
                                    'icon' => '/bitrix/themes/.default/icons/mitup.ai/template.svg',
                                    'page_icon' => '/bitrix/themes/.default/icons/mitup.ai/template.svg',
                                    'more_url' => array(
                                        "mitup.ai_template_edit.php?lang=ru",
                                        "mitup.ai_template_edit.php?id=*&lang=ru",
                                    ),
                                ),
                                array(
                                    'parent_menu' => 'menu_generation',
                                    'sort' => 30,
                                    'url' => 'mitup.ai_custom_query.php?lang=ru',
                                    'text' => Loc::getMessage("MITUP_AI_SECTION5_TITLE"),
                                    'title' => Loc::getMessage("MITUP_AI_SECTION5_TITLE"),
                                    'icon' => 'form_menu_icon',
                                    'page_icon' => 'form_menu_icon',
                                ),
                            ),
                        ),
                        array(
                            'parent_menu' => 'global_menu_mitup',
                            'sort' => 20,
                            'url' => 'mitup.ai_uniqueness_tasks.php?lang=ru',
                            'text' => Loc::getMessage("MITUP_AI_UNIQUENESS_TITLE"),
                            'title' => Loc::getMessage("MITUP_AI_UNIQUENESS_TITLE"),
                            'icon' => 'fileman_menu_icon',
                            'page_icon' => 'fileman_menu_icon',
                            'items_id' => 'menu_uniqueness',
                            'items' => array(
                                array(
                                    'parent_menu' => 'menu_uniqueness',
                                    'sort' => 10,
                                    'url' => 'mitup.ai_uniqueness_tasks.php?lang=ru',
                                    'text' => Loc::getMessage("MITUP_AI_SECTION6_TITLE"),
                                    'title' => Loc::getMessage("MITUP_AI_SECTION6_TITLE"),
                                    'icon' => 'fileman_menu_icon',
                                    'page_icon' => 'fileman_menu_icon',
                                    'more_url' => array(
                                        "mitup.ai_uniqueness_tasks_view.php",
                                    ),
                                ),
                            ),
                        ),
                        array(
                            'parent_menu' => 'global_menu_mitup',
                            'sort' => 30,
                            'url' => 'mitup.ai_settings.php?lang=ru',
                            'text' => Loc::getMessage("MITUP_AI_SECTION3_TITLE"),
                            'title' => Loc::getMessage("MITUP_AI_SECTION3_TITLE"),
                            'icon' => 'sys_menu_icon',
                            'page_icon' => 'sys_page_icon',
                            'items_id' => 'menu_custom',
                        ),
                        array(
                            'parent_menu' => 'global_menu_mitup',
                            'sort' => 40,
                            'url' => 'mitup.ai_start.php?lang=ru',
                            'text' => Loc::getMessage("MITUP_AI_SECTION4_TITLE"),
                            'title' => Loc::getMessage("MITUP_AI_SECTION4_TITLE"),
                            'icon' => 'support_menu_icon',
                            'page_icon' => 'support_menu_icon',
                            'items_id' => 'menu_custom',
                        ),
                    ),
                );
            }
        }
    }
}

?>