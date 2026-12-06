<?php
namespace Mcp\Gateway\Service;

use Bitrix\Main\SystemException;
use CUserFieldEnum;
use CUserTypeEntity;

/**
 * The profile fields of a user: which exist on this site (built-in and custom UF_*), how a value is
 * checked, and how it is read back. Only the listed fields are ever written; the login, e-mail,
 * password, activity and groups have their own tools and are not here.
 */
class UserProfileService
{
    /** code => [label, kind, max length]. Kinds: string, phone, date, gender. */
    private const BUILTIN = [
        'NAME' => ['Имя', 'string', 50],
        'LAST_NAME' => ['Фамилия', 'string', 50],
        'SECOND_NAME' => ['Отчество', 'string', 50],
        'TITLE' => ['Обращение', 'string', 255],
        'PERSONAL_PHONE' => ['Телефон', 'phone', 255],
        'PERSONAL_MOBILE' => ['Мобильный телефон', 'phone', 255],
        'WORK_PHONE' => ['Рабочий телефон', 'phone', 255],
        'WORK_POSITION' => ['Должность', 'string', 255],
        'WORK_COMPANY' => ['Компания', 'string', 255],
        'WORK_DEPARTMENT' => ['Отдел', 'string', 255],
        'PERSONAL_CITY' => ['Город', 'string', 255],
        'PERSONAL_STREET' => ['Адрес', 'string', 255],
        'PERSONAL_ZIP' => ['Индекс', 'string', 20],
        'PERSONAL_BIRTHDAY' => ['Дата рождения', 'date', 10],
        'PERSONAL_GENDER' => ['Пол', 'gender', 1],
    ];

    /** Friendly names the assistant may use instead of Bitrix codes. */
    private const ALIASES = [
        'PHONE' => 'PERSONAL_MOBILE',
        'MOBILE' => 'PERSONAL_MOBILE',
        'POSITION' => 'WORK_POSITION',
        'COMPANY' => 'WORK_COMPANY',
        'DEPARTMENT' => 'WORK_DEPARTMENT',
        'CITY' => 'PERSONAL_CITY',
        'ADDRESS' => 'PERSONAL_STREET',
        'ZIP' => 'PERSONAL_ZIP',
        'BIRTHDAY' => 'PERSONAL_BIRTHDAY',
        'GENDER' => 'PERSONAL_GENDER',
    ];

    private const MAX_FIELDS = 40;
    private const MAX_TEXT = 2000;

    /** @var array<string, array>|null */
    private static ?array $schema = null;

    public static function resetCache(): void
    {
        self::$schema = null;
    }

    /** @return array<string, array> code => description of the field */
    public static function schema(): array
    {
        if (self::$schema !== null) {
            return self::$schema;
        }
        $schema = [];
        foreach (self::BUILTIN as $code => [$label, $kind, $max]) {
            $schema[$code] = [
                'code' => $code, 'label' => $label, 'kind' => $kind, 'max' => $max,
                'required' => false, 'multiple' => false, 'custom' => false,
            ];
        }

        $lang = defined('LANGUAGE_ID') ? LANGUAGE_ID : 'ru';
        $res = CUserTypeEntity::GetList(['SORT' => 'ASC'], ['ENTITY_ID' => 'USER']);
        $enum = new CUserFieldEnum();
        while ($uf = $res->Fetch()) {
            $code = (string)$uf['FIELD_NAME'];
            $full = CUserTypeEntity::GetByID((int)$uf['ID']);
            $label = (string)($full['EDIT_FORM_LABEL'][$lang] ?? $full['EDIT_FORM_LABEL']['ru'] ?? '');
            $kind = match ((string)$uf['USER_TYPE_ID']) {
                'string' => 'string', 'integer' => 'integer', 'double' => 'double', 'boolean' => 'boolean',
                'date', 'datetime' => 'date', 'enumeration' => 'enum',
                default => 'unsupported',
            };
            $item = [
                'code' => $code, 'label' => $label !== '' ? $label : $code, 'kind' => $kind, 'max' => self::MAX_TEXT,
                'required' => ($uf['MANDATORY'] ?? 'N') === 'Y', 'multiple' => ($uf['MULTIPLE'] ?? 'N') === 'Y',
                'custom' => true, 'type' => (string)$uf['USER_TYPE_ID'],
            ];
            if ($kind === 'enum') {
                $values = [];
                $er = $enum->GetList(['SORT' => 'ASC'], ['USER_FIELD_ID' => (int)$uf['ID']]);
                while ($e = $er->Fetch()) {
                    $values[] = ['id' => (int)$e['ID'], 'value' => (string)$e['VALUE'], 'xml_id' => (string)$e['XML_ID']];
                }
                $item['values'] = $values;
            }
            $schema[$code] = $item;
        }

        return self::$schema = $schema;
    }

