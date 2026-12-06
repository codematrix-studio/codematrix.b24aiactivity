<?php
// © 2026 ООО «Региональные Медиа». regiomedia.agentgate — все права защищены; использование — по лицензионному соглашению Маркетплейса 1С-Битрикс.

namespace Regiomedia\AgentGate\Content;

use Bitrix\Iblock\ElementTable;
use Bitrix\Iblock\PropertyEnumerationTable;
use Bitrix\Iblock\PropertyTable;
use Bitrix\Iblock\SectionTable;
use Bitrix\Main\Loader;
use Regiomedia\AgentGate\Access\Key;
use Regiomedia\AgentGate\ToolError;

/**
 * Запись на сайт: проверка того, что прислал агент, и применение.
 * Удаления здесь нет вовсе.
 */
final class Writer
{
    /**
     * Проверяет поля и готовит их к записи. Ничего не меняет.
     *
     * @param array|null $element текущая страница (Reader::element) или null для новой
     * @return array{errors:string[], warnings:string[], changes:array, unchanged:string[], write:array}
     */
    public static function plan(Key $key, int $iblockId, ?array $element, array $input): array
    {
        Loader::includeModule('iblock');
        $schema = Schema::fields($iblockId);
        $allowed = array_flip($key->writableFields($iblockId));
        $isNew = $element === null;
        $plan = ['errors' => [], 'warnings' => [], 'changes' => [], 'unchanged' => [], 'write' => []];

        foreach ($input as $code => $value) {
            $code = mb_strtoupper((string) $code);
            if (!isset($schema[$code])) {
                $plan['errors'][] = "Поля {$code} у этого типа контента нет. Список полей — инструмент content_types.";
                continue;
            }
            $field = $schema[$code];
            if ($field['readonly']) {
                $plan['errors'][] = "Поле {$code} шлюз менять не умеет: оно только для чтения.";
                continue;
            }
            if (!isset($allowed[$code])) {
                $plan['errors'][] = "Поле {$code} этому ключу менять не разрешено.";
                continue;
            }
            if ($field['createOnly'] && !$isNew) {
                $plan['errors'][] = "Поле {$code} задаётся только при создании страницы.";
                continue;
            }

            $errors = [];
            $current = $isNew ? '' : (is_string($element['VALUES'][$code] ?? null) ? (string) $element['VALUES'][$code] : '');
            $normal = self::normalize($code, $field, $value, $iblockId, $key, $errors, $plan['warnings'], $current);
            if ($errors) {
                array_push($plan['errors'], ...$errors);
                continue;
            }
            $same = $field['type'] === 'image'
                ? (!$isNew && (int) $normal === 0 && (string) ($element['VALUES'][$code] ?? '') === '')
                : (!$isNew && self::same($element['VALUES'][$code] ?? null, $normal));
            if ($same) {
                $plan['unchanged'][] = $code;
                continue;
            }
            $plan['write'][$code] = $normal;
            $plan['changes'][$code] = [
                'before' => $isNew ? null : self::preview($element['VALUES'][$code] ?? null),
                'after' => self::preview($normal),
            ];
        }

        if ($isNew) {
            if (!isset($plan['write']['NAME'])) {
                $plan['errors'][] = 'Новой странице нужно название: поле NAME.';
            }
            self::planCode($iblockId, $plan);
        }

        return $plan;
    }

    /** Создаёт страницу неактивной. Возвращает её номер. */
    public static function create(int $iblockId, array $write): int
    {
        [$fields, $properties, $seo] = self::toApi($iblockId, $write);
        $fields['IBLOCK_ID'] = $iblockId;
        $fields['ACTIVE'] = 'N'; // новое — всегда черновик, публикует человек
        if ($properties) {
            $fields['PROPERTY_VALUES'] = $properties;
        }
        if ($seo) {
            $fields['IPROPERTY_TEMPLATES'] = $seo;
        }
        $element = new \CIBlockElement();
        $id = (int) $element->Add($fields, false, true, false);
        if ($id <= 0) {
            throw new ToolError('Сайт не принял страницу: ' . self::plain((string) $element->LAST_ERROR));
        }
        return $id;
    }

