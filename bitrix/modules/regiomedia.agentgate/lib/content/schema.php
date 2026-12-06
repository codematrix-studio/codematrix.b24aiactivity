<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Iblock\IblockTable;
use Bitrix\Iblock\PropertyEnumerationTable;
use Bitrix\Iblock\PropertyTable;
use Bitrix\Main\Loader;

/**
 * Описание полей типа контента (инфоблока) в виде, понятном агенту.
 *
 * Типы полей: string, html, integer, number, datetime, enum, image, file.
 * Свойства получают код вида PROP_<КОД СВОЙСТВА>.
 */
final class Schema
{
    /** Поля поиска элемента: код поля шлюза => код шаблона Битрикса. */
    public const SEO = [
        'SEO_TITLE' => 'ELEMENT_META_TITLE',
        'SEO_DESCRIPTION' => 'ELEMENT_META_DESCRIPTION',
        'SEO_H1' => 'ELEMENT_PAGE_TITLE',
    ];

    private static array $cache = [];

    private static ?array $iblocks = null;

    /**
     * Типы контента сайта шлюза: инфоблоки, привязанные к выбранному сайту.
     *
     * @return array<int, array{ID:int, NAME:string, CODE:string, TYPE:string, CATALOG:bool}>
     */
    public static function iblocks(): array
    {
        if (self::$iblocks !== null) {
            return self::$iblocks;
        }
        Loader::includeModule('iblock');
        $onSite = [];
        foreach (\Bitrix\Iblock\IblockSiteTable::getList(['select' => ['IBLOCK_ID'], 'filter' => ['=SITE_ID' => \Regiomedia\AgentGate\Config::siteId()]])->fetchAll() as $row) {
            $onSite[(int) $row['IBLOCK_ID']] = true;
        }
        $catalogs = [];
        if (Loader::includeModule('catalog')) {
            foreach (\Bitrix\Catalog\CatalogIblockTable::getList(['select' => ['IBLOCK_ID', 'PRODUCT_IBLOCK_ID']])->fetchAll() as $row) {
                $catalogs[(int) $row['IBLOCK_ID']] = true;
                $catalogs[(int) $row['PRODUCT_IBLOCK_ID']] = true;
            }
        }
        $result = [];
        $rows = IblockTable::getList(['select' => ['ID', 'NAME', 'CODE', 'IBLOCK_TYPE_ID'], 'filter' => ['=ACTIVE' => 'Y'], 'order' => ['IBLOCK_TYPE_ID' => 'ASC', 'SORT' => 'ASC', 'ID' => 'ASC']]);
        while ($row = $rows->fetch()) {
            $id = (int) $row['ID'];
            if (!isset($onSite[$id])) {
                continue; // инфоблок другого сайта: агенту его не видно
            }
            $result[$id] = ['ID' => $id, 'NAME' => (string) $row['NAME'], 'CODE' => (string) $row['CODE'], 'TYPE' => (string) $row['IBLOCK_TYPE_ID'], 'CATALOG' => isset($catalogs[$id])];
        }
        return self::$iblocks = $result;
    }

