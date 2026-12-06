<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Shared\Page;

use Bitrix\Iblock\ElementTable;
use Bitrix\Iblock\IblockTable;
use Bitrix\Main\Application;
use Bitrix\Main\Data\Cache;
use Bitrix\Main\Loader;

/**
 * Определяет по адресу страницы, карточка какого товара на ней открыта.
 *
 * Два шага, от точного к запасному:
 *  1. адрес сверяется с шаблоном адреса детальной страницы из настроек инфоблока;
 *  2. если не подошло — последний сегмент адреса ищется как символьный код или ID.
 *
 * Результат кэшируется по адресу и сбрасывается штатным тегом инфоблока.
 */
final class ProductResolver
{
    private const CACHE_TTL = 3600;
    private const CACHE_DIR = '/overplan/product_resolver';

    /**
     * @param string $path      адрес страницы без домена, можно с параметрами
     * @param int[]  $iblockIds инфоблоки, в которых искать (каталоги из настроек модуля)
     * @param string $siteDir   каталог сайта, обычно "/"
     * @return array{ID:int, IBLOCK_ID:int, BY:string}|null
     */
    public static function resolve(string $path, array $iblockIds, string $siteDir = '/'): ?array
    {
        $iblockIds = array_values(array_unique(array_filter(array_map('intval', $iblockIds))));
        $path = self::normalizePath($path);
        if (!$iblockIds || $path === '/' || !Loader::includeModule('iblock')) {
            return null;
        }

        $cache = Cache::createInstance();
        $cacheId = md5($path . '|' . implode(',', $iblockIds) . '|' . $siteDir);
        if ($cache->initCache(self::CACHE_TTL, $cacheId, self::CACHE_DIR)) {
            $cached = $cache->getVars();
            return $cached['found'] ? $cached['value'] : null;
        }

        $value = self::find($path, $iblockIds, $siteDir);

        if ($cache->startDataCache()) {
            $tagged = Application::getInstance()->getTaggedCache();
            $tagged->startTagCache(self::CACHE_DIR);
            foreach ($iblockIds as $iblockId) {
                $tagged->registerTag('iblock_id_' . $iblockId);
            }
            $tagged->endTagCache();
            $cache->endDataCache(['found' => $value !== null, 'value' => $value]);
        }

        return $value;
    }

    private static function find(string $path, array $iblockIds, string $siteDir): ?array
    {
        $templates = [];
        $rows = IblockTable::getList([
            'filter' => ['@ID' => $iblockIds],
            'select' => ['ID', 'DETAIL_PAGE_URL'],
        ]);
        while ($row = $rows->fetch()) {
            $templates[(int) $row['ID']] = (string) $row['DETAIL_PAGE_URL'];
        }

        // 1. по шаблону адреса из настроек инфоблока
        foreach ($templates as $iblockId => $template) {
            $regex = self::templateToRegex($template, $siteDir);
            if ($regex === null || !preg_match($regex, $path, $m)) {
                continue;
            }
            $found = self::fetch($iblockId, $m['code'] ?? null, isset($m['id']) ? (int) $m['id'] : null);
            if ($found) {
                return $found + ['BY' => 'template'];
            }
        }

        // 2. запасной путь: последний сегмент адреса
        $segments = array_values(array_filter(explode('/', $path), 'strlen'));
        $last = (string) end($segments);
        $last = preg_replace('/\.(html?|php)$/i', '', $last);
        if ($last === '' || $last === 'index') {
            return null;
        }
        foreach (array_keys($templates) as $iblockId) {
            $found = self::fetch($iblockId, $last, ctype_digit($last) ? (int) $last : null);
            if ($found) {
                return $found + ['BY' => 'fallback'];
            }
        }

        return null;
    }

    /** Превращает шаблон вида #SITE_DIR#/catalog/#SECTION_CODE#/#ELEMENT_CODE#/ в регулярное выражение. */
    private static function templateToRegex(string $template, string $siteDir): ?string
    {
        if (strpos($template, '#ELEMENT_CODE#') === false
            && strpos($template, '#ELEMENT_ID#') === false
            && strpos($template, '#ID#') === false
            && strpos($template, '#CODE#') === false
        ) {
            return null; // например, #PRODUCT_URL# у инфоблока предложений
        }

        $template = str_replace(['#SITE_DIR#', '#SERVER_NAME#', '#LANG#'], [rtrim($siteDir, '/'), '', ''], $template);
        // normalizePath здесь нельзя: знак # в шаблоне parse_url принял бы за начало якоря
        $template = '/' . ltrim((string) preg_replace('~/{2,}~', '/', $template), '/');

        $map = [
            '#ELEMENT_CODE#' => '(?<code>[^/]+)',
            '#CODE#' => '(?<code>[^/]+)',
            '#ELEMENT_ID#' => '(?<id>\d+)',
            '#ID#' => '(?<id>\d+)',
            '#SECTION_CODE_PATH#' => '.+?',
            '#SECTION_CODE#' => '[^/]+',
            '#SECTION_ID#' => '\d+',
            '#IBLOCK_CODE#' => '[^/]+',
            '#IBLOCK_ID#' => '\d+',
            '#IBLOCK_TYPE_ID#' => '[^/]+',
            '#EXTERNAL_ID#' => '[^/]+',
        ];

        $regex = preg_quote($template, '~');
        foreach ($map as $placeholder => $pattern) {
            $regex = str_replace(preg_quote($placeholder, '~'), $pattern, $regex);
        }
        if (strpos($regex, '\#') !== false) {
            return null; // остался незнакомый подстановочный код
        }

        return '~^' . rtrim($regex, '/') . '/?$~u';
    }

    private static function fetch(int $iblockId, ?string $code, ?int $id): ?array
    {
        $filter = ['=IBLOCK_ID' => $iblockId, '=ACTIVE' => 'Y'];
        if ($code !== null && $code !== '') {
            $row = ElementTable::getList([
                'filter' => $filter + ['=CODE' => $code],
                'select' => ['ID', 'IBLOCK_ID'],
                'limit' => 1,
            ])->fetch();
            if ($row) {
                return ['ID' => (int) $row['ID'], 'IBLOCK_ID' => (int) $row['IBLOCK_ID']];
            }
        }
        if ($id !== null && $id > 0) {
            $row = ElementTable::getList([
                'filter' => $filter + ['=ID' => $id],
                'select' => ['ID', 'IBLOCK_ID'],
                'limit' => 1,
            ])->fetch();
            if ($row) {
                return ['ID' => (int) $row['ID'], 'IBLOCK_ID' => (int) $row['IBLOCK_ID']];
            }
        }

        return null;
    }

    private static function normalizePath(string $path): string
    {
        $path = (string) parse_url($path, PHP_URL_PATH);
        $path = rawurldecode($path);
        $path = preg_replace('~/index\.php$~', '/', $path);
        $path = '/' . ltrim((string) preg_replace('~/{2,}~', '/', $path), '/');

        return $path;
    }
}