    /** Меняет поля существующей страницы. */
    public static function update(array $current, array $write, array $types = []): void
    {
        [$fields, $properties, $seo] = self::toApi((int) $current['IBLOCK_ID'], $write);
        foreach ($types as $code => $type) {
            if (isset($fields[$code]) && in_array($type, ['text', 'html'], true)) {
                $fields[$code . '_TYPE'] = $type;
            }
        }
        if ($properties) {
            \CIBlockElement::SetPropertyValuesEx((int) $current['ID'], (int) $current['IBLOCK_ID'], $properties);
        }
        if ($seo) {
            $fields['IPROPERTY_TEMPLATES'] = $seo;
        }
        // вызываем и без полей: так у страницы обновляется дата изменения и сбрасывается кэш
        $element = new \CIBlockElement();
        if (!$element->Update((int) $current['ID'], $fields, false, true, false)) {
            throw new ToolError('Сайт не принял правку: ' . self::plain((string) $element->LAST_ERROR));
        }
        if ($seo) {
            // при правке части полей поиска ядро не пересчитывает остальные: сбрасываем посчитанное целиком
            (new \Bitrix\Iblock\InheritedProperty\ElementValues((int) $current['IBLOCK_ID'], (int) $current['ID']))->clearValues();
        }
    }

    /** Включает или выключает показ страницы на сайте. */
    public static function setActive(array $current, bool $active): void
    {
        $element = new \CIBlockElement();
        if (!$element->Update((int) $current['ID'], ['ACTIVE' => $active ? 'Y' : 'N'], false, true, false)) {
            throw new ToolError('Сайт не принял изменение: ' . self::plain((string) $element->LAST_ERROR));
        }
    }

    /** Состояние страницы для копии: всё, что шлюз умеет менять. */
    public static function snapshot(array $element, array $touched = []): array
    {
        $values = [];
        $files = [];
        foreach (Schema::fields((int) $element['IBLOCK_ID']) as $code => $field) {
            if ($field['readonly'] || $field['createOnly']) {
                continue;
            }
            if ($field['type'] === 'image') {
                // ядро удаляет прежний файл при замене, поэтому сохраняем его копию; только если правка его трогает
                if (in_array($code, $touched, true)) {
                    $fileId = (int) ($element['FILES'][$code] ?? 0);
                    $files[$code] = $fileId > 0 ? Media::keepCopy($fileId) : 0;
                }
                continue;
            }
            $values[$code] = $element['VALUES'][$code] ?? null;
        }
        return [
            'FILES' => $files,
            'ID' => (int) $element['ID'],
            'IBLOCK_ID' => (int) $element['IBLOCK_ID'],
            'ACTIVE' => (bool) $element['ACTIVE'],
            'VALUES' => $values,
            'TYPES' => $element['TYPES'],
        ];
    }

    /** Возвращает страницу к состоянию из копии. Поля, которых в типе контента уже нет, пропускаются. */
    public static function restore(array $snapshot): void
    {
        $current = Reader::element((int) $snapshot['ID']);
        if ($current === null) {
            throw new ToolError('Страницы № ' . (int) $snapshot['ID'] . ' на сайте больше нет: возвращать некуда.');
        }
        $schema = Schema::fields((int) $current['IBLOCK_ID']);
        $write = [];
        foreach ((array) $snapshot['VALUES'] as $code => $value) {
            if (isset($schema[$code]) && !$schema[$code]['readonly'] && !$schema[$code]['createOnly'] && $schema[$code]['type'] !== 'image') {
                $write[$code] = $value;
            }
        }
        foreach ((array) ($snapshot['FILES'] ?? []) as $code => $fileId) {
            if (isset($schema[$code]) && $schema[$code]['type'] === 'image') {
                $write[$code] = (int) $fileId;
            }
        }
        self::update($current, $write, (array) ($snapshot['TYPES'] ?? []));
        if ((bool) $snapshot['ACTIVE'] !== (bool) $current['ACTIVE']) {
            self::setActive($current, (bool) $snapshot['ACTIVE']);
        }
    }

