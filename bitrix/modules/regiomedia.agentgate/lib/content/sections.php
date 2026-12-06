<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Iblock\InheritedProperty\SectionTemplates;
use Bitrix\Iblock\InheritedProperty\SectionValues;
use Bitrix\Main\Loader;
use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\ToolError;

/**
 * Разделы типа контента: дерево, чтение, правка названия, описания, полей поиска,
 * картинок и пользовательских полей простых видов (строка, число, да/нет).
 *
 * Код раздела и место в дереве — часть адресов страниц. Их меняет только ключ с
 * правом «менять строение», и при каждой смене адреса шлюз сам ставит
 * переадресацию 301 со старого адреса на новый (Redirects). Включает и выключает
 * разделы тоже только такой ключ.
 */
final class Sections
{
    /** Поля раздела: код поля шлюза => тип. */
    public const FIELDS = ['NAME' => 'string', 'DESCRIPTION' => 'html', 'SORT' => 'integer', 'SEO_TITLE' => 'string', 'SEO_DESCRIPTION' => 'string', 'SEO_H1' => 'string', 'CODE' => 'code', 'PARENT_ID' => 'parent'];

    /** Поля, от которых зависит адрес: только для права «менять строение». */
    public const STRUCTURE_FIELDS = ['CODE', 'PARENT_ID'];

    private const SEO = ['SEO_TITLE' => 'SECTION_META_TITLE', 'SEO_DESCRIPTION' => 'SECTION_META_DESCRIPTION', 'SEO_H1' => 'SECTION_PAGE_TITLE'];

    /** Картинки раздела: номер файла из media_upload, 0 — убрать. */
    public const IMAGES = ['PICTURE' => 'image', 'DETAIL_PICTURE' => 'image'];

    /** Пользовательские поля, которые шлюз умеет менять: вид поля ядра => тип шлюза. Только одиночные. */
    private const USER_TYPES = ['string' => 'text', 'integer' => 'number_int', 'double' => 'number', 'boolean' => 'boolean'];

    /**
     * Классы кэша тем Аспро: выборки разделов они кэшируют в своей папке и по тегу
     * инфоблока её не сбрасывают — после правки раздела страница показывала бы старое.
     */
    private const THEME_CACHES = ['CLiteCache', 'CNextCache', 'CMaxCache', 'CPremierCache', 'CAllcorp3Cache', 'CAspro'];

    private const SELECT = ['ID', 'IBLOCK_ID', 'NAME', 'CODE', 'ACTIVE', 'SORT', 'IBLOCK_SECTION_ID', 'DEPTH_LEVEL', 'DESCRIPTION', 'DESCRIPTION_TYPE', 'TIMESTAMP_X', 'SECTION_PAGE_URL', 'LEFT_MARGIN', 'RIGHT_MARGIN', 'PICTURE', 'DETAIL_PICTURE'];

    /** Все поля раздела этого типа контента, которые шлюз умеет менять: код => тип. */
    public static function fields(int $iblockId): array
    {
        $fields = self::FIELDS + self::IMAGES;
        foreach (self::userFields($iblockId) as $code => $field) {
            if ($field['writable']) {
                $fields[$code] = $field['type'];
            }
        }
        return $fields;
    }

