<?php
namespace Mcp\Gateway\Service;

use Bitrix\Iblock\IblockTable;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;
use CIBlock;
use CIBlockElement;
use CIBlockProperty;
use CIBlockPropertyEnum;
use CIBlockType;
use CSite;

/**
 * BETA. Structure of infoblocks: new infoblocks, new properties, changes of a property's
 * parameters, new values of list properties.
 *
 * Unlike everything else in this module these changes have NO undo: a property is a column of the
 * catalogue, and getting it back exactly as it was is not possible. That is why the access is
 * closed by default (option allow_schema), every call is a dry run unless it says dry_run=false
 * explicitly, and the gateway asks the user twice before it sends the real call.
 *
 * Deliberately NOT here: deleting properties or infoblocks, changing the type, the code or the
 * "multiple" flag of a property that exists (data loss), changing access rights of an infoblock.
 */
class SchemaService
{
    private const MODULE_ID = 'yurich.bxmcp';
    private const MAX_VALUES = 100;
    private const MAX_TEXT = 255;
    private const TYPES = ['S', 'N', 'L', 'F', 'E', 'G'];
    private const USER_TYPES = ['S' => ['', 'HTML', 'Date', 'DateTime']];
    private const CODE_RE = '/^[A-Z][A-Z0-9_]{0,49}$/';
    private const IBLOCK_CODE_RE = '/^[A-Za-z][A-Za-z0-9_]{0,49}$/';

    private static function gate(): void
    {
        if (Option::get(self::MODULE_ID, 'allow_schema', 'N') !== 'Y') {
            throw new SystemException(
                'Changing the structure of infoblocks (beta) is disabled. The site administrator can enable it in the settings of the yurich.bxmcp module.'
            );
        }
        if (!Loader::includeModule('iblock')) {
            throw new SystemException('1C-Bitrix iblock module is not installed or enabled.');
        }
    }

    /** Real changes need an explicit dry_run=false; anything else is only a preview. */
    private static function isDryRun(array $params): bool
    {
        return !array_key_exists('dry_run', $params) || $params['dry_run'] !== false;
    }

    private static function text(mixed $value, string $label, bool $required = true): string
    {
        $value = is_scalar($value) ? trim((string)$value) : '';
        if ($value === '') {
            if ($required) {
                throw new SystemException("'{$label}' is required.");
            }
            return '';
        }
        if (mb_strlen($value) > self::MAX_TEXT) {
            throw new SystemException("'{$label}' is longer than " . self::MAX_TEXT . ' characters.');
        }

        return $value;
    }

    private static function flag(mixed $value, bool $default = false): string
    {
        if ($value === null) {
            return $default ? 'Y' : 'N';
        }

        return ($value === true || $value === 'Y') ? 'Y' : 'N';
    }

    private static function checkIblock(int $iblockId): array
    {
        if (!IblockService::isIblockAllowed($iblockId)) {
            throw new SystemException("Access to infoblock #{$iblockId} is restricted by administrator.");
        }
        $iblock = IblockTable::getById($iblockId)->fetch();
        if (!$iblock) {
            throw new SystemException("Infoblock #{$iblockId} not found.");
        }

        return $iblock;
    }

    private static function elementCount(int $iblockId): int
    {
        return (int)CIBlockElement::GetList([], ['IBLOCK_ID' => $iblockId, 'CHECK_PERMISSIONS' => 'N'], []);
    }

    /** @return array<string, mixed>|null */
    private static function findByCode(int $iblockId, string $code): ?array
    {
        $row = CIBlockProperty::GetList([], ['IBLOCK_ID' => $iblockId, 'CODE' => $code])->Fetch();

        return $row ?: null;
    }

    /** Property by id, or by iblock_id + code. Access to its infoblock is checked. */
    private static function resolveProperty(array $params): array
    {
        $row = null;
        if (!empty($params['property_id'])) {
            $row = CIBlockProperty::GetByID((int)$params['property_id'])->Fetch();
        } elseif (!empty($params['iblock_id']) && !empty($params['code'])) {
            self::checkIblock((int)$params['iblock_id']);
            $row = self::findByCode((int)$params['iblock_id'], strtoupper((string)$params['code']));
        } else {
            throw new SystemException("Give 'property_id', or 'iblock_id' together with 'code'.");
        }
        if (!$row) {
            throw new SystemException('Property not found.');
        }
        self::checkIblock((int)$row['IBLOCK_ID']);
        HiddenService::assertVisible((int)$row['IBLOCK_ID'], [(string)$row['ID']]);

        return $row;
    }