    // ---------- проверка значений ----------

    private static function normalize(string $code, array $field, $value, int $iblockId, Key $key, array &$errors, array &$warnings, string $current = '')
    {
        if ($field['multiple']) {
            $list = is_array($value) ? array_values($value) : ($value === null || $value === '' ? [] : [$value]);
            $result = [];
            foreach ($list as $item) {
                $normal = self::scalar($code, $field, $item, $iblockId, $key, $errors, $warnings, $current);
                if ($normal !== '' && $normal !== null) {
                    $result[] = $normal;
                }
            }
            return $result;
        }
        if (is_array($value)) {
            $errors[] = "Поле {$code} принимает одно значение, а не список.";
            return null;
        }
        return self::scalar($code, $field, $value, $iblockId, $key, $errors, $warnings, $current);
    }

    private static function scalar(string $code, array $field, $value, int $iblockId, Key $key, array &$errors, array &$warnings, string $current = '')
    {
        if (is_array($value) || is_object($value)) {
            $errors[] = "Поле {$code}: ожидается простое значение.";
            return null;
        }
        switch ($field['type']) {
            case 'html':
                $text = (string) $value;
                foreach (Sanitizer::problems($text, $key, $current) as $problem) {
                    $errors[] = "Поле {$code}: {$problem}.";
                }
                // не похоже на тексты сайта — предупреждение; стоп-фразы — ошибка, если так решил владелец
                $style = Style::check($iblockId, $code, $text);
                array_push($warnings, ...$style['warnings']);
                array_push($errors, ...$style['errors']);
                // новые ссылки на страницы сайта: нет ли среди них несуществующих и переадресаций
                array_push($warnings, ...Links::check($text, $current, $code));
                return $text;

            case 'image':
                if ($value === null || $value === '' || $value === 0 || $value === '0') {
                    return 0; // убрать картинку
                }
                if (!is_numeric($value) || (int) $value != $value || (int) $value < 0) {
                    $errors[] = "Поле {$code}: ожидается номер файла из media_upload либо 0, чтобы убрать картинку.";
                    return null;
                }
                if (!Media::owns((int) $value)) {
                    $errors[] = "Поле {$code}: файла № " . (int) $value . ' среди загруженных через media_upload нет.';
                    return null;
                }
                return (int) $value;

            case 'integer':
                if ($value === null || $value === '') {
                    return $field['property'] === '' ? 0 : null;
                }
                if (!is_numeric($value) || (int) $value != $value || (int) $value < 0) {
                    $errors[] = "Поле {$code}: ожидается целое число.";
                    return null;
                }
                $number = (int) $value;
                if ($code === 'SECTION_ID' && $number > 0 && !SectionTable::getCount(['=ID' => $number, '=IBLOCK_ID' => $iblockId])) {
                    $errors[] = "Поле SECTION_ID: раздела № {$number} в этом типе контента нет.";
                }
                if ($number > 0 && $field['link'] !== '') {
                    // привязка ведёт только в тот инфоблок, который задан у свойства
                    $linkIblock = (int) ($field['linkIblock'] ?? 0);
                    $filter = ['=ID' => $number] + ($linkIblock > 0 ? ['=IBLOCK_ID' => $linkIblock] : []);
                    $isElement = $field['link'] === 'element';
                    if (!($isElement ? ElementTable::getCount($filter) : SectionTable::getCount($filter))) {
                        $what = $isElement ? 'элемента' : 'раздела';
                        $errors[] = $linkIblock > 0
                            ? "Поле {$code}: {$what} № {$number} нет среди тех, к которым это свойство привязывает (тип контента № {$linkIblock})."
                            : "Поле {$code}: {$what} № {$number} на сайте нет.";
                    }
                }
                return $number;

            case 'number':
                if ($value === null || $value === '') {
                    return null;
                }
                $text = str_replace(',', '.', (string) $value);
                if (!is_numeric($text)) {
                    $errors[] = "Поле {$code}: ожидается число.";
                    return null;
                }
                return (float) $text;

            case 'datetime':
                $text = trim((string) $value);
                if ($text === '') {
                    return '';
                }
                $time = strtotime($text);
                if ($time === false) {
                    $errors[] = "Поле {$code}: дата не разобрана. Пишите как 2026-11-12 или 2026-11-12 14:30:00.";
                    return null;
                }
                return (string) ConvertTimeStamp($time, 'FULL');

            case 'enum':
                $text = trim((string) $value);
                if ($text !== '' && !isset($field['enum'][$text])) {
                    $errors[] = "Поле {$code}: значения «{$text}» нет. Допустимые коды: " . implode(', ', array_keys($field['enum'])) . '.';
                    return null;
                }
                return $text;

            default:
                $text = trim((string) $value);
                // строковые поля темы нередко выводят без экранирования: код в них проверяется так же, как в текстах
                foreach (Sanitizer::problems($text, $key, $current) as $problem) {
                    $errors[] = "Поле {$code}: {$problem}.";
                }
                $length = mb_strlen($text);
                if (in_array($code, ['NAME', 'CODE', 'TAGS'], true) && $length > 255) {
                    $errors[] = "Поле {$code}: длиннее 255 знаков.";
                }
                if ($code === 'NAME' && $text === '') {
                    $errors[] = 'Поле NAME: название не может быть пустым.';
                }
                if ($code === 'CODE' && !preg_match('/^[a-z0-9_-]+$/', $text)) {
                    $errors[] = 'Поле CODE: только строчные латинские буквы, цифры, дефис и подчёркивание.';
                }
                if (isset(Schema::SEO[$code]) && $text !== '') {
                    if (strpos($text, '{=') !== false) {
                        $warnings[] = "Поле {$code}: сочетание «{=» сайт прочитает как шаблон подстановки, а не как текст.";
                    }
                    if ($code === 'SEO_TITLE' && $length > 70) {
                        $warnings[] = "SEO_TITLE: {$length} знаков, в поиске обычно видно до 60–70.";
                    }
                    if ($code === 'SEO_DESCRIPTION' && ($length < 70 || $length > 200)) {
                        $warnings[] = "SEO_DESCRIPTION: {$length} знаков, обычно хватает 120–180.";
                    }
                }
                return $text;
        }
    }

