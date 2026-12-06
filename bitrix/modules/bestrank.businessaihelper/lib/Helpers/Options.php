<?php


namespace Bestrank\BusinessAiHelper\Helpers;

use Bitrix\Main\Application;
use Bitrix\Main\ArgumentException;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Web\Json;

class Options
{
    protected const moduleId = 'bestrank.businessaihelper';

    static string|null $defaultSiteId = null;

    public static function getModuleId(): string
    {
        return self::moduleId;
    }

    public static function getOption($code, $default = ""): string
    {
        return trim(Option::get(self::getModuleId(), $code, $default));
    }


    /**
     * Получить путь к модулю
     * @param bool $absolute
     * @return string
     */
    public static function getModuleDir(bool $absolute = false): string
    {
        if ($absolute) {
            return str_replace('lib/Helpers', "", __DIR__);
        }

        return str_replace([Application::getDocumentRoot(), 'lib/Helpers'], "", __DIR__);
    }

    public static function getDefaultSiteId(): string
    {
        if (is_null(self::$defaultSiteId)) {
            $siteIterator = \Bitrix\Main\SiteTable::getList([
                'select' => ['LID', 'LANGUAGE_ID'],
                'filter' => ['=DEF' => 'Y', '=ACTIVE' => 'Y'],
            ]);
            $defaultSite = $siteIterator->fetch();

            if (!$defaultSite) {
                throw new \Exception((string)Loc::getMessage('BR_BAH_OPTIONS_ERROR_NO_DEFAULT_SITE'));
            }
            self::$defaultSiteId = $defaultSite['LID'];
        }

        return self::$defaultSiteId;
    }
}