    private static function describeProperty(array $p): array
    {
        return [
            'property_id' => (int)$p['ID'],
            'iblock_id' => (int)$p['IBLOCK_ID'],
            'code' => (string)$p['CODE'],
            'name' => (string)$p['NAME'],
            'type' => (string)$p['PROPERTY_TYPE'],
            'multiple' => $p['MULTIPLE'] === 'Y',
            'required' => $p['IS_REQUIRED'] === 'Y',
            'active' => $p['ACTIVE'] === 'Y',
            'sort' => (int)$p['SORT'],
            'hint' => (string)($p['HINT'] ?? ''),
        ];
    }

    /**
     * Normalise list values: [{value, xml_id?, sort?}] or plain strings.
     *
     * @return array<int, array{VALUE: string, XML_ID: string, SORT: int, DEF: string}>
     */
    private static function enumValues(mixed $raw, array $existing = []): array
    {
        if (!is_array($raw)) {
            throw new SystemException("'values' must be a list.");
        }
        if (count($raw) > self::MAX_VALUES) {
            throw new SystemException('At most ' . self::MAX_VALUES . ' values per call.');
        }
        $seen = array_fill_keys(array_map('mb_strtolower', $existing), true);
        $out = [];
        $sort = 100;
        foreach ($raw as $item) {
            $value = self::text(is_array($item) ? ($item['value'] ?? '') : $item, 'value');
            $key = mb_strtolower($value);
            if (isset($seen[$key])) {
                throw new SystemException("Value '{$value}' is listed twice or already exists.");
            }
            $seen[$key] = true;
            $out[] = [
                'VALUE' => $value,
                'XML_ID' => is_array($item) && !empty($item['xml_id']) ? self::text($item['xml_id'], 'xml_id') : '',
                'SORT' => is_array($item) && isset($item['sort']) ? (int)$item['sort'] : $sort,
                'DEF' => 'N',
            ];
            $sort += 100;
        }

        return $out;
    }

    /**
     * New property of an infoblock.
     *
     * @return array<string, mixed>
     */
    public static function createProperty(array $params): array
    {
        self::gate();
        $iblockId = (int)($params['iblock_id'] ?? 0);
        if ($iblockId < 1) {
            throw new SystemException("'iblock_id' is required.");
        }
        $iblock = self::checkIblock($iblockId);

        $name = self::text($params['name'] ?? '', 'name');
        $code = strtoupper(self::text($params['code'] ?? '', 'code'));
        if (!preg_match(self::CODE_RE, $code)) {
            throw new SystemException("'code' must be Latin letters, digits and underscore, starting with a letter (for example MATERIAL).");
        }
        if (self::findByCode($iblockId, $code)) {
            throw new SystemException("Property with code {$code} already exists in infoblock #{$iblockId}.");
        }
        $type = strtoupper((string)($params['type'] ?? 'S'));
        if (!in_array($type, self::TYPES, true)) {
            throw new SystemException("'type' must be one of: " . implode(', ', self::TYPES) . ' (S string, N number, L list, F file, E element link, G section link).');
        }
        $userType = (string)($params['user_type'] ?? '');
        if ($userType !== '' && !in_array($userType, self::USER_TYPES[$type] ?? [], true)) {
            throw new SystemException("'user_type' is not allowed for type {$type}. Allowed for S: HTML, Date, DateTime.");
        }

        $fields = [
            'IBLOCK_ID' => $iblockId,
            'NAME' => $name,
            'CODE' => $code,
            'ACTIVE' => 'Y',
            'SORT' => (int)($params['sort'] ?? 500),
            'PROPERTY_TYPE' => $type,
            'USER_TYPE' => $userType,
            'MULTIPLE' => self::flag($params['multiple'] ?? null),
            'IS_REQUIRED' => self::flag($params['required'] ?? null),
            'HINT' => self::text($params['hint'] ?? '', 'hint', false),
            'DEFAULT_VALUE' => self::text($params['default_value'] ?? '', 'default_value', false),
        ];

        $warnings = [];
        $values = [];
        if ($type === 'L') {
            $values = self::enumValues($params['values'] ?? []);
            if (!$values) {
                throw new SystemException("A list property needs 'values' (at least one).");
            }
            $fields['LIST_TYPE'] = (($params['list_type'] ?? 'L') === 'C') ? 'C' : 'L';
            $fields['VALUES'] = $values;
        } elseif (isset($params['values'])) {
            throw new SystemException("'values' is only for list properties (type L).");
        }
        if ($type === 'E' || $type === 'G') {
            $linkId = (int)($params['link_iblock_id'] ?? 0);
            if ($linkId < 1) {
                throw new SystemException("'link_iblock_id' is required for type {$type}.");
            }
            self::checkIblock($linkId);
            $fields['LINK_IBLOCK_ID'] = $linkId;
        }

        $count = self::elementCount($iblockId);
        if ($fields['IS_REQUIRED'] === 'Y' && $count > 0) {
            $warnings[] = "The property is required, and the infoblock already has {$count} element(s) without it: editing them in the admin panel will demand a value.";
        }

        $preview = [
            'iblock' => ['id' => $iblockId, 'name' => (string)$iblock['NAME'], 'elements' => $count],
            'property' => [
                'code' => $code,
                'name' => $name,
                'type' => $type,
                'user_type' => $userType,
                'multiple' => $fields['MULTIPLE'] === 'Y',
                'required' => $fields['IS_REQUIRED'] === 'Y',
                'values' => array_column($values, 'VALUE'),
            ],
            'warnings' => $warnings,
        ];
        if (self::isDryRun($params)) {
            return ['dry_run' => true, 'action' => 'create_iblock_property', 'will_create' => $preview, 'irreversible' => true];
        }

        $ibp = new CIBlockProperty();
        $id = $ibp->Add($fields);
        if (!$id) {
            throw new SystemException('Bitrix refused to create the property: ' . ($ibp->LAST_ERROR ?: 'unknown error'));
        }

        return [
            'dry_run' => false,
            'property_id' => (int)$id,
            'created' => $preview,
            'message' => "Created property {$code} in infoblock #{$iblockId}. This change has no undo.",
            'irreversible' => true,
        ];
    }