    /** What the assistant is told about the fields (no secrets in here: only the whitelist). */
    public static function describeSchema(): array
    {
        $fields = [];
        $aliasOf = [];
        foreach (self::ALIASES as $alias => $code) {
            $aliasOf[$code][] = strtolower($alias);
        }
        foreach (self::schema() as $code => $f) {
            $row = [
                'code' => $code,
                'label' => $f['label'],
                'type' => $f['kind'] === 'unsupported' ? ($f['type'] ?? 'unsupported') : $f['kind'],
                'required' => $f['required'],
                'custom' => $f['custom'],
                'writable' => $f['kind'] !== 'unsupported',
            ];
            if ($f['multiple']) {
                $row['multiple'] = true;
            }
            if (!empty($f['values'])) {
                $row['values'] = $f['values'];
            }
            if (!empty($aliasOf[$code])) {
                $row['aliases'] = $aliasOf[$code];
            }
            if ($f['kind'] === 'date') {
                $row['format'] = 'YYYY-MM-DD';
            }
            if ($f['kind'] === 'gender') {
                $row['values'] = ['M', 'F'];
            }
            $fields[] = $row;
        }

        return $fields;
    }

    private static function codeOf(string $key): string
    {
        $key = strtoupper(trim($key));
        return self::ALIASES[$key] ?? $key;
    }

    private static function plain(string $value, string $label): string
    {
        if (preg_match('/[<>]/', $value) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
            throw new SystemException("'{$label}': no HTML or control characters, plain text only.");
        }
        return $value;
    }