    /**
     * Пользовательские поля разделов типа контента.
     *
     * @return array<string, array{type:string, label:string, writable:bool, kind:string}>
     */
    public static function userFields(int $iblockId): array
    {
        static $cache = [];
        if (isset($cache[$iblockId])) {
            return $cache[$iblockId];
        }
        $result = [];
        $rows = \CUserTypeEntity::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], ['ENTITY_ID' => 'IBLOCK_' . $iblockId . '_SECTION', 'LANG' => defined('LANGUAGE_ID') ? LANGUAGE_ID : 'ru']);
        while ($row = $rows->Fetch()) {
            $type = self::USER_TYPES[(string) $row['USER_TYPE_ID']] ?? '';
            $result[(string) $row['FIELD_NAME']] = [
                'type' => $type,
                'label' => trim((string) ($row['EDIT_FORM_LABEL'] ?: $row['LIST_COLUMN_LABEL'] ?: '')),
                'writable' => $type !== '' && $row['MULTIPLE'] !== 'Y',
                'kind' => (string) $row['USER_TYPE_ID'] . ($row['MULTIPLE'] === 'Y' ? ', несколько значений' : ''),
            ];
        }
        return $cache[$iblockId] = $result;
    }

    /** Дерево разделов типа контента, сверху вниз. */
    public static function tree(int $iblockId): array
    {
        Loader::includeModule('iblock');
        $items = [];
        $rows = \CIBlockSection::GetList(['LEFT_MARGIN' => 'ASC'], ['IBLOCK_ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N'], false, self::SELECT, ['nTopCount' => 1000]);
        while ($row = $rows->GetNext(true, true)) {
            $items[] = [
                'id' => (int) $row['ID'],
                'parent_id' => (int) $row['IBLOCK_SECTION_ID'],
                'depth' => (int) $row['DEPTH_LEVEL'],
                'name' => (string) $row['~NAME'],
                'code' => (string) $row['~CODE'],
                'active' => $row['ACTIVE'] === 'Y',
                'url' => (string) $row['~SECTION_PAGE_URL'],
            ];
        }
        return $items;
    }

    /**
     * Раздел целиком.
     *
     * @return array{ID:int, IBLOCK_ID:int, ACTIVE:bool, VERSION:string, URL:string, CHILDREN:int, VALUES:array, TYPE:string}|null
     */
    public static function get(int $id): ?array
    {
        Loader::includeModule('iblock');
        if ($id <= 0) {
            return null;
        }
        $row = \CIBlockSection::GetList([], ['ID' => $id, 'CHECK_PERMISSIONS' => 'N'], false, self::SELECT)->GetNext(true, true);
        if (!$row) {
            return null;
        }
        $iblockId = (int) $row['IBLOCK_ID'];
        $values = [
            'NAME' => (string) $row['~NAME'],
            'DESCRIPTION' => (string) $row['~DESCRIPTION'],
            'SORT' => (int) $row['SORT'],
        ];
        $templates = (new SectionTemplates($iblockId, $id))->findTemplates();
        foreach (self::SEO as $code => $template) {
            $own = isset($templates[$template]) && ($templates[$template]['INHERITED'] ?? 'Y') === 'N';
            $values[$code] = $own ? (string) $templates[$template]['TEMPLATE'] : '';
        }
        $files = [];
        foreach (array_keys(self::IMAGES) as $code) {
            $files[$code] = (int) $row[$code];
            $values[$code] = $files[$code] > 0 ? (string) \CFile::GetPath($files[$code]) : '';
        }
        $user = array_filter(self::userFields($iblockId), static fn(array $field): bool => $field['writable']);
        if ($user) {
            // пользовательские поля ядро отдаёт, только когда в отборе есть тип контента
            $userRow = \CIBlockSection::GetList([], ['ID' => $id, 'IBLOCK_ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N'], false, array_merge(['ID', 'IBLOCK_ID'], array_keys($user)))->Fetch() ?: [];
            foreach ($user as $code => $field) {
                $values[$code] = self::userValue($field['type'], $userRow[$code] ?? null);
            }
        }
        $changed = (string) MakeTimeStamp((string) $row['~TIMESTAMP_X']);
        return [
            'ID' => $id,
            'IBLOCK_ID' => $iblockId,
            'ACTIVE' => $row['ACTIVE'] === 'Y',
            'CODE' => (string) $row['~CODE'],
            'PARENT_ID' => (int) $row['IBLOCK_SECTION_ID'],
            'CHANGED' => $changed,
            'VERSION' => self::version($changed, $values),
            'URL' => (string) $row['~SECTION_PAGE_URL'],
            'CHILDREN' => (int) (((int) $row['RIGHT_MARGIN'] - (int) $row['LEFT_MARGIN'] - 1) / 2),
            'VALUES' => $values + ['CODE' => (string) $row['~CODE'], 'PARENT_ID' => (int) $row['IBLOCK_SECTION_ID']],
            'TYPE' => (string) $row['DESCRIPTION_TYPE'],
            'MARGINS' => [(int) $row['LEFT_MARGIN'], (int) $row['RIGHT_MARGIN']],
            'FILES' => $files,
        ];
    }

    /** Значение пользовательского поля в виде шлюза. */
    private static function userValue(string $type, $value)
    {
        if ($type === 'boolean') {
            return (bool) (int) $value;
        }
        if ($value === null || $value === '' || $value === false) {
            return '';
        }
        if ($type === 'number_int') {
            return (int) $value;
        }
        if ($type === 'number') {
            return (float) $value;
        }
        return (string) $value;
    }

    public static function version(string $changed, array $values): string
    {
        return $changed . '-' . substr(hash('sha256', (string) json_encode($values, JSON_UNESCAPED_UNICODE)), 0, 10);
    }

    /** Раздел сразу после записи: поля поиска ядро кэширует внутри процесса, подставляем записанные. */
    public static function afterWrite(int $id, array $written): ?array
    {
        $section = self::get($id);
        if ($section !== null) {
            foreach (self::SEO as $code => $template) {
                if (array_key_exists($code, $written)) {
                    $section['VALUES'][$code] = (string) $written[$code];
                }
            }
            $section['VERSION'] = self::version($section['CHANGED'], $section['VALUES']);
        }
        return $section;
    }

    /**
     * Проверяет правку раздела. Ничего не меняет.
     *
     * @return array{errors:string[], warnings:string[], changes:array, unchanged:string[], write:array}
     */
    public static function plan(Key $key, array $section, array $input): array
    {
        $plan = ['errors' => [], 'warnings' => [], 'changes' => [], 'unchanged' => [], 'write' => []];
        $isNew = empty($section['ID']);
        $structure = $key->sections((int) $section['IBLOCK_ID']) === Key::STRUCTURE;
        $fields = self::fields((int) $section['IBLOCK_ID']);
        // куда раздел встанет: для проверки, не занят ли код по соседству
        $upper = array_change_key_case($input, CASE_UPPER);
        $section['TARGET_PARENT'] = isset($upper['PARENT_ID']) && is_numeric($upper['PARENT_ID']) ? (int) $upper['PARENT_ID'] : (int) ($section['VALUES']['PARENT_ID'] ?? 0);
        foreach ($input as $code => $value) {
            $code = mb_strtoupper((string) $code);
            if (!isset($fields[$code])) {
                $other = self::userFields((int) $section['IBLOCK_ID'])[$code] ?? null;
                $plan['errors'][] = $other !== null
                    ? "Поле {$code} ({$other['kind']}) шлюз менять не умеет: только строки, числа и да/нет по одному значению."
                    : "Поля {$code} у раздела нет. Доступные: " . implode(', ', array_keys($fields)) . '.';
                continue;
            }
            // новому разделу код задать можно всегда: старого адреса, с которого нужна переадресация, у него нет
            if (!$isNew && in_array($code, self::STRUCTURE_FIELDS, true) && !\Regiomedia\AgentGate\Config::redirectsEnabled()) {
                $plan['errors'][] = "Поле {$code}: менять адреса разделов на этом сайте нельзя — переадресации шлюза выключены владельцем.";
                continue;
            }
            if (in_array($code, self::STRUCTURE_FIELDS, true) && !$structure) {
                $plan['errors'][] = "Поле {$code}: менять код и место раздела этому ключу не разрешено — нужно право «менять строение» на разделы.";
                continue;
            }
            if ($code === 'CODE' || $code === 'PARENT_ID') {
                $normal = self::structureValue($code, $value, $section, $plan);
                if ($normal === null) {
                    continue;
                }
                if (!$isNew && (string) ($section['VALUES'][$code] ?? '') === (string) $normal) {
                    $plan['unchanged'][] = $code;
                    continue;
                }
                $plan['write'][$code] = $normal;
                $plan['changes'][$code] = ['before' => $isNew ? null : (string) ($section['VALUES'][$code] ?? ''), 'after' => (string) $normal];
                continue;
            }
            if (is_array($value) || is_object($value)) {
                $plan['errors'][] = "Поле {$code}: ожидается простое значение.";
                continue;
            }
            $type = $fields[$code];
            if ($type === 'image') {
                if ($value === null || $value === '' || $value === 0 || $value === '0' || $value === false) {
                    if ($isNew || (int) ($section['FILES'][$code] ?? 0) === 0) {
                        $plan['unchanged'][] = $code;
                        continue;
                    }
                    $plan['write'][$code] = 0;
                    $plan['changes'][$code] = ['before' => (string) $section['VALUES'][$code], 'after' => 'убрать картинку'];
                    continue;
                }
                if (!is_numeric($value) || (int) $value != $value || (int) $value < 0) {
                    $plan['errors'][] = "Поле {$code}: ожидается номер файла из media_upload либо 0, чтобы убрать картинку.";
                    continue;
                }
                if (!Media::owns((int) $value)) {
                    $plan['errors'][] = "Поле {$code}: файла № " . (int) $value . ' среди загруженных через media_upload нет.';
                    continue;
                }
                $plan['write'][$code] = (int) $value;
                $plan['changes'][$code] = ['before' => $isNew ? null : (string) ($section['VALUES'][$code] ?? ''), 'after' => 'файл № ' . (int) $value . ' (' . \CFile::GetPath((int) $value) . ')'];
                continue;
            }
            if ($type === 'boolean') {
                if (!is_bool($value) && !(is_scalar($value) && array_key_exists((string) $value, ['1' => 1, '0' => 1, 'Y' => 1, 'N' => 1]))) {
                    $plan['errors'][] = "Поле {$code}: ожидается true или false.";
                    continue;
                }
                $normal = is_bool($value) ? $value : in_array((string) $value, ['1', 'Y'], true);
                if (!$isNew && (bool) ($section['VALUES'][$code] ?? false) === $normal) {
                    $plan['unchanged'][] = $code;
                    continue;
                }
                $plan['write'][$code] = $normal;
                $plan['changes'][$code] = ['before' => $isNew ? null : (bool) ($section['VALUES'][$code] ?? false), 'after' => $normal];
                continue;
            }
            if ($type === 'integer' || $type === 'number_int' || $type === 'number') {
                $empty = $type !== 'integer' && ($value === null || $value === '');
                if (!$empty && (!is_numeric($value) || ($type !== 'number' && (int) $value != $value) || ($type === 'integer' && (int) $value < 0))) {
                    $plan['errors'][] = "Поле {$code}: ожидается " . ($type === 'number' ? 'число.' : 'целое число.');
                    continue;
                }
                $normal = $empty ? '' : ($type === 'number' ? (float) $value : (int) $value);
            } elseif ($type === 'text') {
                $normal = trim((string) $value);
                // в строковых полях темы часто держат HTML: те же правила, что для текстов
                foreach (Sanitizer::problems($normal, $key, (string) ($section['VALUES'][$code] ?? '')) as $problem) {
                    $plan['errors'][] = "Поле {$code}: {$problem}.";
                }
                array_push($plan['warnings'], ...Links::check($normal, (string) ($section['VALUES'][$code] ?? ''), $code));
            } elseif ($type === 'html') {
                $normal = (string) $value;
                foreach (Sanitizer::problems($normal, $key, (string) ($section['VALUES'][$code] ?? '')) as $problem) {
                    $plan['errors'][] = "Поле {$code}: {$problem}.";
                }
                $style = Style::check((int) $section['IBLOCK_ID'], $code, $normal);
                array_push($plan['warnings'], ...$style['warnings']);
                array_push($plan['errors'], ...$style['errors']);
                array_push($plan['warnings'], ...Links::check($normal, (string) ($section['VALUES'][$code] ?? ''), $code));
            } else {
                $normal = trim((string) $value);
                foreach (Sanitizer::problems($normal, $key, (string) ($section['VALUES'][$code] ?? '')) as $problem) {
                    $plan['errors'][] = "Поле {$code}: {$problem}.";
                }
                $length = mb_strlen($normal);
                if ($code === 'NAME' && ($normal === '' || $length > 255)) {
                    $plan['errors'][] = 'Поле NAME: название не может быть пустым или длиннее 255 знаков.';
                }
                if (isset(self::SEO[$code]) && $normal !== '') {
                    if (strpos($normal, '{=') !== false) {
                        $plan['warnings'][] = "Поле {$code}: сочетание «{=» сайт прочитает как шаблон подстановки, а не как текст.";
                    }
                    if ($code === 'SEO_TITLE' && $length > 70) {
                        $plan['warnings'][] = "SEO_TITLE: {$length} знаков, в поиске обычно видно до 60–70.";
                    }
                    if ($code === 'SEO_DESCRIPTION' && ($length < 70 || $length > 200)) {
                        $plan['warnings'][] = "SEO_DESCRIPTION: {$length} знаков, обычно хватает 120–180.";
                    }
                }
            }
            if (!$isNew && (string) ($section['VALUES'][$code] ?? '') === (string) $normal) {
                $plan['unchanged'][] = $code;
                continue;
            }
            $plan['write'][$code] = $normal;
            $plan['changes'][$code] = ['before' => $isNew ? null : self::preview((string) $section['VALUES'][$code]), 'after' => self::preview((string) $normal)];
        }
        if ($isNew) {
            if (!isset($plan['write']['NAME'])) {
                $plan['errors'][] = 'Новому разделу нужно название: поле NAME.';
            }
            if (!isset($plan['write']['CODE']) && isset($plan['write']['NAME'])) {
                $code = self::codeFor((string) $plan['write']['NAME']);
                $plan['write']['CODE'] = $code;
                $plan['warnings'][] = "Код раздела не задан, подобран по названию: «{$code}». Он станет частью адреса; чтобы задать свой, передайте поле CODE.";
                if (self::structureValue('CODE', $code, $section, $plan) === null) {
                    unset($plan['write']['CODE']);
                }
            }
        } elseif (array_intersect(array_keys($plan['write']), self::STRUCTURE_FIELDS)) {
            $plan['warnings'][] = 'Может измениться адрес раздела (сейчас ' . $section['URL'] . ') и адреса всего, что в нём лежит: вложенных разделов — ' . $section['CHILDREN'] . '. Если изменится, шлюз поставит со старых адресов переадресацию 301 на новые; откат правки вернёт адрес и развернёт переадресацию.';
        }
        // поля поиска раздела достаются вложенным разделам, у которых своих нет
        if ($section['CHILDREN'] > 0 && array_intersect(array_keys($plan['write']), array_keys(self::SEO))) {
            $plan['warnings'][] = 'У раздела вложенных разделов: ' . $section['CHILDREN'] . '. Те из них, у кого свои поля поиска не заданы, получат эти же значения. Проверьте их страницы через page_inspect; если это не то, что нужно, задайте вложенным разделам свои поля.';
        }
        return $plan;
    }

    /** Код или родитель раздела: проверка и приведение. Null — ошибка, записана в план. */
    private static function structureValue(string $code, $value, array $section, array &$plan)
    {
        $iblockId = (int) $section['IBLOCK_ID'];
        if (is_array($value) || is_object($value)) {
            $plan['errors'][] = "Поле {$code}: ожидается простое значение.";
            return null;
        }
        if ($code === 'PARENT_ID') {
            if (!is_numeric($value) || (int) $value != $value || (int) $value < 0) {
                $plan['errors'][] = 'Поле PARENT_ID: номер раздела-родителя, 0 — верхний уровень.';
                return null;
            }
            $parent = (int) $value;
            if ($parent === 0) {
                return 0;
            }
            $row = \Bitrix\Iblock\SectionTable::getList(['select' => ['ID', 'LEFT_MARGIN', 'RIGHT_MARGIN'], 'filter' => ['=ID' => $parent, '=IBLOCK_ID' => $iblockId]])->fetch();
            if (!$row) {
                $plan['errors'][] = "Поле PARENT_ID: раздела № {$parent} в этом типе контента нет.";
                return null;
            }
            if (!empty($section['ID']) && ((int) $section['ID'] === $parent
                || ((int) $row['LEFT_MARGIN'] > $section['MARGINS'][0] && (int) $row['RIGHT_MARGIN'] < $section['MARGINS'][1]))) {
                $plan['errors'][] = 'Поле PARENT_ID: раздел нельзя перенести в самого себя или во вложенный в него раздел.';
                return null;
            }
            return $parent;
        }
        $text = trim((string) $value);
        if (!preg_match('/^[a-z0-9_-]{1,100}$/', $text)) {
            $plan['errors'][] = 'Поле CODE: только строчные латинские буквы, цифры, дефис и подчёркивание.';
            return null;
        }
        // адреса не должны совпасть: тот же код у соседа по родителю (или во всём типе контента, если так настроен инфоблок)
        $parent = (int) ($section['TARGET_PARENT'] ?? ($section['VALUES']['PARENT_ID'] ?? 0));
        $unique = ((\CIBlock::GetFields($iblockId)['SECTION_CODE']['DEFAULT_VALUE']['UNIQUE'] ?? 'N') === 'Y');
        $filter = ['=IBLOCK_ID' => $iblockId, '=CODE' => $text] + ($unique ? [] : ['=IBLOCK_SECTION_ID' => $parent ?: null]);
        if (!empty($section['ID'])) {
            $filter['!=ID'] = (int) $section['ID'];
        }
        if (\Bitrix\Iblock\SectionTable::getCount($filter)) {
            $plan['errors'][] = "Поле CODE: код «{$text}» уже занят другим разделом" . ($unique ? ' этого типа контента.' : ' на том же уровне.');
            return null;
        }
        return $text;
    }

    /** Код раздела из названия: транслитерация по правилам инфоблока. */
    private static function codeFor(string $name): string
    {
        $code = (string) \CUtil::translit($name, 'ru', ['max_len' => 100, 'change_case' => 'L', 'replace_space' => '-', 'replace_other' => '-', 'delete_repeat_replace' => true]);
        return trim($code, '-') !== '' ? trim($code, '-') : 'razdel-' . date('YmdHis');
    }

    /**
     * Создаёт раздел. По умолчанию выключенным: на сайте его не видно, пока человек
     * не включит; включённым — только по явной просьбе ключа с правом «менять строение».
     *
     * @return int номер раздела
     */
    public static function create(int $iblockId, array $write, bool $active = false): int
    {
        $fields = ['IBLOCK_ID' => $iblockId, 'ACTIVE' => $active ? 'Y' : 'N'] + self::toApi($iblockId, $write, 'html');
        $api = new \CIBlockSection();
        $id = (int) $api->Add($fields, true, true, false);
        if ($id <= 0) {
            throw new ToolError('Сайт не принял раздел: ' . trim(strip_tags((string) $api->LAST_ERROR)));
        }
        self::clearThemeCache();
        return $id;
    }

    /** Поля шлюза в поля ядра. */
    private static function toApi(int $iblockId, array $write, ?string $descriptionType): array
    {
        $known = self::fields($iblockId);
        $fields = [];
        $seo = [];
        foreach ($write as $code => $value) {
            $type = $known[$code] ?? null;
            if ($type === null) {
                continue;
            }
            if (isset(self::SEO[$code])) {
                $seo[self::SEO[$code]] = (string) $value;
            } elseif ($code === 'PARENT_ID') {
                $fields['IBLOCK_SECTION_ID'] = (int) $value ?: false;
            } elseif ($code === 'DESCRIPTION') {
                $fields['DESCRIPTION'] = (string) $value;
                $fields['DESCRIPTION_TYPE'] = in_array($descriptionType, ['text', 'html'], true) ? $descriptionType : 'html';
            } elseif ($type === 'image') {
                // файл копируется в раздел; 0 — убрать картинку
                $fields[$code] = (int) $value > 0 ? (\CFile::MakeFileArray((int) $value) ?: ['del' => 'Y']) : ['del' => 'Y'];
            } elseif ($type === 'boolean') {
                $fields[$code] = $value ? 1 : 0;
            } else {
                $fields[$code] = $value;
            }
        }
        if ($seo) {
            $fields['IPROPERTY_TEMPLATES'] = $seo;
        }
        return $fields;
    }

    /**
     * @param int $keyId чей ключ поменял адрес — для переадресации
     */
    public static function update(array $section, array $write, ?string $descriptionType = null, int $keyId = 0): void
    {
        $fields = self::toApi((int) $section['IBLOCK_ID'], $write, $descriptionType);
        if (!$fields) {
            return;
        }
        $api = new \CIBlockSection();
        if (!$api->Update((int) $section['ID'], $fields, true, true, false)) {
            throw new ToolError('Сайт не принял правку раздела: ' . trim(strip_tags((string) $api->LAST_ERROR)));
        }
        // адрес поменялся — со старого ставим переадресацию 301
        if (isset($fields['CODE']) || array_key_exists('IBLOCK_SECTION_ID', $fields)) {
            $fresh = self::get((int) $section['ID']);
            if ($fresh !== null && $fresh['URL'] !== $section['URL']) {
                Redirects::add($section['URL'], $fresh['URL'], (int) $section['ID'], $keyId);
            }
        }
        if (isset($fields['IPROPERTY_TEMPLATES'])) {
            // при правке части полей ядро сбрасывает посчитанные значения только у них, а остальные
            // оставляет и потому не пересчитывает ничего: сбрасываем целиком сами
            (new SectionValues((int) $section['IBLOCK_ID'], (int) $section['ID']))->clearValues();
        }
        self::clearThemeCache();
    }

    /** Включает или выключает раздел: вместе с ним на сайте появляется или пропадает всё, что в нём лежит. */
    public static function setActive(array $section, bool $active): void
    {
        $api = new \CIBlockSection();
        if (!$api->Update((int) $section['ID'], ['ACTIVE' => $active ? 'Y' : 'N'], false, true, false)) {
            throw new ToolError('Сайт не принял изменение раздела: ' . trim(strip_tags((string) $api->LAST_ERROR)));
        }
        self::clearThemeCache();
    }

    /** Сбрасывает кэш выборок разделов у тем, которые сбрасывать его сами не умеют. Ошибка сброса правку не отменяет. */
    public static function clearThemeCache(): void
    {
        try {
            $names = self::THEME_CACHES;
            $root = rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/') . (defined('BX_PERSONAL_ROOT') ? BX_PERSONAL_ROOT : '/bitrix') . '/cache/';
            foreach ((array) glob($root . '*/iblock/CIBlockSection_GetList', GLOB_ONLYDIR) as $dir) {
                $names[] = basename(dirname($dir, 2));
            }
            $cache = new \CPHPCache();
            foreach (array_unique($names) as $name) {
                if (preg_match('/^[A-Za-z0-9_]+$/', $name)) {
                    $cache->CleanDir('/' . $name . '/iblock/CIBlockSection_GetList/');
                }
            }
        } catch (\Throwable $e) {
            \Regiomedia\AgentGate\Shared\Log::error(\Regiomedia\AgentGate\Config::MODULE_ID, $e, 'Sections::clearThemeCache');
        }
    }

    /**
     * Состояние раздела для копии.
     *
     * @param string[] $touched поля, которые правка меняет: прежние картинки сохраняются копиями только для них
     * @param bool $withActive запомнить, включён ли раздел: для включения и выключения и их отката
     */
    public static function snapshot(array $section, array $touched = [], bool $withActive = false): array
    {
        $files = [];
        foreach (array_keys(self::IMAGES) as $code) {
            // ядро удаляет прежний файл при замене, поэтому сохраняем его копию
            if (in_array($code, $touched, true)) {
                $fileId = (int) ($section['FILES'][$code] ?? 0);
                $files[$code] = $fileId > 0 ? Media::keepCopy($fileId) : 0;
            }
        }
        $snapshot = ['ID' => (int) $section['ID'], 'IBLOCK_ID' => (int) $section['IBLOCK_ID'], 'VALUES' => $section['VALUES'], 'TYPE' => $section['TYPE'], 'FILES' => $files];
        if ($withActive) {
            $snapshot['ACTIVE'] = (bool) $section['ACTIVE'];
        }
        return $snapshot;
    }

    public static function restore(array $snapshot, int $keyId = 0): void
    {
        $current = self::get((int) $snapshot['ID']);
        if ($current === null) {
            throw new ToolError('Раздела № ' . (int) $snapshot['ID'] . ' на сайте больше нет: возвращать некуда.');
        }
        // поля, которых в типе контента уже нет, пропускаются; картинки — по сохранённым копиям файлов
        $write = array_diff_key(array_intersect_key((array) $snapshot['VALUES'], self::fields((int) $current['IBLOCK_ID'])), self::IMAGES);
        // код и место возвращаются, только если поменялись: у копий прежних версий их нет вовсе
        foreach (self::STRUCTURE_FIELDS as $code) {
            if (isset($write[$code]) && (string) $write[$code] === (string) ($current['VALUES'][$code] ?? '')) {
                unset($write[$code]);
            }
        }
        foreach ((array) ($snapshot['FILES'] ?? []) as $code => $fileId) {
            if (isset(self::IMAGES[$code])) {
                $write[$code] = (int) $fileId;
            }
        }
        self::update($current, $write, (string) ($snapshot['TYPE'] ?? ''), $keyId);
        if (array_key_exists('ACTIVE', $snapshot) && (bool) $snapshot['ACTIVE'] !== (bool) $current['ACTIVE']) {
            self::setActive($current, (bool) $snapshot['ACTIVE']);
        }
    }

    private static function preview($value): string
    {
        if (!is_string($value)) {
            return is_bool($value) ? ($value ? 'да' : 'нет') : (string) $value;
        }
        $length = mb_strlen($value);
        return $length <= 240 ? $value : mb_substr($value, 0, 160) . ' … ' . mb_substr($value, -60) . " [всего {$length} знаков]";
    }
}