    /**
     * Change parameters of a property: name, sort, hint, default, required, active.
     *
     * @return array<string, mixed>
     */
    public static function updateProperty(array $params): array
    {
        self::gate();
        $prop = self::resolveProperty($params);
        $changes = (array)($params['fields'] ?? []);
        if (!$changes) {
            throw new SystemException("'fields' is required: any of name, sort, hint, default_value, required, active.");
        }
        $fixed = array_diff(array_keys($changes), ['name', 'sort', 'hint', 'default_value', 'required', 'active']);
        if ($fixed) {
            throw new SystemException(
                'These cannot be changed here: ' . implode(', ', $fixed) .
                '. The type, code and "multiple" flag of an existing property are changed in the admin panel (they can destroy data).'
            );
        }

        $update = [];
        if (array_key_exists('name', $changes)) {
            $update['NAME'] = self::text($changes['name'], 'name');
        }
        if (array_key_exists('sort', $changes)) {
            $update['SORT'] = (int)$changes['sort'];
        }
        if (array_key_exists('hint', $changes)) {
            $update['HINT'] = self::text($changes['hint'], 'hint', false);
        }
        if (array_key_exists('default_value', $changes)) {
            $update['DEFAULT_VALUE'] = self::text($changes['default_value'], 'default_value', false);
        }
        if (array_key_exists('required', $changes)) {
            $update['IS_REQUIRED'] = self::flag($changes['required']);
        }
        if (array_key_exists('active', $changes)) {
            $update['ACTIVE'] = self::flag($changes['active']);
        }

        $warnings = [];
        if (($update['IS_REQUIRED'] ?? '') === 'Y' && $prop['IS_REQUIRED'] !== 'Y') {
            $warnings[] = 'Making the property required: existing elements without a value will demand one when edited in the admin panel.';
        }
        if (($update['ACTIVE'] ?? '') === 'N' && $prop['ACTIVE'] === 'Y') {
            $warnings[] = 'An inactive property disappears from the site and from the assistant\'s schema; its values stay in the database.';
        }

        $before = self::describeProperty($prop);
        if (self::isDryRun($params)) {
            return [
                'dry_run' => true,
                'action' => 'update_iblock_property',
                'will_change' => ['before' => $before, 'new_values' => $update, 'warnings' => $warnings],
                'irreversible' => true,
            ];
        }

        $ibp = new CIBlockProperty();
        if (!$ibp->Update((int)$prop['ID'], $update)) {
            throw new SystemException('Bitrix refused to update the property: ' . ($ibp->LAST_ERROR ?: 'unknown error'));
        }
        $after = self::describeProperty(CIBlockProperty::GetByID((int)$prop['ID'])->Fetch());

        return [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'message' => "Changed property {$before['code']} (#{$before['property_id']}). The previous values are in 'before'; this change has no undo.",
            'irreversible' => true,
        ];
    }

