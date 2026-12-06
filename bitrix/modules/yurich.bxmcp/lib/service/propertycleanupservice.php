<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlockElement;
use CIBlockProperty;
use CIBlockPropertyEnum;

/**
 * Order in the values of the catalogue filter: one colour written five ways becomes one value.
 *
 * Reads list properties (their enum values), plain string properties and "directory" properties
 * (rows of a highload reference book) of an open infoblock, and of its offers when that infoblock is
 * open too. Values that mean the same are put into groups: different case, extra or trailing spaces,
 * Latin letters that look like Cyrillic ones, «ё», quotes around the value, the same number with a
 * unit written differently («1 л», «1л», «1 литр»). Different numbers never land in one group:
 * «1 л» and «10 л» stay apart, whatever else looks alike. A cut word («красн.») and a mapping the
 * user gives («Red» → «Красный») make groups too, but those are shown apart as suspicious.
 *
 * Merging a group moves every product to the chosen value (list: the enum id, reference book: the
 * row's UF_XML_ID, string: the text itself), then deletes the emptied list values or reference book
 * rows when asked. One call is one journal entry; its undo puts back every product's old values and
 * recreates the deleted list values, with their old ids when the database lets us.
 *
 * Deleting list values changes the structure of the infoblock, so it needs the same switch as the
 * other structure changes (allow_schema); without it the emptied values stay and the answer says so.
 * The undo step is signed with a key of the site: nobody can hand it list values or ids of their own.
 */
class PropertyCleanupService
{
    /** Products whose values are read per property (string and reference book properties). */
    public const SCAN_LIMIT = 20000;
    /** Products changed by one merge call; the rest is left for the next call. */
    public const MERGE_LIMIT = 500;
    private const MAX_DISTINCT = 3000;
    private const MAX_GROUPS = 100;
    private const MAX_PROPERTIES = 40;
    private const MAX_MAPPING = 100;
    private const MAX_VALUE_LENGTH = 255;
    private const BATCH = 500;
    /** Free text and service fields: duplicates there are not a filter problem. */
    private const SKIP_CODES = [
        'ARTNUMBER', 'CML2_ARTICLE', 'CML2_BAR_CODE', 'TITLE', 'KEYWORDS', 'META_DESCRIPTION', 'META_KEYWORDS',
        'BROWSER_TITLE', 'BLOG_POST_ID', 'BLOG_COMMENTS_CNT', 'FORUM_TOPIC_ID', 'FORUM_MESSAGE_CNT', 'vote_count',
        'vote_sum', 'rating',
    ];
    /** Unit spellings => the unit as the group shows it. */
    private const UNITS = [
        'л' => 'л', 'l' => 'л', 'лит' => 'л', 'литр' => 'л', 'литра' => 'л', 'литров' => 'л', 'ltr' => 'л',
        'мл' => 'мл', 'ml' => 'мл', 'миллилитр' => 'мл', 'миллилитра' => 'мл', 'миллилитров' => 'мл',
        'кг' => 'кг', 'kg' => 'кг', 'кило' => 'кг', 'килограмм' => 'кг', 'килограмма' => 'кг', 'килограммов' => 'кг',
        'г' => 'г', 'гр' => 'г', 'g' => 'г', 'gr' => 'г', 'грамм' => 'г', 'грамма' => 'г', 'граммов' => 'г',
        'м' => 'м', 'm' => 'м', 'метр' => 'м', 'метра' => 'м', 'метров' => 'м',
        'см' => 'см', 'cm' => 'см', 'сантиметр' => 'см', 'сантиметра' => 'см', 'сантиметров' => 'см',
        'мм' => 'мм', 'mm' => 'мм', 'миллиметр' => 'мм', 'миллиметра' => 'мм', 'миллиметров' => 'мм',
        'шт' => 'шт', 'pcs' => 'шт', 'pc' => 'шт', 'штука' => 'шт', 'штуки' => 'шт', 'штук' => 'шт',
        'вт' => 'Вт', 'w' => 'Вт', 'ватт' => 'Вт', 'ватта' => 'Вт',
        'квт' => 'кВт', 'kw' => 'кВт', 'киловатт' => 'кВт',
        'в' => 'В', 'v' => 'В', 'вольт' => 'В',
        'мач' => 'мА·ч', 'mah' => 'мА·ч',
        'гб' => 'ГБ', 'gb' => 'ГБ', 'мб' => 'МБ', 'mb' => 'МБ', 'тб' => 'ТБ', 'tb' => 'ТБ',
        'дюйм' => 'дюйм', 'дюйма' => 'дюйм', 'дюймов' => 'дюйм', '"' => 'дюйм', '″' => 'дюйм', 'inch' => 'дюйм',
        '%' => '%', 'процент' => '%', 'процента' => '%', 'процентов' => '%',
    ];
    /** Latin letters that look like Cyrillic ones (after lower-casing). */
    private const LOOK_ALIKE = [
        'a' => 'а', 'b' => 'в', 'c' => 'с', 'e' => 'е', 'h' => 'н', 'k' => 'к', 'm' => 'м', 'o' => 'о', 'p' => 'р',
        't' => 'т', 'x' => 'х', 'y' => 'у',
    ];

    // ------------------------------------------------------------------ properties

