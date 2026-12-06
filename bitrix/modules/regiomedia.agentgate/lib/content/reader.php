<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Iblock\InheritedProperty\ElementTemplates;
use Bitrix\Iblock\InheritedProperty\ElementValues;
use Bitrix\Main\Loader;

/**
 * Чтение страниц сайта (элементов инфоблоков) в сыром виде, без экранирования.
 */
final class Reader
{
    private const SELECT = [
        'ID', 'IBLOCK_ID', 'NAME', 'CODE', 'ACTIVE', 'SORT', 'IBLOCK_SECTION_ID', 'ACTIVE_FROM',
        'PREVIEW_TEXT', 'PREVIEW_TEXT_TYPE', 'DETAIL_TEXT', 'DETAIL_TEXT_TYPE', 'TAGS',
        'PREVIEW_PICTURE', 'DETAIL_PICTURE',
        'TIMESTAMP_X_UNIX', 'DETAIL_PAGE_URL',
    ];

    /**
     * Элемент целиком.
     *
     * @return array{ID:int, IBLOCK_ID:int, ACTIVE:bool, VERSION:string, CHANGED:string, URL:string, VALUES:array, TYPES:array}|null
     */
    public static function element(int $id): ?array
    {
        Loader::includeModule('iblock');
        if ($id <= 0) {
            return null;
        }
        $object = \CIBlockElement::GetList([], ['ID' => $id, 'CHECK_PERMISSIONS' => 'N'], false, false, self::SELECT)->GetNextElement(false, true);
        if (!$object) {
            return null;
        }
        // значения берём по ключам с «~»: без него ядро отдаёт текст уже экранированным
        $row = $object->GetFields();
        $iblockId = (int) $row['IBLOCK_ID'];
        $schema = Schema::fields($iblockId);

        $values = [
            'NAME' => (string) $row['~NAME'],
            'CODE' => (string) $row['~CODE'],
            'SECTION_ID' => (int) $row['IBLOCK_SECTION_ID'],
            'SORT' => (int) $row['SORT'],
            'ACTIVE_FROM' => (string) $row['~ACTIVE_FROM'],
            'PREVIEW_TEXT' => (string) $row['~PREVIEW_TEXT'],
            'DETAIL_TEXT' => (string) $row['~DETAIL_TEXT'],
            'TAGS' => (string) $row['~TAGS'],
            'PREVIEW_PICTURE' => (int) $row['PREVIEW_PICTURE'] > 0 ? (string) \CFile::GetPath((int) $row['PREVIEW_PICTURE']) : '',
            'DETAIL_PICTURE' => (int) $row['DETAIL_PICTURE'] > 0 ? (string) \CFile::GetPath((int) $row['DETAIL_PICTURE']) : '',
        ];

        $templates = (new ElementTemplates($iblockId, $id))->findTemplates();
        foreach (Schema::SEO as $code => $template) {
            $own = isset($templates[$template]) && ($templates[$template]['INHERITED'] ?? 'Y') === 'N';
            $values[$code] = $own ? (string) $templates[$template]['TEMPLATE'] : '';
        }

        $properties = [];
        foreach ($object->GetProperties() as $property) {
            $properties[mb_strtoupper((string) $property['CODE'])] = $property;
        }
        foreach ($schema as $code => $field) {
            if ($field['property'] === '') {
                continue;
            }
            $values[$code] = self::propertyValue($field, $properties[mb_strtoupper($field['property'])] ?? null);
        }

        return [
            'ID' => $id,
            'IBLOCK_ID' => $iblockId,
            'ACTIVE' => $row['ACTIVE'] === 'Y',
            'VERSION' => self::version((string) $row['TIMESTAMP_X_UNIX'], $values, $row['ACTIVE'] === 'Y'),
            'CHANGED' => (string) $row['TIMESTAMP_X_UNIX'],
            'URL' => (string) $row['~DETAIL_PAGE_URL'],
            'VALUES' => $values,
            'TYPES' => ['PREVIEW_TEXT' => (string) $row['PREVIEW_TEXT_TYPE'], 'DETAIL_TEXT' => (string) $row['DETAIL_TEXT_TYPE']],
            'FILES' => ['PREVIEW_PICTURE' => (int) $row['PREVIEW_PICTURE'], 'DETAIL_PICTURE' => (int) $row['DETAIL_PICTURE']],
        ];
    }

    /**
     * Версия страницы: дата изменения плюс отпечаток содержимого. Дата меняется
     * раз в секунду, поэтому одной её мало, чтобы заметить чужую правку.
     */
    public static function version(string $changed, array $values, bool $active): string
    {
        return $changed . '-' . substr(hash('sha256', (string) json_encode([$values, $active ? 'Y' : 'N'], JSON_UNESCAPED_UNICODE)), 0, 10);
    }

