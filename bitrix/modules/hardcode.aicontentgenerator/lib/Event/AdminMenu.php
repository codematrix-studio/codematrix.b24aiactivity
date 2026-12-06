<?php



namespace Hardcode\AiContentGenerator\Event;



use Bitrix\Main\Loader;

use Bitrix\Main\Page\Asset;

use Hardcode\AiContentGenerator\Access\Permission;

use Hardcode\AiContentGenerator\Admin\MenuBuilder;

use Hardcode\AiContentGenerator\License\ModuleLicense;



class AdminMenu

{

    public static function onBuildGlobalMenu(array &$globalMenu, array &$moduleMenu): void

    {

        if (ModuleLicense::includeShareware() === Loader::MODULE_NOT_FOUND) {

            return;

        }



        if (!Permission::hasAnyPageAccess()) {

            return;

        }



        $root = MenuBuilder::buildModuleMenuRoot();

        if ($root === null) {

            return;

        }



        $moduleMenu[] = $root;



        Asset::getInstance()->addCss('/bitrix/themes/.default/hardcode.aicontentgenerator.css');
        Asset::getInstance()->addCss('/bitrix/css/hardcode.aicontentgenerator/admin.menu.css');

    }

}