    /**
     * Add values to a list property. Existing values are never changed or removed.
     *
     * @return array<string, mixed>
     */
    public static function addEnumValues(array $params): array
    {
        self::gate();
        $prop = self::resolveProperty($params);
        if ($prop['PROPERTY_TYPE'] !== 'L') {
            throw new SystemException('Values can only be added to a list property (type L).');
        }
        $existing = [];
        $db = CIBlockPropertyEnum::GetList(['SORT' => 'ASC'], ['PROPERTY_ID' => (int)$prop['ID']]);
        while ($e = $db->Fetch()) {
            $existing[] = (string)$e['VALUE'];
        }
        $values = self::enumValues($params['values'] ?? [], $existing);
        if (!$values) {
            throw new SystemException("'values' is required (at least one).");
        }

        $preview = [
            'property' => self::describeProperty($prop),
            'existing_values' => $existing,
            'new_values' => array_column($values, 'VALUE'),
        ];
        if (self::isDryRun($params)) {
            return ['dry_run' => true, 'action' => 'add_property_enum_values', 'will_add' => $preview, 'irreversible' => true];
        }

        $enum = new CIBlockPropertyEnum();
        $ids = [];
        foreach ($values as $v) {
            $id = $enum->Add(array_merge($v, ['PROPERTY_ID' => (int)$prop['ID']]));
            if (!$id) {
                throw new SystemException("Bitrix refused to add value '{$v['VALUE']}'. Added so far: " . json_encode($ids, JSON_UNESCAPED_UNICODE));
            }
            $ids[] = ['id' => (int)$id, 'value' => $v['VALUE']];
        }

        return [
            'dry_run' => false,
            'property_id' => (int)$prop['ID'],
            'added' => $ids,
            'message' => 'Added ' . count($ids) . " value(s) to property {$prop['CODE']}. This change has no undo.",
            'irreversible' => true,
        ];
    }

    /**
     * New infoblock. Only the administrator group gets access to it; the site owner opens it
     * for visitors in the admin panel.
     *
     * @return array<string, mixed>
     */
    public static function createIblock(array $params): array
    {
        self::gate();
        $typeId = self::text($params['type_id'] ?? '', 'type_id');
        if (!CIBlockType::GetByID($typeId)->Fetch()) {
            throw new SystemException("Infoblock type '{$typeId}' does not exist. Existing types are shown by bitrix_get_iblocks.");
        }
        $name = self::text($params['name'] ?? '', 'name');
        $code = self::text($params['code'] ?? '', 'code');
        if (!preg_match(self::IBLOCK_CODE_RE, $code)) {
            throw new SystemException("'code' must be Latin letters, digits and underscore, starting with a letter.");
        }
        if (IblockTable::getList(['filter' => ['=CODE' => $code, '=IBLOCK_TYPE_ID' => $typeId], 'select' => ['ID'], 'limit' => 1])->fetch()) {
            throw new SystemException("Infoblock with code {$code} already exists in type {$typeId}.");
        }

        $sites = array_values(array_filter(array_map('strval', (array)($params['site_ids'] ?? []))));
        if (!$sites) {
            $def = CSite::GetDefSite();
            $sites = $def ? [(string)$def] : [];
        }
        foreach ($sites as $lid) {
            if (!CSite::GetByID($lid)->Fetch()) {
                throw new SystemException("Site '{$lid}' does not exist in this Bitrix installation.");
            }
        }
        if (!$sites) {
            throw new SystemException('No site to bind the infoblock to.');
        }

        $fields = [
            'IBLOCK_TYPE_ID' => $typeId,
            'LID' => $sites,
            'NAME' => $name,
            'CODE' => $code,
            'ACTIVE' => 'Y',
            'SORT' => (int)($params['sort'] ?? 500),
            'VERSION' => 1,
            'WORKFLOW' => 'N',
            'INDEX_ELEMENT' => 'Y',
            'INDEX_SECTION' => 'N',
            'GROUP_ID' => [1 => 'X'],
        ];
        $notes = [];
        $notes[] = 'The assistant only works with infoblocks the administrator checked: the new one is closed to it until it is checked in the module settings.';
        $notes[] = 'Access is given to the administrator group only. Visitors will not see it until the site owner opens it in the admin panel.';

        $preview = ['type_id' => $typeId, 'name' => $name, 'code' => $code, 'sites' => $sites, 'notes' => $notes];
        if (self::isDryRun($params)) {
            return ['dry_run' => true, 'action' => 'create_iblock', 'will_create' => $preview, 'irreversible' => true];
        }

        $ib = new CIBlock();
        $id = $ib->Add($fields);
        if (!$id) {
            throw new SystemException('Bitrix refused to create the infoblock: ' . ($ib->LAST_ERROR ?: 'unknown error'));
        }

        return [
            'dry_run' => false,
            'iblock_id' => (int)$id,
            'created' => $preview,
            'message' => "Created infoblock #{$id} '{$name}'. This change has no undo.",
            'irreversible' => true,
        ];
    }
}