    /**
     * Страница сразу после записи. Поля поиска ядро кэширует внутри процесса,
     * поэтому только что записанные значения подставляются поверх прочитанных.
     */
    public static function afterWrite(int $id, array $written): ?array
    {
        $element = self::element($id);
        if ($element === null) {
            return null;
        }
        foreach (Schema::SEO as $code => $template) {
            if (array_key_exists($code, $written)) {
                $element['VALUES'][$code] = (string) $written[$code];
            }
        }
        $element['VERSION'] = self::version($element['CHANGED'], $element['VALUES'], $element['ACTIVE']);
        return $element;
    }

    /** Что страница показывает поиску сейчас, с учётом правил раздела и инфоблока. */
    public static function effectiveSeo(int $iblockId, int $id): array
    {
        $computed = (new ElementValues($iblockId, $id))->getValues();
        $result = [];
        foreach (Schema::SEO as $code => $template) {
            $result[$code] = (string) ($computed[$template] ?? '');
        }
        return $result;
    }

    /**
     * Список элементов типа контента.
     *
     * @return array{total:int, items:array}
     */
    public static function list(int $iblockId, array $options): array
    {
        Loader::includeModule('iblock');
        $filter = ['IBLOCK_ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N'];
        if (isset($options['active'])) {
            $filter['ACTIVE'] = $options['active'] ? 'Y' : 'N';
        }
        if (!empty($options['section_id'])) {
            $filter['SECTION_ID'] = (int) $options['section_id'];
            $filter['INCLUDE_SUBSECTIONS'] = 'Y';
        }
        if (($options['query'] ?? '') !== '') {
            $filter['%NAME'] = (string) $options['query'];
        }
        if (!empty($options['ids'])) {
            $filter['ID'] = array_map('intval', $options['ids']);
        }
        $limit = max(1, min(100, (int) ($options['limit'] ?? 30)));
        $page = max(1, (int) ($options['page'] ?? 1));

        $rows = \CIBlockElement::GetList(
            // для снимка порядок должен быть постоянным, иначе страницы списка «поедут» при правках
            ($options['order'] ?? '') === 'id' ? ['ID' => 'ASC'] : ['TIMESTAMP_X' => 'DESC', 'ID' => 'DESC'],
            $filter,
            false,
            ['nPageSize' => $limit, 'iNumPage' => $page, 'checkOutOfRange' => true],
            ['ID', 'IBLOCK_ID', 'NAME', 'CODE', 'ACTIVE', 'IBLOCK_SECTION_ID', 'TIMESTAMP_X', 'DETAIL_PAGE_URL']
        );
        $items = [];
        while ($row = $rows->GetNext(false, true)) {
            $items[] = [
                'id' => (int) $row['ID'],
                'name' => (string) $row['~NAME'],
                'code' => (string) $row['~CODE'],
                'active' => $row['ACTIVE'] === 'Y',
                'section_id' => (int) $row['IBLOCK_SECTION_ID'],
                'changed' => (string) $row['~TIMESTAMP_X'],
                'url' => (string) $row['~DETAIL_PAGE_URL'],
            ];
        }
        return ['total' => (int) $rows->NavRecordCount, 'items' => $items];
    }

    /** Значение свойства в виде, в котором его же принимает запись. */
    private static function propertyValue(array $field, ?array $property)
    {
        $empty = $field['multiple'] ? [] : ($field['type'] === 'integer' || $field['type'] === 'number' ? null : '');
        if ($property === null) {
            return $empty;
        }
        if ($field['type'] === 'enum') {
            $raw = $property['VALUE_XML_ID'];
        } else {
            $raw = $property['~VALUE'] ?? $property['VALUE'];
        }
        if ($raw === false || $raw === null || $raw === '' || $raw === []) {
            return $empty;
        }

        $convert = static function ($value) use ($field) {
            switch ($field['type']) {
                case 'html':
                    return is_array($value) ? (string) ($value['TEXT'] ?? '') : (string) $value;
                case 'integer':
                    return (int) $value;
                case 'number':
                    return (float) $value;
                case 'file':
                    return (string) \CFile::GetPath((int) $value);
                default:
                    return is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string) $value;
            }
        };

        if ($field['multiple']) {
            // у множественного HTML-свойства каждое значение — массив TEXT/TYPE
            $list = is_array($raw) && !isset($raw['TEXT']) ? $raw : [$raw];
            return array_values(array_map($convert, $list));
        }
        if (is_array($raw) && !isset($raw['TEXT'])) {
            $raw = reset($raw);
        }
        return $convert($raw);
    }
}