    /** Символьный код новой страницы: проверка занятости или подбор по названию. */
    private static function planCode(int $iblockId, array &$plan): void
    {
        $settings = \CIBlock::GetFields($iblockId)['CODE'] ?? [];
        $unique = ($settings['DEFAULT_VALUE']['UNIQUE'] ?? 'N') === 'Y';
        $required = ($settings['IS_REQUIRED'] ?? 'N') === 'Y';
        $taken = static fn(string $code): bool => ElementTable::getCount(['=IBLOCK_ID' => $iblockId, '=CODE' => $code]) > 0;

        if (isset($plan['write']['CODE'])) {
            if ($unique && $taken($plan['write']['CODE'])) {
                $plan['errors'][] = 'Поле CODE: страница с кодом «' . $plan['write']['CODE'] . '» уже есть. Выберите другой.';
            }
            return;
        }
        if ((!$required && !$unique) || !isset($plan['write']['NAME'])) {
            return;
        }
        $base = (string) \CUtil::translit($plan['write']['NAME'], 'ru', [
            'max_len' => 90, 'change_case' => 'L', 'replace_space' => '-', 'replace_other' => '-', 'delete_repeat_replace' => true,
        ]);
        $base = trim($base, '-') ?: 'page';
        $code = $base;
        for ($n = 2; $taken($code) && $n < 100; $n++) {
            $code = $base . '-' . $n;
        }
        $plan['write']['CODE'] = $code;
        $plan['changes']['CODE'] = ['before' => null, 'after' => $code];
        $plan['warnings'][] = "Код страницы не задан, подобран по названию: «{$code}». Он станет частью адреса; чтобы задать свой, передайте поле CODE.";
    }

