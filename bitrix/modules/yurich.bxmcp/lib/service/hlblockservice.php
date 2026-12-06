<?php
namespace Mcp\Gateway\Service;

use Bitrix\Highloadblock\HighloadBlockTable;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CFile;
use CUserFieldEnum;
use CUserTypeEntity;

/**
 * Reference books of the catalogue kept in highload blocks: brands, colours, sizes and the like.
 *
 * A highload block can hold anything, so nothing is open by default: the administrator ticks the
 * blocks the assistant may work with (option allowed_hlblocks), exactly as with infoblocks.
 * Inside an open block the assistant reads the rows, adds, changes and deletes them.
 * The structure of a block (its fields) is never changed here.
 *
 * Every change is a preview unless dry_run=false, and returns an undo block.
 */
class HlblockService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_PAGE = 50;
    private const MAX_TEXT = 5000;
    private const MAX_VALUES = 20;
    private const KINDS = [
        'string' => 'string', 'integer' => 'integer', 'double' => 'double', 'boolean' => 'boolean',
        'date' => 'date', 'datetime' => 'datetime', 'enumeration' => 'enum', 'file' => 'file',
    ];

    private static function isDryRun(array $params): bool
    {
        return !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
    }

    /** @return int[] the blocks the administrator opened */
    public static function allowedIds(): array
    {
        return array_values(array_unique(array_filter(array_map('intval', explode(',', (string)Option::get(self::MODULE_ID, 'allowed_hlblocks', ''))))));
    }

    private static function module(): void
    {
        if (!Loader::includeModule('highloadblock')) {
            throw new SystemException('The highload blocks module is not installed: there are no reference books on this site.');
        }
    }

    /** An open block by its id. */
    private static function block(array $params): array
    {
        self::module();
        $id = (int)($params['hlblock_id'] ?? 0);
        if ($id < 1 || !in_array($id, self::allowedIds(), true)) {
            throw new SystemException("Reference book #{$id} is not open for the assistant. The site administrator opens reference books in the settings of the yurich.bxmcp module.");
        }
        $block = HighloadBlockTable::getById($id)->fetch();
        if (!$block) {
            throw new SystemException("Reference book #{$id} not found.");
        }
        return $block;
    }

    /** @return class-string the ORM class of the rows */
    private static function dataClass(array $block): string
    {
        return HighloadBlockTable::compileEntity($block)->getDataClass();
    }

    /** @return array<string, array> field code => description */
    private static function fields(int $blockId): array
    {
        static $cache = [];
        if (isset($cache[$blockId])) {
            return $cache[$blockId];
        }
        $lang = defined('LANGUAGE_ID') ? LANGUAGE_ID : 'ru';
        $out = [];
        $res = CUserTypeEntity::GetList(['SORT' => 'ASC', 'ID' => 'ASC'], ['ENTITY_ID' => 'HLBLOCK_' . $blockId]);
        $enum = new CUserFieldEnum();
        while ($uf = $res->Fetch()) {
            $code = (string)$uf['FIELD_NAME'];
            $full = CUserTypeEntity::GetByID((int)$uf['ID']);
            $label = (string)($full['EDIT_FORM_LABEL'][$lang] ?? $full['EDIT_FORM_LABEL']['ru'] ?? '');
            $item = [
                'code' => $code,
                'label' => $label !== '' ? $label : $code,
                'kind' => self::KINDS[(string)$uf['USER_TYPE_ID']] ?? 'unsupported',
                'type' => (string)$uf['USER_TYPE_ID'],
                'required' => ($uf['MANDATORY'] ?? 'N') === 'Y',
                'multiple' => ($uf['MULTIPLE'] ?? 'N') === 'Y',
            ];
            if ($item['kind'] === 'enum') {
                $item['values'] = [];
                $er = $enum->GetList(['SORT' => 'ASC'], ['USER_FIELD_ID' => (int)$uf['ID']]);
                while ($e = $er->Fetch()) {
                    $item['values'][] = ['id' => (int)$e['ID'], 'value' => (string)$e['VALUE'], 'xml_id' => (string)$e['XML_ID']];
                }
            }
            $out[$code] = $item;
        }
        return $cache[$blockId] = $out;
    }

    private static function describeFields(array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            $row = [
                'code' => $f['code'],
                'label' => $f['label'],
                'type' => $f['kind'] === 'unsupported' ? $f['type'] : $f['kind'],
                'required' => $f['required'],
                'writable' => $f['kind'] !== 'unsupported',
            ];
            if ($f['multiple']) {
                $row['multiple'] = true;
            }
            if (!empty($f['values'])) {
                $row['values'] = $f['values'];
            }
            if ($f['kind'] === 'file') {
                $row['format'] = 'a public URL or a Base64 data URI; an empty value clears the file';
            } elseif ($f['kind'] === 'date') {
                $row['format'] = 'YYYY-MM-DD';
            } elseif ($f['kind'] === 'datetime') {
                $row['format'] = 'YYYY-MM-DD HH:MM';
            }
            $out[] = $row;
        }
        return $out;
    }

    /** A stored value in the form the assistant reads. @return mixed */
    private static function present(array $f, $value)
    {
        if ($f['multiple'] && is_array($value)) {
            return array_values(array_map(fn($v) => self::present(['multiple' => false] + $f, $v), $value));
        }
        if ($value === null || $value === '' || $value === false) {
            return $f['multiple'] ? [] : null;
        }
        if ($value instanceof \Bitrix\Main\Type\DateTime) {
            return $value->format('Y-m-d H:i');
        }
        if ($value instanceof \Bitrix\Main\Type\Date) {
            return $value->format('Y-m-d');
        }
        switch ($f['kind']) {
            case 'file':
                return (int)$value > 0 ? ['file_id' => (int)$value, 'url' => (string)CFile::GetPath((int)$value)] : null;
            case 'enum':
                foreach ($f['values'] ?? [] as $v) {
                    if ((string)$v['id'] === (string)$value) {
                        return $v['value'];
                    }
                }
                return (string)$value;
            case 'boolean':
                return (bool)$value;
            case 'integer':
                return (int)$value;
            case 'double':
                return (float)$value;
        }
        return is_scalar($value) ? (string)$value : null;
    }

    private static function presentRow(array $fields, array $row): array
    {
        $out = ['id' => (int)$row['ID']];
        foreach ($fields as $code => $f) {
            if ($f['kind'] !== 'unsupported' && array_key_exists($code, $row)) {
                $out[$code] = self::present($f, $row[$code]);
            }
        }
        return $out;
    }

    // ---------------------------------------------------------------- reading

    /** The reference books open for the assistant, with their fields. */
    public static function listHlblocks(): array
    {
        self::module();
        $ids = self::allowedIds();
        $out = [];
        if ($ids) {
            foreach (HighloadBlockTable::getList(['filter' => ['@ID' => $ids], 'order' => ['ID' => 'ASC']])->fetchAll() as $block) {
                $id = (int)$block['ID'];
                $used = [];
                $closed = 0;
                foreach (self::usedBy((string)$block['TABLE_NAME']) as $p) {
                    // properties of infoblocks the assistant has no access to are only counted
                    if (!IblockService::isIblockAllowed($p['IBLOCK_ID'])) {
                        $closed++;
                        continue;
                    }
                    $used[] = ['iblock_id' => $p['IBLOCK_ID'], 'property' => $p['CODE']];
                }
                $out[] = [
                    'hlblock_id' => $id,
                    'name' => (string)$block['NAME'],
                    'rows' => (int)self::dataClass($block)::getCount(),
                    'fields' => self::describeFields(self::fields($id)),
                    'used_by_properties' => $used,
                ] + ($closed ? ['used_in_closed_iblocks' => $closed] : []);
            }
        }

        return [
            'reference_books' => $out,
            'total' => count($out),
            'note' => $out ? null : 'No reference book is open for the assistant: the site administrator ticks them in the settings of the yurich.bxmcp module.',
        ];
    }

    public static function listRows(array $params): array
    {
        $block = self::block($params);
        $fields = self::fields((int)$block['ID']);
        $class = self::dataClass($block);
        $limit = max(1, min(self::MAX_PAGE, (int)($params['limit'] ?? 20)));
        $page = max(1, (int)($params['page'] ?? 1));

        $filter = [];
        $given = $params['filter'] ?? [];
        if ($given) {
            if (!is_array($given) || array_values($given) === $given) {
                throw new SystemException("'filter' must be an object {field: value}.");
            }
            foreach ($given as $code => $value) {
                $code = strtoupper(trim((string)$code));
                if ($code !== 'ID' && (!isset($fields[$code]) || !in_array($fields[$code]['kind'], ['string', 'integer', 'double', 'boolean'], true))) {
                    throw new SystemException("Rows cannot be filtered by '{$code}'. Use ID or a text, number or yes/no field of the reference book.");
                }
                if (!is_scalar($value)) {
                    throw new SystemException("Filter value of '{$code}' must be a single value.");
                }
                $filter['=' . $code] = is_bool($value) ? (int)$value : $value;
            }
        }
        $search = trim((string)($params['search'] ?? ''));
        if ($search !== '') {
            $or = ['LOGIC' => 'OR'];
            foreach ($fields as $code => $f) {
                if ($f['kind'] === 'string' && !$f['multiple']) {
                    $or['%' . $code] = $search;
                }
            }
            if (count($or) > 1) {
                $filter[] = $or;
            }
        }

        $total = (int)$class::getCount($filter);
        $rows = $class::getList([
            'filter' => $filter,
            'order' => isset($fields['UF_SORT']) ? ['UF_SORT' => 'ASC', 'ID' => 'ASC'] : ['ID' => 'ASC'],
            'limit' => $limit,
            'offset' => ($page - 1) * $limit,
        ])->fetchAll();

        return [
            'hlblock_id' => (int)$block['ID'],
            'name' => (string)$block['NAME'],
            'rows' => array_map(static fn($r) => self::presentRow($fields, $r), $rows),
            'total' => $total,
            'page' => $page,
            'pages' => max(1, (int)ceil($total / $limit)),
        ];
    }

    // --------------------------------------------------------------- checking

    /** One value: checked, in the form Bitrix stores. Files are left as their source until the change is applied. @return mixed */
    private static function one(array $f, $value)
    {
        $code = $f['code'];
        if ($value === null || $value === '') {
            return $f['kind'] === 'file' ? ['del' => 'Y'] : '';
        }
        if (is_array($value)) {
            throw new SystemException("'{$code}' takes one value here.");
        }
        switch ($f['kind']) {
            case 'string':
                if (is_bool($value)) {
                    throw new SystemException("'{$code}' must be text.");
                }
                $value = trim((string)$value);
                if (mb_strlen($value) > self::MAX_TEXT) {
                    throw new SystemException("'{$code}' is longer than " . self::MAX_TEXT . ' characters.');
                }
                if (str_contains($value, '<?') || preg_match('/<\s*script\b/i', $value) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
                    throw new SystemException("'{$code}': no code or scripts, text and plain HTML only.");
                }
                // a reference value is shown on the site (brands, colours): no handlers or script links either
                ActiveContent::assertNoneAdded('', $value, $code);
                return $value;
            case 'integer':
                if (is_bool($value) || !preg_match('/^-?\d{1,15}$/', trim((string)$value))) {
                    throw new SystemException("'{$code}' must be a whole number.");
                }
                return (int)$value;
            case 'double':
                if (is_bool($value) || !is_numeric($value)) {
                    throw new SystemException("'{$code}' must be a number.");
                }
                return (float)$value;
            case 'boolean':
                if (!is_bool($value) && !in_array($value, [0, 1, '0', '1'], true)) {
                    throw new SystemException("'{$code}' must be true or false.");
                }
                return in_array($value, [true, 1, '1'], true) ? 1 : 0;
            case 'date':
            case 'datetime':
                $v = trim((string)$value);
                if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?$/', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
                    throw new SystemException("'{$code}' must be a date like 2026-11-17" . ($f['kind'] === 'datetime' ? ' or 2026-11-17 18:00.' : '.'));
                }
                return $f['kind'] === 'date'
                    ? new \Bitrix\Main\Type\Date("{$m[1]}-{$m[2]}-{$m[3]}", 'Y-m-d')
                    : new \Bitrix\Main\Type\DateTime("{$m[1]}-{$m[2]}-{$m[3]} " . (isset($m[4]) ? "{$m[4]}:{$m[5]}" : '00:00') . ':00', 'Y-m-d H:i:s');
            case 'enum':
                $needle = trim((string)$value);
                foreach ($f['values'] ?? [] as $v) {
                    if ((string)$v['id'] === $needle || ($v['xml_id'] !== '' && $v['xml_id'] === $needle) || mb_strtolower($v['value']) === mb_strtolower($needle)) {
                        return $v['id'];
                    }
                }
                throw new SystemException("'{$code}': '{$needle}' is not one of the values: " . implode(', ', array_map(static fn($v) => "{$v['id']} ({$v['value']})", $f['values'] ?? [])) . '.');
            case 'file':
                $source = trim((string)$value);
                if (is_numeric($source) || !(str_starts_with($source, 'https://') || str_starts_with($source, 'http://') || str_starts_with($source, 'data:'))) {
                    throw new SystemException("'{$code}' is a public URL of a file or a Base64 data URI.");
                }
                return ['source' => $source];
        }
        throw new SystemException("Field '{$code}' of type '{$f['type']}' cannot be set through the assistant.");
    }

    /** @return array<string, mixed> code => stored value (files still as ['source' => ...] or ['del' => 'Y']) */
    private static function normalize(array $fields, $input): array
    {
        if (!is_array($input) || !$input || array_values($input) === $input) {
            throw new SystemException("'fields' must be an object like {\"UF_NAME\": \"Синий\"}; the codes are in bitrix_list_reference_books.");
        }
        $out = [];
        foreach ($input as $key => $value) {
            $code = strtoupper(trim((string)$key));
            if (!isset($fields[$code])) {
                throw new SystemException("Field '{$key}' is not in this reference book. Fields: " . implode(', ', array_keys($fields)) . '.');
            }
            $f = $fields[$code];
            if ($f['kind'] === 'unsupported') {
                throw new SystemException("Field '{$code}' (type {$f['type']}) cannot be set through the assistant.");
            }
            if ($f['multiple']) {
                $list = is_array($value) && array_values($value) === $value ? $value : ($value === null || $value === '' ? [] : [$value]);
                if (count($list) > self::MAX_VALUES) {
                    throw new SystemException("'{$code}': no more than " . self::MAX_VALUES . ' values.');
                }
                if ($f['kind'] === 'file') {
                    throw new SystemException("'{$code}' holds several files: it is filled in the administrative part.");
                }
                $out[$code] = array_values(array_filter(array_map(fn($v) => self::one($f, $v), $list), static fn($v) => $v !== ''));
            } else {
                $out[$code] = self::one($f, $value);
            }
        }
        return $out;
    }

    /** What a checked value will look like, for the preview. @return mixed */
    private static function show(array $f, $stored)
    {
        if ($f['kind'] === 'file') {
            return isset($stored['del']) ? null : 'a new file from ' . (str_starts_with($stored['source'], 'data:') ? 'the request' : mb_substr($stored['source'], 0, 200));
        }
        return self::present($f, $stored === '' ? null : $stored);
    }

    /** Download the files of a checked row; everything else passes through. */
    private static function withFiles(array $fields, array $values): array
    {
        foreach ($values as $code => $stored) {
            if ($fields[$code]['kind'] === 'file' && isset($stored['source'])) {
                $file = FileService::prepareFile($stored['source']);
                if (!is_array($file) || empty($file['tmp_name'])) {
                    throw new SystemException("The file for '{$code}' could not be read, nothing is changed.");
                }
                $file['MODULE_ID'] = 'highloadblock';
                $values[$code] = $file;
            }
        }
        return $values;
    }

    /** @return array<int, array{IBLOCK_ID: int, CODE: string}> the "directory" properties that take their values from this table */
    private static function usedBy(string $table): array
    {
        if (!Loader::includeModule('iblock')) {
            return [];
        }
        $out = [];
        $res = \CIBlockProperty::GetList([], ['USER_TYPE' => 'directory', 'ACTIVE' => 'Y']);
        while ($p = $res->Fetch()) {
            if ((string)($p['USER_TYPE_SETTINGS']['TABLE_NAME'] ?? '') === $table
                && !HiddenService::isHidden((int)$p['IBLOCK_ID'], (int)$p['ID'])) {
                $out[] = ['IBLOCK_ID' => (int)$p['IBLOCK_ID'], 'CODE' => (string)$p['CODE']];
            }
        }
        return $out;
    }

    /** How many elements use the row with this UF_XML_ID. */
    private static function usage(string $table, string $xmlId): int
    {
        if ($xmlId === '') {
            return 0;
        }
        $count = 0;
        foreach (self::usedBy($table) as $p) {
            $count += (int)\CIBlockElement::GetList([], ['IBLOCK_ID' => $p['IBLOCK_ID'], '=PROPERTY_' . $p['CODE'] => $xmlId, 'CHECK_PERMISSIONS' => 'N'], []);
        }
        return $count;
    }

    private static function assertXmlIdFree(string $class, string $xmlId, int $exceptId = 0): void
    {
        $filter = ['=UF_XML_ID' => $xmlId];
        if ($exceptId > 0) {
            $filter['!=ID'] = $exceptId;
        }
        if ($class::getList(['select' => ['ID'], 'filter' => $filter, 'limit' => 1])->fetch()) {
            throw new SystemException("UF_XML_ID '{$xmlId}' is already used by another row: the products find a row by this code, so it must be unique.");
        }
    }

    private static function errors($result): string
    {
        return implode('; ', array_map('strip_tags', $result->getErrorMessages()));
    }

    // --------------------------------------------------------------- changing

    public static function createRow(array $params): array
    {
        $block = self::block($params);
        $blockId = (int)$block['ID'];
        $fields = self::fields($blockId);
        $class = self::dataClass($block);
        $values = self::normalize($fields, $params['fields'] ?? null);

        // the code products link to: made from the name when not given
        if (isset($fields['UF_XML_ID']) && (string)($values['UF_XML_ID'] ?? '') === '') {
            $base = \CUtil::translit((string)($values['UF_NAME'] ?? ''), 'ru', ['replace_space' => '_', 'replace_other' => '_', 'max_len' => 50]);
            $base = $base !== '' ? $base : 'row';
            $xmlId = $base;
            for ($n = 2; $class::getList(['select' => ['ID'], 'filter' => ['=UF_XML_ID' => $xmlId], 'limit' => 1])->fetch(); $n++) {
                $xmlId = $base . '_' . $n;
            }
            $values['UF_XML_ID'] = $xmlId;
        } elseif (isset($values['UF_XML_ID'])) {
            self::assertXmlIdFree($class, (string)$values['UF_XML_ID']);
        }
        foreach ($fields as $code => $f) {
            if ($f['required'] && $f['kind'] !== 'unsupported' && (!isset($values[$code]) || $values[$code] === '' || $values[$code] === [] || isset($values[$code]['del']))) {
                throw new SystemException("'{$code}' is required in this reference book.");
            }
        }

        $plan = [];
        foreach ($values as $code => $stored) {
            $plan[$code] = self::show($fields[$code], $stored);
        }
        $result = ['hlblock_id' => $blockId, 'name' => (string)$block['NAME']];
        if (self::isDryRun($params)) {
            return $result + ['dry_run' => true, 'will_create' => $plan];
        }
        $values = array_filter(self::withFiles($fields, $values), static fn($v) => !(is_array($v) && isset($v['del'])));
        $added = $class::add($values);
        if (!$added->isSuccess()) {
            throw new SystemException('Bitrix did not add the row: ' . self::errors($added));
        }
        $id = (int)$added->getId();

        return $result + [
            'dry_run' => false,
            'message' => "Row #{$id} added to «{$block['NAME']}»",
            'row' => self::presentRow($fields, $class::getById($id)->fetch()),
            'undo' => UndoService::make(
                [['action' => 'delete_hl_row', 'params' => ['hlblock_id' => $blockId, 'row_id' => $id, 'dry_run' => false]]],
                ["hl:{$blockId}:{$id}"]
            ),
        ];
    }

    private static function row(string $class, array $params): array
    {
        $id = (int)($params['row_id'] ?? 0);
        $row = $id > 0 ? $class::getById($id)->fetch() : null;
        if (!$row) {
            throw new SystemException("Row #{$id} not found in this reference book.");
        }
        return $row;
    }

    public static function updateRow(array $params): array
    {
        $block = self::block($params);
        $blockId = (int)$block['ID'];
        $fields = self::fields($blockId);
        $class = self::dataClass($block);
        $row = self::row($class, $params);
        $id = (int)$row['ID'];
        $values = self::normalize($fields, $params['fields'] ?? null);

        $changes = [];
        $restore = [];
        $partial = [];
        $warnings = [];
        foreach ($values as $code => $stored) {
            $f = $fields[$code];
            $was = self::present($f, $row[$code] ?? null);
            if ($f['kind'] === 'file') {
                if (isset($stored['del']) && $was === null) {
                    unset($values[$code]);
                    continue;
                }
                $changes[$code] = ['was' => $was, 'will_be' => self::show($f, $stored)];
                $partial[] = "the old file of {$code}";
                continue;
            }
            $will = self::show($f, $stored);
            if ($was === $will || ($was === null && ($will === null || $will === '' || $will === []))) {
                unset($values[$code]);
                continue;
            }
            if ($f['required'] && ($stored === '' || $stored === [])) {
                throw new SystemException("'{$code}' is required in this reference book and cannot be cleared.");
            }
            $changes[$code] = ['was' => $was, 'will_be' => $will];
            $restore[$code] = $was ?? '';
        }
        if (isset($changes['UF_XML_ID'])) {
            self::assertXmlIdFree($class, (string)$values['UF_XML_ID'], $id);
            $used = self::usage((string)$block['TABLE_NAME'], (string)$row['UF_XML_ID']);
            if ($used > 0) {
                $warnings[] = "{$used} product(s) are linked to this row by UF_XML_ID «{$row['UF_XML_ID']}»: after the change they lose the link.";
            }
        }
        if ($partial) {
            $warnings[] = 'A replaced or cleared file is deleted from the site: this part cannot be undone.';
        }
        $result = ['hlblock_id' => $blockId, 'name' => (string)$block['NAME'], 'row_id' => $id, 'changes' => $changes, 'warnings' => $warnings];
        if (!$changes) {
            return $result + ['dry_run' => self::isDryRun($params), 'message' => 'Nothing to change: the row already has these values.'];
        }
        if (self::isDryRun($params)) {
            return $result + ['dry_run' => true];
        }
        $updated = $class::update($id, self::withFiles($fields, $values));
        if (!$updated->isSuccess()) {
            throw new SystemException('Bitrix did not save the row: ' . self::errors($updated));
        }
        $out = $result + ['dry_run' => false, 'message' => "Row #{$id} of «{$block['NAME']}» changed: " . implode(', ', array_keys($changes))];
        if ($restore) {
            $out['undo'] = UndoService::make(
                [['action' => 'update_hl_row', 'params' => ['hlblock_id' => $blockId, 'row_id' => $id, 'fields' => $restore, 'dry_run' => false]]],
                ["hl:{$blockId}:{$id}"],
                $partial
            );
        }
        return $out;
    }

    public static function deleteRow(array $params): array
    {
        $block = self::block($params);
        $blockId = (int)$block['ID'];
        $fields = self::fields($blockId);
        $class = self::dataClass($block);
        $row = self::row($class, $params);
        $id = (int)$row['ID'];
        $shown = self::presentRow($fields, $row);

        $warnings = [];
        $used = self::usage((string)$block['TABLE_NAME'], (string)($row['UF_XML_ID'] ?? ''));
        if ($used > 0) {
            $warnings[] = "{$used} product(s) use this row: after the deletion they show an empty value in its place.";
        }
        $restore = [];
        $partial = [];
        foreach ($fields as $code => $f) {
            if ($f['kind'] === 'unsupported' || !array_key_exists($code, $shown)) {
                continue;
            }
            if ($f['kind'] === 'file') {
                if ($shown[$code] !== null) {
                    $partial[] = "the file of {$code}";
                }
                continue;
            }
            if ($shown[$code] !== null && $shown[$code] !== [] && $shown[$code] !== '') {
                $restore[$code] = $shown[$code];
            }
        }
        if ($partial) {
            $warnings[] = 'The file of the row is deleted with it and does not come back on undo.';
        }
        $result = ['hlblock_id' => $blockId, 'name' => (string)$block['NAME'], 'will_delete' => $shown, 'used_by_products' => $used, 'warnings' => $warnings];
        if (self::isDryRun($params)) {
            return $result + ['dry_run' => true];
        }
        $deleted = $class::delete($id);
        if (!$deleted->isSuccess()) {
            throw new SystemException('Bitrix did not delete the row: ' . self::errors($deleted));
        }
        $out = $result + ['dry_run' => false, 'message' => "Row #{$id} deleted from «{$block['NAME']}»"];
        if ($restore) {
            // the row comes back with the same values (and the same UF_XML_ID, so the products find it again) under a new id
            $out['undo'] = UndoService::make(
                [['action' => 'create_hl_row', 'params' => ['hlblock_id' => $blockId, 'fields' => $restore, 'dry_run' => false]]],
                ["hl:{$blockId}:{$id}"],
                array_merge(['the row gets a new id'], $partial)
            );
        }
        return $out;
    }
}