    private static function isoDate(string $value, string $label): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new SystemException("'{$label}' must be a date like 2026-11-17.");
        }
        return $value;
    }

    /** One value of one field: checked, and in the form Bitrix stores. @return mixed */
    private static function one(array $f, $value)
    {
        $label = $f['code'];
        if ($value === null || $value === '') {
            return '';
        }
        switch ($f['kind']) {
            case 'string':
                if (!is_scalar($value) || is_bool($value)) {
                    throw new SystemException("'{$label}' must be text.");
                }
                $value = self::plain(trim((string)$value), $label);
                if (mb_strlen($value) > $f['max']) {
                    throw new SystemException("'{$label}' is longer than {$f['max']} characters.");
                }
                return $value;
            case 'phone':
                $value = self::plain(trim((string)(is_scalar($value) ? $value : '')), $label);
                $digits = preg_replace('/\D/', '', $value);
                if (!preg_match('/^\+?[0-9][0-9 ()\-.]{3,29}$/', $value) || strlen($digits) < 5 || strlen($digits) > 15) {
                    throw new SystemException("'{$label}' is not a phone number: digits with an optional +, spaces, brackets and dashes, 5 to 15 digits.");
                }
                return $value;
            case 'date':
                $iso = self::isoDate(trim((string)(is_scalar($value) ? $value : '')), $label);
                return ConvertTimeStamp(MakeTimeStamp($iso, 'YYYY-MM-DD'), 'SHORT');
            case 'gender':
                $v = strtoupper(trim((string)(is_scalar($value) ? $value : '')));
                $v = ['MALE' => 'M', 'FEMALE' => 'F'][$v] ?? $v;
                if ($v !== 'M' && $v !== 'F') {
                    throw new SystemException("'{$label}' must be M or F.");
                }
                return $v;
            case 'integer':
                if (is_bool($value) || !preg_match('/^-?\d{1,15}$/', trim((string)(is_scalar($value) ? $value : '')))) {
                    throw new SystemException("'{$label}' must be a whole number.");
                }
                return (int)$value;
            case 'double':
                if (is_bool($value) || !is_numeric(is_scalar($value) ? $value : 'x')) {
                    throw new SystemException("'{$label}' must be a number.");
                }
                return (float)$value;
            case 'boolean':
                if (!is_bool($value) && $value !== 0 && $value !== 1 && $value !== '0' && $value !== '1') {
                    throw new SystemException("'{$label}' must be true or false.");
                }
                return ($value === true || $value === 1 || $value === '1') ? 1 : 0;
            case 'enum':
                $needle = trim((string)(is_scalar($value) ? $value : ''));
                foreach ($f['values'] ?? [] as $v) {
                    if ((string)$v['id'] === $needle || ($v['xml_id'] !== '' && $v['xml_id'] === $needle) || mb_strtolower($v['value']) === mb_strtolower($needle)) {
                        return $v['id'];
                    }
                }
                $options = implode(', ', array_map(static fn($v) => "{$v['id']} ({$v['value']})", $f['values'] ?? []));
                throw new SystemException("'{$label}': '{$needle}' is not one of the values: {$options}.");
        }
        throw new SystemException("Field '{$label}' of type '" . ($f['type'] ?? '?') . "' cannot be set through the assistant.");
    }

    /**
     * Check what the assistant sends and turn it into Bitrix field values.
     * Unknown, system and unsupported fields are refused by name instead of being dropped.
     *
     * @param array<string, mixed> $input code (or alias) => value; an empty value clears the field
     * @return array<string, mixed> Bitrix code => value to store
     */
    public static function normalize(array $input): array
    {
        if (count($input) > self::MAX_FIELDS) {
            throw new SystemException('No more than ' . self::MAX_FIELDS . ' fields at once.');
        }
        if ($input && array_values($input) === $input) {
            throw new SystemException("'fields' must be an object like {\"PERSONAL_MOBILE\": \"+7 900 000-00-00\"}; see bitrix_get_user_schema for the codes.");
        }
        $schema = self::schema();
        $out = [];
        foreach ($input as $key => $value) {
            $code = self::codeOf((string)$key);
            if (!isset($schema[$code])) {
                throw new SystemException("Field '{$key}' is not available. Fields of this site: " . implode(', ', array_keys($schema)) . '.');
            }
            if (array_key_exists($code, $out)) {
                throw new SystemException("Field '{$code}' is given twice (by its code and by an alias).");
            }
            $f = $schema[$code];
            if ($f['kind'] === 'unsupported') {
                throw new SystemException("Field '{$code}' (type {$f['type']}) cannot be set through the assistant: fill it in the administrative part.");
            }
            if ($f['multiple']) {
                $list = is_array($value) && array_values($value) === $value ? $value : ($value === null || $value === '' ? [] : [$value]);
                if (count($list) > 20) {
                    throw new SystemException("'{$code}': no more than 20 values.");
                }
                $out[$code] = array_values(array_filter(array_map(fn($v) => self::one($f, $v), $list), static fn($v) => $v !== ''));
            } else {
                if (is_array($value)) {
                    throw new SystemException("'{$code}' takes one value, not a list.");
                }
                $out[$code] = self::one($f, $value);
            }
            if ($f['required'] && ($out[$code] === '' || $out[$code] === [])) {
                throw new SystemException("'{$code}' is required on this site and cannot be cleared.");
            }
        }

        return $out;
    }

    /** A stored value in the form the assistant reads and writes. @return mixed */
    private static function present(array $f, $value)
    {
        if ($value === null || $value === '' || $value === false || $value === []) {
            return $f['multiple'] ? [] : '';
        }
        if ($f['multiple'] && is_array($value)) {
            return array_values(array_map(fn($v) => self::present(['multiple' => false] + $f, $v), $value));
        }
        if ($value instanceof \Bitrix\Main\Type\DateTime || $value instanceof \Bitrix\Main\Type\Date) {
            return $value->format('Y-m-d');
        }
        switch ($f['kind']) {
            case 'date':
                $ts = MakeTimeStamp((string)$value);
                return $ts ? date('Y-m-d', $ts) : (string)$value;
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
        return (string)$value;
    }

    /** What the user's profile holds now, for the fields on this site (empty ones left out). */
    public static function read(array $row, int $userId): array
    {
        global $USER_FIELD_MANAGER;
        $uf = [];
        if (isset($USER_FIELD_MANAGER) && $userId > 0) {
            foreach ((array)$USER_FIELD_MANAGER->GetUserFields('USER', $userId) as $code => $info) {
                $uf[$code] = $info['VALUE'] ?? null;
            }
        }
        $out = [];
        foreach (self::schema() as $code => $f) {
            if (in_array($code, ['NAME', 'LAST_NAME'], true) || $f['kind'] === 'unsupported') {
                continue; // the name has its own place in the answer
            }
            $raw = $f['custom'] ? ($uf[$code] ?? null) : ($row[$code] ?? null);
            $value = self::present($f, $raw);
            if ($value !== '' && $value !== []) {
                $out[$code] = $value;
            }
        }

        return $out;
    }

    /** The current values of given fields, in the form the assistant writes (for "was → will be" and for undo). */
    public static function current(array $row, int $userId, array $codes): array
    {
        $now = self::read($row, $userId);
        $schema = self::schema();
        $out = [];
        foreach ($codes as $code) {
            if (in_array($code, ['NAME', 'LAST_NAME'], true)) {
                $out[$code] = (string)($row[$code] ?? '');
            } else {
                $out[$code] = $now[$code] ?? (($schema[$code]['multiple'] ?? false) ? [] : '');
            }
        }
        return $out;
    }

    /** Stored value → shown value, for a preview of what the user will have. */
    public static function show(string $code, $stored)
    {
        $f = self::schema()[$code] ?? null;
        if (!$f) {
            return $stored;
        }
        if ($f['kind'] === 'date' && is_string($stored) && $stored !== '') {
            return self::present($f, $stored);
        }
        if ($f['kind'] === 'enum') {
            return self::present($f, $stored);
        }
        return $stored;
    }
}