    // ---------- перевод в вид, который принимает ядро ----------

    /** @return array{0:array, 1:array, 2:array} поля элемента, свойства, шаблоны полей поиска */
    private static function toApi(int $iblockId, array $write): array
    {
        $schema = Schema::fields($iblockId);
        $fields = [];
        $properties = [];
        $seo = [];
        foreach ($write as $code => $value) {
            $field = $schema[$code] ?? null;
            if ($field === null) {
                continue;
            }
            if (isset(Schema::SEO[$code])) {
                $seo[Schema::SEO[$code]] = (string) $value;
            } elseif ($field['property'] !== '') {
                $properties[$field['property']] = self::propertyToApi($iblockId, $field, $value);
            } elseif ($code === 'SECTION_ID') {
                $fields['IBLOCK_SECTION_ID'] = (int) $value ?: false;
                $fields['IBLOCK_SECTION'] = (int) $value ? [(int) $value] : [];
            } elseif ($field['type'] === 'image') {
                // файл копируется в страницу; 0 — убрать картинку
                $fields[$code] = (int) $value > 0 ? (\CFile::MakeFileArray((int) $value) ?: ['del' => 'Y']) : ['del' => 'Y'];
            } elseif ($field['type'] === 'html') {
                $fields[$code] = (string) $value;
                $fields[$code . '_TYPE'] = 'html';
            } else {
                $fields[$code] = $value;
            }
        }
        return [$fields, $properties, $seo];
    }

    private static function propertyToApi(int $iblockId, array $field, $value)
    {
        $one = static function ($item) use ($iblockId, $field) {
            if ($item === null || $item === '') {
                return false;
            }
            if ($field['type'] === 'enum') {
                return self::enumId($iblockId, $field['property'], (string) $item) ?: false;
            }
            if ($field['type'] === 'html') {
                return ['VALUE' => ['TEXT' => (string) $item, 'TYPE' => 'HTML']];
            }
            return $item;
        };
        if ($field['multiple']) {
            $list = array_values(array_filter(array_map($one, (array) $value), static fn($v) => $v !== false));
            return $list ?: false;
        }
        return $one($value);
    }

    private static function enumId(int $iblockId, string $propertyCode, string $xmlId): int
    {
        $property = PropertyTable::getList(['select' => ['ID'], 'filter' => ['=IBLOCK_ID' => $iblockId, '=CODE' => $propertyCode], 'limit' => 1])->fetch();
        if (!$property) {
            return 0;
        }
        $row = PropertyEnumerationTable::getList(['select' => ['ID'], 'filter' => ['=PROPERTY_ID' => $property['ID'], '=XML_ID' => $xmlId], 'limit' => 1])->fetch();
        return $row ? (int) $row['ID'] : 0;
    }

    // ---------- сравнение и показ ----------

    private static function same($before, $after): bool
    {
        $text = static function ($value): string {
            if (is_array($value)) {
                return json_encode(array_map('strval', $value), JSON_UNESCAPED_UNICODE);
            }
            if (is_float($value) || is_int($value)) {
                return (string) (float) $value;
            }
            return (string) $value;
        };
        if ((is_float($after) || is_int($after)) && is_numeric($before)) {
            return (float) $before === (float) $after;
        }
        return $text($before) === $text($after);
    }

    /** Короткий вид значения для отчёта о проверке: длинные тексты обрезаются. */
    private static function preview($value)
    {
        if (is_array($value)) {
            return array_map([self::class, 'preview'], $value);
        }
        if (!is_string($value)) {
            return $value;
        }
        $length = mb_strlen($value);
        if ($length <= 240) {
            return $value;
        }
        return mb_substr($value, 0, 160) . ' … ' . mb_substr($value, -60) . " [всего {$length} знаков]";
    }

    private static function plain(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<br>', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