    /**
     * Поля типа контента.
     *
     * @return array<string, array{title:string, type:string, multiple:bool, readonly:bool, createOnly:bool, enum:array, property:string, link:string, linkIblock:int, note:string}>
     */
    public static function fields(int $iblockId): array
    {
        if (isset(self::$cache[$iblockId])) {
            return self::$cache[$iblockId];
        }
        Loader::includeModule('iblock');
        $field = static fn(string $title, string $type, array $extra = []): array => $extra + [
            'title' => $title, 'type' => $type, 'multiple' => false, 'readonly' => false,
            'createOnly' => false, 'enum' => [], 'property' => '', 'link' => '', 'linkIblock' => 0, 'note' => '',
        ];

        $fields = [
            'NAME' => $field('Название', 'string'),
            'CODE' => $field('Символьный код, часть адреса страницы', 'string', ['createOnly' => true, 'note' => 'Задаётся только при создании: смена кода меняет адрес страницы.']),
            'SECTION_ID' => $field('Раздел (номер), 0 — без раздела', 'integer'),
            'SORT' => $field('Сортировка', 'integer'),
            'ACTIVE_FROM' => $field('Дата начала активности', 'datetime', ['note' => 'Вид: 2026-11-12 или 2026-11-12 14:30:00. Пустая строка — убрать дату.']),
            'PREVIEW_TEXT' => $field('Анонс', 'html'),
            'DETAIL_TEXT' => $field('Подробный текст', 'html'),
            'TAGS' => $field('Теги через запятую', 'string'),
            'PREVIEW_PICTURE' => $field('Картинка анонса (обложка)', 'image', ['note' => 'При чтении — адрес картинки. При записи — номер файла из media_upload; 0 — убрать картинку.']),
            'DETAIL_PICTURE' => $field('Картинка в подробном тексте', 'image', ['note' => 'При чтении — адрес картинки. При записи — номер файла из media_upload; 0 — убрать картинку.']),
            'SEO_TITLE' => $field('Заголовок окна браузера (title)', 'string', ['note' => 'Пустая строка — брать по правилу раздела или инфоблока.']),
            'SEO_DESCRIPTION' => $field('Описание для поиска (description)', 'string', ['note' => 'Пустая строка — брать по правилу раздела или инфоблока.']),
            'SEO_H1' => $field('Заголовок страницы (H1)', 'string', ['note' => 'Пустая строка — брать по правилу раздела или инфоблока.']),
        ];

        $rows = PropertyTable::getList([
            'select' => ['ID', 'CODE', 'NAME', 'PROPERTY_TYPE', 'USER_TYPE', 'MULTIPLE', 'LINK_IBLOCK_ID'],
            'filter' => ['=IBLOCK_ID' => $iblockId, '=ACTIVE' => 'Y', '!=CODE' => false],
            'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
        ]);
        while ($row = $rows->fetch()) {
            $code = (string) $row['CODE'];
            if (!preg_match('/^[A-Za-z0-9_]+$/', $code)) {
                continue;
            }
            $userType = (string) $row['USER_TYPE'];
            $extra = ['multiple' => $row['MULTIPLE'] === 'Y', 'property' => $code];
            switch ($row['PROPERTY_TYPE']) {
                case 'S':
                    if ($userType === '') {
                        $type = 'string';
                    } elseif ($userType === 'HTML') {
                        $type = 'html';
                    } elseif (in_array($userType, ['directory', 'Date', 'DateTime'], true)) {
                        $type = 'string';
                    } else {
                        $type = 'string';
                        $extra['readonly'] = true; // незнакомый вид свойства: читать можно, менять нет
                    }
                    break;
                case 'N':
                    $type = 'number';
                    $extra['readonly'] = $userType !== '';
                    break;
                case 'L':
                    $type = 'enum';
                    $enum = PropertyEnumerationTable::getList(['select' => ['XML_ID', 'VALUE'], 'filter' => ['=PROPERTY_ID' => $row['ID']], 'order' => ['SORT' => 'ASC']]);
                    while ($item = $enum->fetch()) {
                        $extra['enum'][(string) $item['XML_ID']] = (string) $item['VALUE'];
                    }
                    break;
                case 'E':
                case 'G':
                    $type = 'integer';
                    $extra['note'] = $row['PROPERTY_TYPE'] === 'E' ? 'Номер связанного элемента.' : 'Номер связанного раздела.';
                    $extra['link'] = $row['PROPERTY_TYPE'] === 'E' ? 'element' : 'section';
                    // 0 — свойство разрешает привязку к любому инфоблоку
                    $extra['linkIblock'] = (int) $row['LINK_IBLOCK_ID'];
                    // список и поле с автоподстановкой хранят те же номера, что и обычная привязка
                    $extra['readonly'] = !in_array($userType, ['', 'EList', 'EAutocomplete', 'SectionAuto'], true);
                    break;
                case 'F':
                    $type = 'file';
                    $extra['readonly'] = true; // загрузка файлов — отдельным инструментом, в этой версии его нет
                    break;
                default:
                    continue 2;
            }
            $fields['PROP_' . mb_strtoupper($code)] = $field((string) $row['NAME'], $type, $extra);
        }

        return self::$cache[$iblockId] = $fields;
    }

    /** Поля, которые шлюз по умолчанию предлагает разрешить для записи. @return string[] */
    public static function defaultWritable(int $iblockId, bool $catalog): array
    {
        if ($catalog) {
            // название и описание товара перезаписывает обмен с 1С: агенту — только поля для поиска
            return array_keys(self::SEO);
        }
        $codes = [];
        foreach (self::fields($iblockId) as $code => $field) {
            if (!$field['readonly']) {
                $codes[] = $code;
            }
        }
        return $codes;
    }
}