    private static function modules(): void
    {
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed.');
        }
    }

    private static function openIblock(int $iblockId): void
    {
        if ($iblockId <= 0 || !IblockService::isIblockAllowed($iblockId)) {
            BulkGuard::refuse('iblock_closed', "Access to infoblock #{$iblockId} is restricted.", ['iblock_id' => $iblockId]);
        }
    }

    /** Offers infoblock of a product catalogue, or 0. */
    public static function offersIblock(int $iblockId): int
    {
        if (!Loader::includeModule('catalog') || !class_exists('\\CCatalogSku')) {
            return 0;
        }
        $info = \CCatalogSku::GetInfoByProductIBlock($iblockId);

        return is_array($info) ? (int)$info['IBLOCK_ID'] : 0;
    }

    /** list | string | directory, or null when the property is not a filter value property. */
    private static function kind(array $prop): ?string
    {
        $type = (string)$prop['PROPERTY_TYPE'];
        $user = (string)$prop['USER_TYPE'];
        if ($type === 'L' && $user === '') {
            return 'list';
        }
        if ($type === 'S' && $user === '') {
            return 'string';
        }
        if ($type === 'S' && $user === 'directory' && (string)($prop['USER_TYPE_SETTINGS']['TABLE_NAME'] ?? '') !== '') {
            return 'directory';
        }

        return null;
    }

    private static function skipped(array $prop): ?string
    {
        $code = strtoupper((string)$prop['CODE']);
        if (HiddenService::isHidden((int)$prop['IBLOCK_ID'], (string)(int)$prop['ID'])) {
            return 'hidden_by_owner';
        }
        if ($prop['ACTIVE'] !== 'Y') {
            return 'inactive';
        }
        if (in_array($code, PropertyBulkService::SYSTEM_CODES, true) || in_array($code, array_map('strtoupper', self::SKIP_CODES), true)) {
            return 'service_property';
        }

        return self::kind($prop) === null ? 'not_a_value_property' : null;
    }

    /** @return array<int, array> properties of the infoblock, id => row */
    private static function properties(int $iblockId): array
    {
        $out = [];
        $res = CIBlockProperty::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], ['IBLOCK_ID' => $iblockId]);
        while ($prop = $res->Fetch()) {
            $out[(int)$prop['ID']] = $prop;
        }

        return $out;
    }

    /** One property of the infoblock by code or id, fit for cleaning, or a refusal. */
    private static function property(int $iblockId, string $code): array
    {
        $code = trim($code);
        $found = null;
        $available = [];
        foreach (self::properties($iblockId) as $id => $prop) {
            if (self::skipped($prop) === null && count($available) < 40) {
                $available[] = (string)$prop['CODE'];
            }
            if ($code !== '' && (strcasecmp((string)$prop['CODE'], $code) === 0 || (ctype_digit($code) && $id === (int)$code))) {
                $found = $prop;
            }
        }
        if (!$found) {
            BulkGuard::refuse('unknown_property', "Infoblock #{$iblockId} has no property '{$code}'.", ['property' => $code, 'available' => $available]);
        }
        $why = self::skipped($found);
        if ($why === 'hidden_by_owner') {
            HiddenService::assertVisible($iblockId, [(string)(int)$found['ID']]); // neither its values nor a change of them
        }
        if ($why !== null) {
            BulkGuard::refuse('not_a_filter_property', 'Only list, string and reference book properties are cleaned here.', [
                'property' => (string)$found['CODE'], 'why' => $why,
            ]);
        }

        return $found;
    }

    /** Ids of the properties that are in the smart filter of any section of the catalogue. */
    private static function smartFilterIds(array $propertyIds): array
    {
        if (!$propertyIds || !class_exists('\\Bitrix\\Iblock\\SectionPropertyTable')) {
            return [];
        }
        $ids = [];
        $res = \Bitrix\Iblock\SectionPropertyTable::getList([
            'select' => ['PROPERTY_ID'],
            'filter' => ['@PROPERTY_ID' => array_values($propertyIds), '=SMART_FILTER' => 'Y'],
        ]);
        while ($row = $res->fetch()) {
            $ids[(int)$row['PROPERTY_ID']] = true;
        }

        return $ids;
    }

    // ------------------------------------------------------------------ values

    /**
     * The values a property has, with how many products hold each.
     *
     * @return array{values: array<string, array>, complete: bool, scanned: int, total: int, table: ?array}
     */
    private static function inventory(int $iblockId, array $prop): array
    {
        $kind = self::kind($prop);
        $pid = (int)$prop['ID'];
        $total = (int)CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N'], []);
        $values = [];
        if ($kind === 'list') {
            $res = CIBlockPropertyEnum::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], ['PROPERTY_ID' => $pid]);
            while (($enum = $res->Fetch()) && count($values) < self::MAX_DISTINCT) {
                $values['e' . (int)$enum['ID']] = [
                    'ref' => (string)(int)$enum['ID'], 'id' => (int)$enum['ID'], 'value' => (string)$enum['VALUE'],
                    'xml_id' => (string)$enum['XML_ID'], 'sort' => (int)$enum['SORT'], 'def' => (string)$enum['DEF'], 'products' => 0,
                ];
            }
            // exact: grouped by the enum id, not by the text
            $res = CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N'], ['PROPERTY_' . $pid]);
            while ($row = $res->Fetch()) {
                $enumId = (int)($row['PROPERTY_' . $pid . '_ENUM_ID'] ?? 0);
                if ($enumId > 0 && isset($values['e' . $enumId])) {
                    $values['e' . $enumId]['products'] = (int)$row['CNT'];
                }
            }

            return ['values' => $values, 'complete' => true, 'scanned' => $total, 'total' => $total, 'table' => null];
        }

        // string and reference book: read the stored values product by product (the database compares
        // text without case and trailing spaces, so grouping in SQL would hide the very variants we look for)
        $scanned = 0;
        $after = 0;
        $complete = true;
        while (true) {
            $ids = [];
            $res = CIBlockElement::GetList(['ID' => 'ASC'], ['IBLOCK_ID' => $iblockId, '>ID' => $after, 'CHECK_PERMISSIONS' => 'N'], false, ['nTopCount' => self::BATCH], ['ID']);
            while ($row = $res->Fetch()) {
                $ids[] = (int)$row['ID'];
            }
            if (!$ids) {
                break;
            }
            foreach (self::storedValues($iblockId, $prop, $ids) as $stored) {
                foreach (array_unique($stored['values']) as $raw) {
                    $key = 'v' . $raw;
                    if (!isset($values[$key])) {
                        if (count($values) >= self::MAX_DISTINCT) {
                            $complete = false;
                            continue;
                        }
                        $values[$key] = ['ref' => $raw, 'value' => $raw, 'products' => 0];
                    }
                    $values[$key]['products']++;
                }
            }
            $scanned += count($ids);
            $after = max($ids);
            if ($scanned >= self::SCAN_LIMIT) {
                $complete = $scanned >= $total ? $complete : false;
                break;
            }
        }

        $table = null;
        if ($kind === 'directory') {
            $table = self::directory($prop);
            if ($table === null) {
                BulkGuard::refuse('directory_unavailable', 'The reference book of this property is not available.', ['property' => (string)$prop['CODE']]);
            }
            if (!$table['open']) {
                // a reference book closed to the assistant: its rows are not read, the values stay as the codes stored in products
                return ['values' => $values, 'complete' => $complete, 'scanned' => $scanned, 'total' => $total, 'table' => $table];
            }
            $names = self::directoryRows($table, array_map(static fn($v) => (string)$v['ref'], $values));
            foreach ($values as $key => $v) {
                if (isset($names[$v['ref']])) {
                    $values[$key]['value'] = $names[$v['ref']]['name'];
                    $values[$key]['id'] = $names[$v['ref']]['id'];
                } else {
                    $values[$key]['missing_row'] = true;
                }
            }
            if ($complete) {
                // rows nobody uses (only when this property is the only user of the reference book)
                foreach (self::directoryRows($table, null) as $xml => $row) {
                    if (!isset($values['v' . $xml]) && count($values) < self::MAX_DISTINCT) {
                        $values['v' . $xml] = ['ref' => (string)$xml, 'value' => $row['name'], 'id' => $row['id'], 'products' => 0];
                    }
                }
            }
        }

        return ['values' => $values, 'complete' => $complete, 'scanned' => $scanned, 'total' => $total, 'table' => $table];
    }

    /**
     * Stored values of one property of the given products, exactly as written.
     *
     * @param int[] $ids
     * @return array<int, array{values: string[], descriptions: string[]}>
     */
    private static function storedValues(int $iblockId, array $prop, array $ids): array
    {
        $out = [];
        if (!$ids) {
            return $out;
        }
        $kind = self::kind($prop);
        foreach (array_chunk($ids, self::BATCH) as $chunk) {
            $rows = array_fill_keys($chunk, []);
            CIBlockElement::GetPropertyValuesArray($rows, $iblockId, ['ID' => $chunk, 'CHECK_PERMISSIONS' => 'N'], ['ID' => [(int)$prop['ID']]]);
            foreach ($rows as $id => $props) {
                $p = $props ? reset($props) : null;
                $values = [];
                $descriptions = [];
                if (is_array($p)) {
                    $raw = $kind === 'list' ? ($p['VALUE_ENUM_ID'] ?? null) : ($p['~VALUE'] ?? $p['VALUE'] ?? null);
                    $desc = $p['~DESCRIPTION'] ?? $p['DESCRIPTION'] ?? null;
                    $raw = is_array($raw) ? array_values($raw) : ($raw === null || $raw === '' || $raw === false ? [] : [$raw]);
                    $desc = is_array($desc) ? array_values($desc) : [$desc];
                    foreach ($raw as $i => $v) {
                        if ($v === null || $v === false || (string)$v === '') {
                            continue;
                        }
                        $values[] = (string)$v;
                        $descriptions[] = (string)($desc[$i] ?? '');
                    }
                }
                $out[(int)$id] = ['values' => $values, 'descriptions' => $descriptions];
            }
        }

        return $out;
    }

    /** The highload block behind a directory property: ['id', 'class', 'name_field']. */
    private static function directory(array $prop): ?array
    {
        if (!Loader::includeModule('highloadblock')) {
            return null;
        }
        $tableName = (string)($prop['USER_TYPE_SETTINGS']['TABLE_NAME'] ?? '');
        $block = \Bitrix\Highloadblock\HighloadBlockTable::getList(['filter' => ['=TABLE_NAME' => $tableName]])->fetch();
        if (!$block) {
            return null;
        }
        $class = \Bitrix\Highloadblock\HighloadBlockTable::compileEntity($block)->getDataClass();
        $fields = $class::getEntity()->getFields();
        if (!isset($fields['UF_XML_ID'])) {
            return null;
        }

        return [
            'id' => (int)$block['ID'],
            'class' => $class,
            'table' => $tableName,
            'name_field' => isset($fields['UF_NAME']) ? 'UF_NAME' : 'UF_XML_ID',
            'open' => in_array((int)$block['ID'], HlblockService::allowedIds(), true),
        ];
    }

    /**
     * Rows of the reference book by UF_XML_ID (null: all rows up to the cap).
     *
     * @return array<string, array{id: int, name: string}>
     */
    private static function directoryRows(array $table, ?array $xmlIds): array
    {
        $class = $table['class'];
        $out = [];
        $chunks = $xmlIds === null ? [null] : array_chunk(array_values(array_unique($xmlIds)), 200);
        foreach ($chunks as $chunk) {
            if ($chunk === []) {
                continue;
            }
            $query = ['select' => ['ID', 'UF_XML_ID', $table['name_field']], 'order' => ['ID' => 'ASC']];
            if ($chunk !== null) {
                $query['filter'] = ['@UF_XML_ID' => $chunk];
            } else {
                $query['limit'] = self::MAX_DISTINCT;
            }
            $res = $class::getList($query);
            while ($row = $res->fetch()) {
                $out[(string)$row['UF_XML_ID']] = ['id' => (int)$row['ID'], 'name' => (string)$row[$table['name_field']]];
            }
        }

        return $out;
    }

    /** How many directory properties (in any infoblock) take values from this table. */
    private static function directoryUsers(string $table): int
    {
        $count = 0;
        $res = CIBlockProperty::GetList([], ['USER_TYPE' => 'directory']);
        while ($p = $res->Fetch()) {
            if ((string)($p['USER_TYPE_SETTINGS']['TABLE_NAME'] ?? '') === $table) {
                $count++;
            }
        }

        return $count;
    }

    // ------------------------------------------------------------------ what "the same" means

    private static function utf(string $text): string
    {
        return (string)CharsetService::toService($text);
    }

    /**
     * The comparison key of a value and the kinds of noise removed on the way.
     *
     * @return array{0: string, 1: string[]} key, flags
     */
    public static function normalize(string $raw): array
    {
        $flags = [];
        $text = self::utf($raw);
        $clean = trim((string)preg_replace('/[\s\x{00A0}\x{2007}\x{202F}]+/u', ' ', $text));
        if ($clean !== $text) {
            $flags[] = 'spaces';
        }
        $key = mb_strtolower($clean, 'UTF-8');
        $unquoted = trim((string)preg_replace('/^["\'«»„“”]+|["\'«»„“”]+$/u', '', $key));
        if ($unquoted !== $key && $unquoted !== '') {
            $flags[] = 'quotes';
            $key = $unquoted;
        }
        if (mb_strpos($key, 'ё') !== false) {
            $flags[] = 'yo';
            $key = str_replace('ё', 'е', $key);
        }
        // a word written with Latin letters inside a Cyrillic one: «Kрасный» with a Latin K
        $words = explode(' ', $key);
        foreach ($words as $i => $word) {
            if (preg_match('/\p{Cyrillic}/u', $word) && preg_match('/[a-z]/', $word)) {
                $mapped = strtr($word, self::LOOK_ALIKE);
                if ($mapped !== $word) {
                    $words[$i] = $mapped;
                    $flags[] = 'look_alike_letters';
                }
            }
        }
        $key = implode(' ', $words);
        // sizes: 10x20, 10х20 (Cyrillic), 10×20, 10 * 20
        $sized = (string)preg_replace('/(\d)\s*[xх×*]\s*(?=\d)/u', '$1x', $key);
        if ($sized !== $key) {
            $flags[] = 'look_alike_letters';
            $key = $sized;
        }
        // a number with a unit: «1 л», «1л», «1 литр», «1,0 л»
        if (preg_match('/^(\d+(?:[.,]\d+)?)\s*([\p{L}%"″]+(?:\.)?)$/u', $key, $m)) {
            $number = str_replace(',', '.', $m[1]);
            if (strpos($number, '.') !== false) {
                $number = rtrim(rtrim($number, '0'), '.');
            }
            $unitWord = rtrim($m[2], '.');
            $unit = self::UNITS[$unitWord] ?? null;
            if ($unit !== null) {
                $unitKey = mb_strtolower($unit, 'UTF-8');
                $unitKey = $number . ' ' . $unitKey;
                if ($unitKey !== $key) {
                    $flags[] = 'units';
                }
                $key = $unitKey;
            }
        }

        return [$key, array_values(array_unique($flags))];
    }

    /** The numbers in a key: values with different numbers are never the same value. */
    private static function numbers(string $key): string
    {
        preg_match_all('/\d+(?:[.,]\d+)?/u', $key, $m);

        return implode('|', array_map(static function ($n) {
            $n = str_replace(',', '.', $n);
            return strpos($n, '.') !== false ? rtrim(rtrim($n, '0'), '.') : ltrim($n, '0');
        }, $m[0]));
    }

    /** How clean a value looks: the one with the best score becomes the canonical one. */
    private static function cleanliness(array $v): int
    {
        $text = self::utf((string)$v['value']);
        $score = 0;
        if ($text === trim((string)preg_replace('/\s+/u', ' ', $text))) {
            $score += 8;
        }
        if (!preg_match('/\p{Cyrillic}/u', $text) || !preg_match('/[A-Za-z]/', $text)) {
            $score += 4;
        }
        if (substr($text, -1) !== '.') {
            $score += 2;
        }
        $letters = (string)preg_replace('/[^\p{L}]/u', '', $text);
        if (mb_strlen($letters, 'UTF-8') <= 3 || mb_strtoupper($letters, 'UTF-8') !== $letters) {
            $score += 1; // not SHOUTED
        }

        return $score;
    }

    /** Best value of a set: clean first, then the one most products use, then the list order. */
    private static function pickCanonical(array $members): string
    {
        uasort($members, static function ($a, $b) {
            return [self::cleanliness($b), $b['products'], $a['sort'] ?? 0, $a['id'] ?? 0]
                <=> [self::cleanliness($a), $a['products'], $b['sort'] ?? 0, $b['id'] ?? 0];
        });

        return (string)array_key_first($members);
    }

    private static function shown(array $v): array
    {
        $out = ['value' => (string)$v['value'], 'products' => (int)$v['products']];
        if (isset($v['id'])) {
            $out['id'] = (int)$v['id'];
        }
        if (!empty($v['missing_row'])) {
            $out['missing_row'] = true;
        }

        return $out;
    }

    /**
     * Groups of values that mean the same, found in the inventory.
     *
     * @param array<string, array> $values
     * @param array<string, string> $mapping user's own pairs: value => the value it means
     * @return array{groups: array[], suspicious: array[], unclear: array[]}
     */
    private static function detect(array $values, array $mapping): array
    {
        $buckets = [];
        $flags = [];
        $mapped = [];
        foreach ($values as $key => $v) {
            [$k, $f] = self::normalize((string)$v['value']);
            if ($k === '') {
                continue;
            }
            $flags[$key] = $f;
            $buckets[$k][$key] = $v;
        }
        // the user's own pairs: everything that reads like "from" joins what reads like "to"
        foreach ($mapping as $from => $to) {
            [$kf] = self::normalize((string)$from);
            [$kt] = self::normalize((string)$to);
            if ($kf === '' || $kt === '' || $kf === $kt || !isset($buckets[$kf]) || !isset($buckets[$kt])) {
                continue;
            }
            foreach ($buckets[$kf] as $key => $v) {
                $mapped[$key] = self::numbers($kf) !== self::numbers($kt) ? 'different_numbers' : 'mapping';
                $buckets[$kt][$key] = $v;
            }
            unset($buckets[$kf]);
        }
        // a cut word: «красн.» goes to «красный» when that is the only word it can be
        $unclear = [];
        foreach (array_keys($buckets) as $k) {
            if (substr($k, -1) !== '.' || !isset($buckets[$k])) {
                continue;
            }
            $stem = rtrim($k, '.');
            if (mb_strlen($stem, 'UTF-8') < 3 || preg_match('/\d/', $stem)) {
                continue;
            }
            $candidates = [];
            foreach (array_keys($buckets) as $other) {
                if ($other !== $k && substr($other, -1) !== '.' && mb_strlen($other, 'UTF-8') > mb_strlen($stem, 'UTF-8') && strpos($other, $stem) === 0) {
                    $candidates[] = $other;
                }
            }
            if (count($candidates) === 1) {
                foreach ($buckets[$k] as $key => $v) {
                    $mapped[$key] = 'abbreviation';
                    $buckets[$candidates[0]][$key] = $v;
                }
                unset($buckets[$k]);
            } elseif (count($candidates) > 1) {
                foreach ($buckets[$k] as $v) {
                    $unclear[] = self::shown($v) + ['could_be' => array_map(static function ($c) use ($buckets) {
                        $first = reset($buckets[$c]);
                        return (string)$first['value'];
                    }, array_slice($candidates, 0, 5))];
                }
            }
        }

        $groups = [];
        $suspicious = [];
        foreach ($buckets as $k => $members) {
            if (count($members) < 2) {
                continue;
            }
            $plain = array_diff_key($members, $mapped);
            $canonicalKey = self::pickCanonical($plain ?: $members);
            $canonical = $members[$canonicalKey];
            $safe = [];
            $risky = [];
            foreach ($members as $key => $v) {
                if ($key === $canonicalKey) {
                    continue;
                }
                if (isset($mapped[$key]) && $mapped[$key] !== 'mapping') {
                    $risky[$mapped[$key]][$key] = $v;
                } else {
                    $safe[$key] = $v;
                }
            }
            if ($safe) {
                $reasons = [];
                $cased = [];
                foreach ([$canonicalKey => $canonical] + $safe as $key => $v) {
                    $reasons = array_merge($reasons, $flags[$key] ?? []);
                    if (isset($mapped[$key])) {
                        $reasons[] = 'mapping';
                    }
                    $cased[trim((string)preg_replace('/\s+/u', ' ', self::utf((string)$v['value'])))] = true;
                }
                if (count($cased) > 1 && count(array_unique(array_map(static fn($c) => mb_strtolower($c, 'UTF-8'), array_keys($cased)))) < count($cased)) {
                    $reasons[] = 'case';
                }
                $groups[] = self::group($canonical, $safe, array_values(array_unique($reasons)), []);
            }
            foreach ($risky as $why => $set) {
                $suspicious[] = self::group($canonical, $set, [$why], [$why]);
            }
        }
        $byProducts = static fn($a, $b) => $b['products_to_move'] <=> $a['products_to_move'];
        usort($groups, $byProducts);
        usort($suspicious, $byProducts);

        return ['groups' => $groups, 'suspicious' => $suspicious, 'unclear' => $unclear];
    }

    private static function group(array $canonical, array $members, array $reasons, array $warnings): array
    {
        $group = [
            'canonical' => self::shown($canonical),
            'merge' => array_values(array_map([self::class, 'shown'], $members)),
            'products_to_move' => array_sum(array_map(static fn($v) => (int)$v['products'], $members)),
            'reasons' => $reasons,
            // internal: what the merge works with
            '_canonical' => $canonical,
            '_members' => $members,
        ];
        if ($warnings) {
            $group['warnings'] = $warnings;
        }

        return $group;
    }

    private static function publicGroup(array $group): array
    {
        unset($group['_canonical'], $group['_members']);

        return $group;
    }

    /** True when the values look like those of an exchange with 1C (GUIDs): it may bring the old values back. */
    private static function fromExchange(int $iblockId, array $prop, array $values): bool
    {
        $guid = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i';
        if (preg_match($guid, (string)$prop['XML_ID'])) {
            return true;
        }
        foreach ($values as $v) {
            if (isset($v['xml_id']) && preg_match($guid, (string)$v['xml_id'])) {
                return true;
            }
        }
        foreach (self::properties($iblockId) as $p) {
            if (in_array(strtoupper((string)$p['CODE']), ['CML2_TRAITS', 'CML2_ATTRIBUTES', 'CML2_BASE_UNIT'], true)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> */
    private static function mapping($raw): array
    {
        if ($raw === null || $raw === []) {
            return [];
        }
        if (!is_array($raw) || count($raw) > self::MAX_MAPPING) {
            BulkGuard::refuse('bad_mapping', 'The mapping must be pairs "value" => "the value it means".', ['cap' => self::MAX_MAPPING]);
        }
        $out = [];
        foreach ($raw as $from => $to) {
            if (is_array($to) || is_object($to) || trim((string)$from) === '' || trim((string)$to) === '' || strlen((string)$from) > self::MAX_VALUE_LENGTH || strlen((string)$to) > self::MAX_VALUE_LENGTH) {
                BulkGuard::refuse('bad_mapping', 'The mapping must be pairs "value" => "the value it means".', ['cap' => self::MAX_MAPPING]);
            }
            $out[(string)$from] = (string)$to;
        }

        return $out;
    }

    // ------------------------------------------------------------------ audit

    /**
     * Groups of look-alike values per property, products per value, unused list values.
     *
     * Params: iblock_id, property (optional code), include_offers (default true), mapping (optional).
     */
    public static function audit(array $params): array
    {
        self::modules();
        $iblockId = (int)($params['iblock_id'] ?? 0);
        self::openIblock($iblockId);
        $mapping = self::mapping($params['mapping'] ?? null);
        $code = trim((string)($params['property'] ?? ''));

        $targets = [];
        $skipped = [];
        $notes = [];
        $hidden = 0;
        $offers = ($params['include_offers'] ?? true) !== false ? self::offersIblock($iblockId) : 0;
        if ($offers > 0 && !IblockService::isIblockAllowed($offers)) {
            $notes[] = 'offers_closed';
            $offers = 0;
        }
        if ($code !== '') {
            $found = null;
            foreach (array_filter([$iblockId, $offers]) as $ib) {
                foreach (self::properties($ib) as $id => $prop) {
                    if (strcasecmp((string)$prop['CODE'], $code) === 0 || (ctype_digit($code) && $id === (int)$code)) {
                        $found = [$ib, $prop];
                        break 2;
                    }
                }
            }
            if (!$found) {
                self::property($iblockId, $code); // refuses with the list of codes
            }
            self::property($found[0], (string)$found[1]['ID']); // refuses when it cannot be cleaned
            $targets[] = $found;
        } else {
            foreach (array_filter([$iblockId, $offers]) as $ib) {
                $props = self::properties($ib);
                $inFilter = self::smartFilterIds(array_keys($props));
                foreach ($props as $id => $prop) {
                    $why = self::skipped($prop);
                    if ($why === 'hidden_by_owner') {
                        $hidden++;
                        continue;
                    }
                    if ($why === null && self::kind($prop) === 'string' && !isset($inFilter[$id])) {
                        $why = 'string_not_in_filter';
                    }
                    if ($why === null) {
                        $targets[] = [$ib, $prop];
                    } elseif ($why === 'string_not_in_filter') {
                        $skipped[] = ['iblock_id' => $ib, 'code' => (string)$prop['CODE'], 'name' => (string)$prop['NAME'], 'why' => $why];
                    }
                }
            }
        }
        $leftOutProps = max(0, count($targets) - self::MAX_PROPERTIES);
        $targets = array_slice($targets, 0, self::MAX_PROPERTIES);

        $properties = [];
        $complete = true;
        $totals = ['groups' => 0, 'suspicious' => 0, 'products_to_move' => 0, 'unused_values' => 0];
        foreach ($targets as [$ib, $prop]) {
            $inv = self::inventory($ib, $prop);
            $found = self::detect($inv['values'], $mapping);
            $kind = (string)self::kind($prop);
            $unused = [];
            if ($inv['complete'] && ($kind === 'list' || ($kind === 'directory' && self::directoryUsers((string)$inv['table']['table']) === 1))) {
                foreach ($inv['values'] as $v) {
                    if ((int)$v['products'] === 0) {
                        $unused[] = ['value' => (string)$v['value']] + (isset($v['id']) ? ['id' => (int)$v['id']] : []);
                    }
                }
            }
            $withValue = 0;
            foreach ($inv['values'] as $v) {
                $withValue += (int)$v['products'];
            }
            $row = [
                'iblock_id' => $ib,
                'offers' => $ib !== $iblockId,
                'code' => (string)$prop['CODE'],
                'name' => (string)$prop['NAME'],
                'kind' => $kind,
                'multiple' => $prop['MULTIPLE'] === 'Y',
                'values_total' => count($inv['values']),
                'value_uses' => $withValue,
                'groups' => array_map([self::class, 'publicGroup'], array_slice($found['groups'], 0, self::MAX_GROUPS)),
                'suspicious' => array_map([self::class, 'publicGroup'], array_slice($found['suspicious'], 0, self::MAX_GROUPS)),
                'unclear' => array_slice($found['unclear'], 0, self::MAX_GROUPS),
                'unused' => array_slice($unused, 0, self::MAX_GROUPS),
                'unused_total' => count($unused),
                'scan_complete' => $inv['complete'],
                'products_scanned' => $inv['scanned'],
                'products_total' => $inv['total'],
            ];
            $row['groups_left_out'] = max(0, count($found['groups']) - self::MAX_GROUPS);
            if ($kind === 'directory') {
                $row['reference_book'] = ['hlblock_id' => (int)$inv['table']['id'], 'open' => (bool)$inv['table']['open']];
            }
            if (($found['groups'] || $found['suspicious']) && self::fromExchange($ib, $prop, $inv['values'])) {
                $row['exchange_warning'] = true;
            }
            $complete = $complete && $inv['complete'];
            $totals['groups'] += count($found['groups']);
            $totals['suspicious'] += count($found['suspicious']);
            $totals['unused_values'] += count($unused);
            foreach ($found['groups'] as $g) {
                $totals['products_to_move'] += $g['products_to_move'];
            }
            $properties[] = $row;
        }
        // properties with something to do first
        usort($properties, static fn($a, $b) => [count($b['groups']) + count($b['suspicious']), $b['unused_total']] <=> [count($a['groups']) + count($a['suspicious']), $a['unused_total']]);

        return [
            'iblock_id' => $iblockId,
            'offers_iblock_id' => $offers ?: null,
            'properties_checked' => count($properties),
            'properties_left_out' => $leftOutProps,
            'totals' => $totals,
            'properties' => $properties,
            'not_checked' => $skipped,
            'notes' => $notes,
            'scan_complete' => $complete && $leftOutProps === 0,
        ] + ($hidden > 0 ? ['hidden_by_owner' => HiddenService::marker($hidden)] : []);
    }

    // ------------------------------------------------------------------ merge

    /**
     * Explicit groups of the caller resolved against the inventory.
     *
     * @return array{0: array[], 1: array[]} groups, cannot_change
     */
    private static function explicitGroups(array $raw, array $values, string $kind): array
    {
        if (count($raw) > self::MAX_GROUPS) {
            BulkGuard::refuse('too_many_groups', 'Too many groups in one call.', ['cap' => self::MAX_GROUPS]);
        }
        $find = static function (string $text) use ($values): array {
            $exact = array_filter($values, static fn($v) => (string)$v['value'] === $text);
            if ($exact) {
                return $exact;
            }
            $trim = array_filter($values, static fn($v) => trim((string)$v['value']) === trim($text));

            return count($trim) === 1 ? $trim : [];
        };
        $groups = [];
        $cannot = [];
        $used = [];
        foreach ($raw as $g) {
            if (!is_array($g) || !isset($g['canonical']) || !is_array($g['values'] ?? null) || !$g['values']) {
                BulkGuard::refuse('bad_group', 'A group is {canonical: value, values: [values to merge into it]}.');
            }
            $canonicalText = (string)$g['canonical'];
            if (trim($canonicalText) === '' || strlen($canonicalText) > self::MAX_VALUE_LENGTH) {
                BulkGuard::refuse('bad_group', 'A group is {canonical: value, values: [values to merge into it]}.');
            }
            $target = $find($canonicalText);
            if (count($target) > 1) {
                // the same text twice in a list or a reference book: take the one more products use
                uasort($target, static fn($a, $b) => $b['products'] <=> $a['products']);
                $target = array_slice($target, 0, 1, true);
            }
            if (!$target) {
                if ($kind !== 'string') {
                    $cannot[] = ['value' => $canonicalText, 'reason' => 'unknown_canonical'];
                    continue;
                }
                // a value no product has yet: plain text, nothing a template could run
                if (preg_match('~[<>\x00-\x08\x0B\x0C\x0E-\x1F\x7F]~', $canonicalText)) {
                    BulkGuard::refuse('bad_group', 'A new value is plain text: no tags, angle brackets or control characters. Nothing was changed.', ['value' => $canonicalText]);
                }
                ActiveContent::assertNoneAdded('', $canonicalText, 'canonical');
                $canonical = ['ref' => $canonicalText, 'value' => $canonicalText, 'products' => 0];
                $canonicalKey = 'v' . $canonicalText;
            } else {
                $canonicalKey = (string)array_key_first($target);
                $canonical = $target[$canonicalKey];
            }
            [$ck] = self::normalize($canonicalText);
            $members = [];
            $risky = [];
            foreach ($g['values'] as $text) {
                if (is_array($text) || is_object($text)) {
                    BulkGuard::refuse('bad_group', 'A group is {canonical: value, values: [values to merge into it]}.');
                }
                $text = (string)$text;
                $hits = $find($text);
                if (!$hits) {
                    $cannot[] = ['value' => $text, 'reason' => 'unknown_value'];
                    continue;
                }
                foreach ($hits as $key => $v) {
                    if ($key === $canonicalKey || isset($used[$key])) {
                        continue;
                    }
                    $used[$key] = true;
                    [$mk] = self::normalize((string)$v['value']);
                    if (self::numbers($mk) !== self::numbers($ck)) {
                        $risky[$key] = $v;
                    } else {
                        $members[$key] = $v;
                    }
                }
            }
            if ($members) {
                $groups[] = self::group($canonical, $members, ['explicit'], []);
            }
            if ($risky) {
                $groups[] = self::group($canonical, $risky, ['explicit'], ['different_numbers']);
            }
        }

        return [$groups, $cannot];
    }

    /**
     * Preview or apply merging of value groups of one property.
     *
     * Params: iblock_id, property, groups (optional [{canonical, values[]}]; without it all groups found
     * automatically), mapping, delete_empty (default true), delete_unused (list only, default false),
     * include_suspicious, dry_run, expected_plan.
     */
    public static function merge(array $params): array
    {
        self::modules();
        $iblockId = (int)($params['iblock_id'] ?? 0);
        self::openIblock($iblockId);
        $prop = self::property($iblockId, (string)($params['property'] ?? ''));
        $kind = (string)self::kind($prop);
        $pid = (int)$prop['ID'];
        $multiple = $prop['MULTIPLE'] === 'Y';
        $dryRun = ($params['dry_run'] ?? true) !== false;
        $includeSuspicious = !empty($params['include_suspicious']);
        $deleteEmpty = ($params['delete_empty'] ?? true) !== false;
        $deleteUnused = !empty($params['delete_unused']);
        if ($deleteUnused && $kind !== 'list') {
            BulkGuard::refuse('unused_list_only', 'Unused values are deleted here for list properties only.', ['property' => (string)$prop['CODE']]);
        }
        $schema = self::schemaAllowed();
        if ($deleteUnused && !$schema) {
            BulkGuard::refuse('values_need_schema', 'Deleting list values changes the structure of the infoblock: it needs the switch "Structure of infoblocks" in the settings of the yurich.bxmcp module.', ['property' => (string)$prop['CODE']]);
        }

        $inv = self::inventory($iblockId, $prop);
        if (!$inv['complete']) {
            BulkGuard::refuse('scan_incomplete', 'The property has too many values or products to merge safely in one pass.', [
                'property' => (string)$prop['CODE'], 'scanned' => $inv['scanned'], 'total' => $inv['total'],
            ]);
        }
        $cannot = [];
        if (!empty($params['groups']) && is_array($params['groups'])) {
            [$groups, $cannot] = self::explicitGroups(array_values($params['groups']), $inv['values'], $kind);
        } else {
            $found = self::detect($inv['values'], self::mapping($params['mapping'] ?? null));
            $groups = array_merge($found['groups'], $found['suspicious']);
        }
        $table = $inv['table'];
        $canDeleteRows = $kind === 'directory' && $table && $table['open'];

        // products that hold a value of each group, with their exact stored values
        $lists = ['to_change' => [], 'unchanged' => [], 'cannot_change' => $cannot, 'suspicious' => []];
        $budget = self::MERGE_LIMIT;
        $leftOutGroups = 0;
        $later = [];
        $planned = [];
        foreach ($groups as $group) {
            $isRisky = !empty($group['warnings']);
            $applies = !$isRisky || $includeSuspicious;
            $refs = array_map(static fn($v) => (string)$v['ref'], $group['_members']);
            $target = (string)$group['_canonical']['ref'];
            $ids = self::holders($iblockId, $pid, $refs);
            $stored = self::storedValues($iblockId, $prop, $ids);
            $changes = [];
            foreach ($stored as $id => $s) {
                $new = [];
                $desc = [];
                foreach ($s['values'] as $i => $v) {
                    $nv = in_array($v, $refs, true) ? $target : $v;
                    if (in_array($nv, $new, true)) {
                        continue; // «Красный» and «красный» on one product become one value
                    }
                    $new[] = $nv;
                    $desc[] = $s['descriptions'][$i] ?? '';
                }
                if ($new !== $s['values']) {
                    $changes[$id] = ['old' => $s, 'new' => ['values' => $new, 'descriptions' => $desc]];
                }
            }
            $item = self::publicGroup($group);
            $item['products'] = count($changes);
            if ($applies && $changes && $budget <= 0) {
                // nothing of this group fits this call: it waits for the next one, untouched
                $leftOutGroups++;
                $later[] = $item;
                continue;
            }
            if ($applies && count($changes) > $budget) {
                // the group does not fit this call: move part of the products, delete nothing yet
                $changes = array_slice($changes, 0, max(0, $budget), true);
                $item['products_now'] = count($changes);
                $item['products_later'] = $item['products'] - count($changes);
                $leftOutGroups++;
                $complete = false;
            } else {
                $complete = true;
            }
            $delete = [];
            if ($complete && $deleteEmpty && (($kind === 'list' && $schema) || $canDeleteRows)) {
                foreach ($group['_members'] as $v) {
                    if (isset($v['id'])) {
                        $delete[] = ['id' => (int)$v['id'], 'value' => (string)$v['value'], 'ref' => (string)$v['ref']];
                    }
                }
            }
            $item['will_delete'] = array_map(static fn($d) => ['id' => $d['id'], 'value' => $d['value']], $delete);
            if ($kind === 'directory' && $deleteEmpty && !$canDeleteRows) {
                $item['rows_kept'] = 'reference_book_closed';
            }
            if ($kind === 'list' && $deleteEmpty && !$schema) {
                $item['values_kept'] = 'schema_closed';
            }
            if (!$changes && !$delete) {
                $lists['unchanged'][] = $item;
                continue;
            }
            if ($applies) {
                $budget -= count($changes);
            }
            $planned[] = ['item' => $item, 'changes' => $changes, 'delete' => $delete, 'target' => $target, 'refs' => $refs, 'risky' => $isRisky];
            $lists[$isRisky ? 'suspicious' : 'to_change'][] = $item;
        }
        if ($deleteUnused) {
            $unused = [];
            $inGroups = [];
            foreach ($planned as $p) {
                foreach ($p['delete'] as $d) {
                    $inGroups[$d['id']] = true;
                }
            }
            foreach ($inv['values'] as $v) {
                if ((int)$v['products'] === 0 && isset($v['id']) && !isset($inGroups[(int)$v['id']])) {
                    $unused[] = ['id' => (int)$v['id'], 'value' => (string)$v['value'], 'ref' => (string)$v['ref']];
                }
            }
            if ($unused) {
                $item = ['unused' => true, 'merge' => [], 'products' => 0, 'will_delete' => array_map(static fn($d) => ['id' => $d['id'], 'value' => $d['value']], $unused)];
                $planned[] = ['item' => $item, 'changes' => [], 'delete' => $unused, 'target' => '', 'refs' => [], 'risky' => false];
                $lists['to_change'][] = $item;
            }
        }

        $apply = array_values(array_filter($planned, static fn($p) => !$p['risky'] || $includeSuspicious));
        $plan = BulkGuard::planHash([$pid, $kind, array_map(static function ($p) {
            return [$p['target'], $p['refs'], array_map(static fn($c) => [$c['old']['values'], $c['new']['values']], $p['changes']), array_column($p['delete'], 'id')];
        }, $apply)]);

        $response = BulkGuard::response($dryRun, $lists, $apply, $includeSuspicious, count($groups) + count($cannot), $leftOutGroups);
        $productsTotal = 0;
        $deleteTotal = 0;
        foreach ($apply as $p) {
            $productsTotal += count($p['changes']);
            $deleteTotal += count($p['delete']);
        }
        $response += [
            'iblock_id' => $iblockId,
            'property' => ['code' => (string)$prop['CODE'], 'name' => (string)$prop['NAME'], 'kind' => $kind, 'multiple' => $multiple],
            'products_to_change' => $productsTotal,
            'values_to_delete' => $deleteTotal,
            'delete_empty' => $deleteEmpty,
            'left_out_groups' => $later,
        ];
        if ($kind === 'list' && $deleteEmpty && !$schema) {
            $response['values_note'] = 'The emptied list values stay in the list: deleting them needs the switch "Structure of infoblocks" in the settings of the yurich.bxmcp module. Products move all the same.';
        }
        $response += [
            'plan_hash' => $plan,
        ];
        if ($kind === 'directory') {
            $response['reference_book'] = ['hlblock_id' => (int)$table['id'], 'open' => (bool)$table['open']];
        }
        if (self::fromExchange($iblockId, $prop, $inv['values'])) {
            $response['exchange_warning'] = true;
        }
        if ($dryRun) {
            return $response;
        }

        BulkGuard::checkPlan(isset($params['expected_plan']) ? (string)$params['expected_plan'] : null, $plan);

        $restoreItems = [];
        $failed = [];
        $applied = 0;
        foreach ($apply as $p) {
            foreach ($p['changes'] as $id => $c) {
                try {
                    self::write($iblockId, $id, $prop, $c['new']['values'], $c['new']['descriptions']);
                    $restoreItems[] = ['id' => $id, 'value' => $c['old']['values'], 'description' => $c['old']['descriptions']];
                    $applied++;
                } catch (\Throwable $e) {
                    $failed[] = ['id' => $id, 'error' => SecurityService::publicError($e)];
                }
            }
        }
        // values are deleted only when no product holds them any more
        $deletedEnums = [];
        $hlSteps = [];
        $kept = [];
        foreach ($apply as $p) {
            foreach ($p['delete'] as $d) {
                if (self::holders($iblockId, $pid, [$d['ref']], 1)) {
                    $kept[] = ['id' => $d['id'], 'value' => $d['value'], 'reason' => 'still_used'];
                    continue;
                }
                if ($kind === 'list') {
                    $enum = CIBlockPropertyEnum::GetList([], ['ID' => $d['id']])->Fetch();
                    if (is_array($enum) && (int)$enum['PROPERTY_ID'] === $pid && CIBlockPropertyEnum::Delete($d['id'])) {
                        $deletedEnums[] = [
                            'id' => (int)$enum['ID'], 'value' => (string)$enum['VALUE'], 'xml_id' => (string)$enum['XML_ID'],
                            'sort' => (int)$enum['SORT'], 'def' => (string)$enum['DEF'],
                        ];
                    }
                } elseif ($canDeleteRows) {
                    if (self::usedElsewhere((string)$table['table'], $pid, $d['ref'])) {
                        $kept[] = ['id' => $d['id'], 'value' => $d['value'], 'reason' => 'used_by_other_property'];
                        continue;
                    }
                    try {
                        $done = HlblockService::deleteRow(['hlblock_id' => (int)$table['id'], 'row_id' => $d['id'], 'dry_run' => false]);
                        foreach ($done['undo']['steps'] ?? [] as $step) {
                            $hlSteps[] = $step;
                        }
                    } catch (\Throwable $e) {
                        $kept[] = ['id' => $d['id'], 'value' => $d['value'], 'reason' => 'delete_failed'];
                    }
                }
            }
        }
        if ($applied || $deletedEnums || $hlSteps) {
            self::clearCache($iblockId);
            $steps = $hlSteps;
            $steps[] = ['action' => 'restore_property_merge', 'params' => [
                'iblock_id' => $iblockId, 'property_id' => $pid, 'enums' => $deletedEnums, 'items' => $restoreItems,
                'tag' => UndoService::tag('restore_property_merge', self::restoreDigest($iblockId, $pid, $deletedEnums, $restoreItems)),
            ]];
            $targets = array_map(static fn($i) => 'element:' . $i['id'], $restoreItems);
            $targets[] = 'property:' . $pid;
            $response['undo'] = UndoService::make($steps, $targets, $hlSteps ? ['reference book rows come back under new ids'] : []);
        }
        $response['applied'] = $applied;
        $response['deleted_values'] = count($deletedEnums) + count($hlSteps);
        $response['kept_values'] = $kept;
        $response['failed'] = $failed;
        $response['message'] = "Property {$prop['CODE']}: {$applied} product(s) moved, " . $response['deleted_values'] . ' value(s) deleted.';

        return $response;
    }

    /**
     * Ids of the products holding any of the values (enum ids, xml ids or texts).
     *
     * @param string[] $refs
     * @return int[]
     */
    private static function holders(int $iblockId, int $pid, array $refs, int $limit = 0): array
    {
        $refs = array_values(array_unique(array_filter($refs, static fn($r) => $r !== '')));
        if (!$refs) {
            return [];
        }
        $ids = [];
        foreach (array_chunk($refs, 100) as $chunk) {
            // the database matches text without case and trailing spaces: a superset, sorted out by the exact values later
            $res = CIBlockElement::GetList(['ID' => 'ASC'], ['IBLOCK_ID' => $iblockId, '=PROPERTY_' . $pid => $chunk, 'CHECK_PERMISSIONS' => 'N'], false, $limit > 0 ? ['nTopCount' => $limit] : false, ['ID']);
            while ($row = $res->Fetch()) {
                $ids[(int)$row['ID']] = true;
            }
        }
        $ids = array_keys($ids);
        sort($ids);

        return $ids;
    }

    /** True when another directory property still uses this reference book row. */
    private static function usedElsewhere(string $table, int $pid, string $xmlId): bool
    {
        $res = CIBlockProperty::GetList([], ['USER_TYPE' => 'directory']);
        while ($p = $res->Fetch()) {
            if ((int)$p['ID'] === $pid || (string)($p['USER_TYPE_SETTINGS']['TABLE_NAME'] ?? '') !== $table) {
                continue;
            }
            if (self::holders((int)$p['IBLOCK_ID'], (int)$p['ID'], [$xmlId], 1)) {
                return true;
            }
        }

        return false;
    }

    /** @param string[] $values @param string[] $descriptions */
    private static function write(int $iblockId, int $elementId, array $prop, array $values, array $descriptions): void
    {
        if (!$values) {
            $value = false;
        } elseif ($prop['WITH_DESCRIPTION'] === 'Y') {
            $pairs = [];
            foreach ($values as $i => $v) {
                $pairs[] = ['VALUE' => $v, 'DESCRIPTION' => (string)($descriptions[$i] ?? '')];
            }
            $value = $prop['MULTIPLE'] === 'Y' ? $pairs : $pairs[0];
        } else {
            $value = $prop['MULTIPLE'] === 'Y' ? array_values($values) : $values[0];
        }
        CIBlockElement::SetPropertyValuesEx($elementId, $iblockId, [(int)$prop['ID'] => $value]);
        if (class_exists('\\Bitrix\\Iblock\\PropertyIndex\\Manager')) {
            \Bitrix\Iblock\PropertyIndex\Manager::updateElementIndex($iblockId, $elementId);
        }
    }

    private static function clearCache(int $iblockId): void
    {
        ElementService::clearIblockTaggedCache($iblockId);
        if (Loader::includeModule('catalog') && class_exists('\\CCatalogSku')) {
            $info = \CCatalogSku::GetInfoByOfferIBlock($iblockId);
            if (is_array($info) && (int)$info['PRODUCT_IBLOCK_ID'] > 0) {
                ElementService::clearIblockTaggedCache((int)$info['PRODUCT_IBLOCK_ID']);
            }
        }
        if (class_exists('\\CBitrixComponent')) {
            \CBitrixComponent::clearComponentCache('bitrix:catalog.smart.filter');
        }
    }

    // ------------------------------------------------------------------ undo

    private static function schemaAllowed(): bool
    {
        return Option::get('yurich.bxmcp', 'allow_schema', 'N') === 'Y';
    }

    /** What the tag of an undo step covers: everything it would write, in one canonical shape. */
    private static function restoreDigest(int $iblockId, int $pid, array $enums, array $items): array
    {
        $e = array_map(static fn($x) => is_array($x) ? [
            (int)($x['id'] ?? 0), (string)($x['value'] ?? ''), (string)($x['xml_id'] ?? ''), (int)($x['sort'] ?? 500), (string)($x['def'] ?? 'N'),
        ] : null, array_values($enums));
        $i = array_map(static fn($x) => is_array($x) ? [
            (int)($x['id'] ?? 0),
            array_map('strval', array_values((array)($x['value'] ?? []))),
            array_map('strval', array_values((array)($x['description'] ?? []))),
        ] : null, array_values($items));

        return [$iblockId, $pid, UndoService::digest([$e, $i])];
    }

    /**
     * Undo of a merge: the deleted list values come back (with their old ids when free), then every
     * product gets its old values.
     *
     * Params: iblock_id, property_id, enums [{id, value, xml_id, sort, def}], items [{id, value[], description[]}].
     */
    public static function restore(array $params): array
    {
        self::modules();
        $iblockId = (int)($params['iblock_id'] ?? 0);
        self::openIblock($iblockId);
        $prop = self::property($iblockId, (string)(int)($params['property_id'] ?? 0));
        $pid = (int)$prop['ID'];
        $enums = array_values((array)($params['enums'] ?? []));
        $items = array_values((array)($params['items'] ?? []));
        if (count($items) > self::MERGE_LIMIT * 2 || count($enums) > self::MAX_DISTINCT) {
            throw new SystemException('Too many items to restore in one call.');
        }
        // only the step a merge of this site wrote: list values and their ids come from nowhere else
        UndoService::assertTag('restore_property_merge', self::restoreDigest($iblockId, $pid, $enums, $items), $params['tag'] ?? null);

        $map = [];
        $recreated = 0;
        if ($enums && self::kind($prop) === 'list') {
            foreach ($enums as $e) {
                $oldId = (int)($e['id'] ?? 0);
                $value = (string)($e['value'] ?? '');
                if ($oldId <= 0 || trim($value) === '' || strlen($value) > self::MAX_VALUE_LENGTH) {
                    continue;
                }
                $xml = substr((string)($e['xml_id'] ?? ''), 0, 200);
                // not GetByID: it keeps a copy of values deleted earlier in the same request
                $same = CIBlockPropertyEnum::GetList([], ['ID' => $oldId])->Fetch();
                if (is_array($same)) {
                    if ((int)$same['PROPERTY_ID'] === $pid) {
                        $map[$oldId] = $oldId;
                    }
                    continue;
                }
                $byXml = $xml !== '' ? CIBlockPropertyEnum::GetList([], ['PROPERTY_ID' => $pid, 'XML_ID' => $xml])->Fetch() : false;
                if ($byXml) {
                    $map[$oldId] = (int)$byXml['ID'];
                    continue;
                }
                $fields = [
                    'PROPERTY_ID' => $pid, 'VALUE' => $value, 'XML_ID' => $xml !== '' ? $xml : md5(uniqid('', true)),
                    'SORT' => (int)($e['sort'] ?? 500), 'DEF' => ($e['def'] ?? 'N') === 'Y' ? 'Y' : 'N',
                ];
                $newId = 0;
                if (class_exists('\\Bitrix\\Iblock\\PropertyEnumerationTable')) {
                    try {
                        $added = \Bitrix\Iblock\PropertyEnumerationTable::add(['ID' => $oldId] + $fields);
                        if ($added->isSuccess()) {
                            $newId = $oldId;
                        }
                    } catch (\Throwable $ex) {
                        $newId = 0;
                    }
                }
                if ($newId === 0) {
                    $newId = (int)CIBlockPropertyEnum::Add($fields);
                }
                if ($newId > 0) {
                    $map[$oldId] = $newId;
                    $recreated++;
                }
            }
        }

        $ids = array_map(static fn($i) => (int)($i['id'] ?? 0), $items);
        $inside = IblockService::elementIdsInIblock($iblockId, $ids);
        $restored = 0;
        foreach ($items as $item) {
            $id = (int)($item['id'] ?? 0);
            if (!isset($inside[$id])) {
                continue;
            }
            $values = array_map('strval', array_values((array)($item['value'] ?? [])));
            if (self::kind($prop) === 'list') {
                $values = array_map(static fn($v) => (string)($map[(int)$v] ?? $v), $values);
            }
            self::write($iblockId, $id, $prop, $values, array_map('strval', array_values((array)($item['description'] ?? []))));
            $restored++;
        }
        self::clearCache($iblockId);

        return [
            'restored' => $restored,
            'values_recreated' => $recreated,
            'same_ids' => count(array_filter($map, static fn($new, $old) => $new === $old, ARRAY_FILTER_USE_BOTH)),
            'message' => "Property {$prop['CODE']} restored for {$restored} product(s), {$recreated} value(s) recreated.",
        ];
    }
}
