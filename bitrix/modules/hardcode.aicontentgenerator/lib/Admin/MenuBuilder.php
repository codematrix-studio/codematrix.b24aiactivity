<?php



namespace Hardcode\AiContentGenerator\Admin;



use Hardcode\AiContentGenerator\Access\Permission;

use Hardcode\AiContentGenerator\License\ModuleLicense;



class MenuBuilder

{

    public const SERVICES_PARENT_MENU = 'global_menu_services';

    public const MENU_ITEMS_ID = 'menu_hardcode_aicontentgenerator';

    public const MENU_ICON = 'hcaig_menu_icon';

    public const PAGE_ICON = 'hcaig_page_icon';



    public static function getPageDefinitions(): array

    {

        return [

            'dashboard' => [

                'text' => 'Дашборд',

                'file' => 'hardcode_aicontentgenerator_dashboard.php',

                'title' => 'Дашборд',

            ],

            'seo' => [

                'text' => 'Генерация SEO',

                'file' => 'hardcode_aicontentgenerator_seo.php',

                'title' => 'Генерация SEO',

            ],

            'queue' => [

                'text' => 'Очередь заданий',

                'file' => 'hardcode_aicontentgenerator_queue.php',

                'title' => 'Очередь заданий',

            ],

            'settings' => [

                'text' => 'Настройки',

                'file' => 'hardcode_aicontentgenerator_settings.php',

                'title' => 'Настройки',

            ],

            'docs' => [

                'text' => 'Документация',

                'file' => 'hardcode_aicontentgenerator_docs.php',

                'title' => 'Документация',

            ],

            'seo_billing' => [

                'text' => 'Биллинг SEO PRO',

                'file' => 'hardcode_aicontentgenerator_seo_billing.php',

                'title' => 'Биллинг SEO PRO',

            ],

        ];

    }



    public static function loadMessages(): void

    {

        static $loaded = false;

        if ($loaded) {

            return;

        }



        IncludeModuleLangFile(

            $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/hardcode.aicontentgenerator/admin/menu.php'

        );

        $loaded = true;

    }



    public static function getModuleTitle(): string

    {

        self::loadMessages();



        global $MESS;



        return (string)($MESS['HCAIG_MENU_MODULE'] ?? ModuleLicense::MODULE_DISPLAY_NAME);

    }



    public static function getModuleTitleFull(): string

    {

        self::loadMessages();



        global $MESS;



        return (string)($MESS['HCAIG_MENU_MODULE_TITLE'] ?? ModuleLicense::MODULE_DISPLAY_NAME);

    }



    /**

     * @return list<array<string, mixed>>

     */

    public static function buildAccessiblePageItems(): array

    {

        $items = [];



        foreach (self::getPageDefinitions() as $pageId => $definition) {

            if (!Permission::canAccessPage($pageId)) {

                continue;

            }



            $items[] = [

                'text' => $definition['text'],

                'url' => $definition['file'] . '?lang=' . LANGUAGE_ID,

                'more_url' => [],

                'title' => $definition['title'],

            ];

        }



        return $items;

    }



    /**

     * @return array<string, mixed>|null

     */

    public static function buildModuleMenuRoot(): ?array

    {

        $items = self::buildAccessiblePageItems();

        if ($items === []) {

            return null;

        }



        return [

            'parent_menu' => self::SERVICES_PARENT_MENU,

            'section' => 'hardcode_aicontentgenerator',

            'sort' => 100,

            'text' => self::getModuleTitle(),

            'title' => self::getModuleTitleFull(),

            'url' => $items[0]['url'],

            'icon' => self::MENU_ICON,

            'page_icon' => self::PAGE_ICON,

            'module_id' => 'hardcode.aicontentgenerator',

            'items_id' => self::MENU_ITEMS_ID,

            'items' => $items,

        ];

    }

}


