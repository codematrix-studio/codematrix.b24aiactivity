<?php

namespace Hardcode\AiContentGenerator\Service;

use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Main\UserFieldTable;
use CIBlockProperty;
use Hardcode\AiContentGenerator\Helper\SchemaService;

class DirectoryLabelService
{
    /** @var array<string, string> */
    private static array $labelCache = [];

    /**
     * @return array<string, string> property CODE => UF field name
     */
    public static function getLabelFieldMap(int $iblockId): array
    {
        if ($iblockId <= 0) {
            return [];
        }

        $connection = Application::getConnection();
        if (!$connection->isTableExists('hcaig_directory_label')) {
            return [];
        }

        $rs = $connection->query(
            'SELECT PROPERTY_CODE, LABEL_FIELD FROM hcaig_directory_label WHERE IBLOCK_ID = ' . (int)$iblockId
        );

        $map = [];
        while ($row = $rs->fetch()) {
            $code = strtoupper(trim((string)($row['PROPERTY_CODE'] ?? '')));
            $field = trim((string)($row['LABEL_FIELD'] ?? ''));
            if ($code !== '' && $field !== '') {
                $map[$code] = $field;
            }
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $labels property CODE => UF field name
     */
    public static function saveLabelFieldMap(int $iblockId, array $labels): void
    {
        if ($iblockId <= 0) {
            throw new \RuntimeException('Не выбран инфоблок для сохранения настроек справочников');
        }

        SchemaService::ensureSchema();

        $validFieldsByCode = [];
        foreach (self::getDirectoryPropertiesMetadata($iblockId) as $item) {
            $validFieldsByCode[$item['code']] = array_column($item['fields'], 'id');
        }

        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $connection->queryExecute('DELETE FROM hcaig_directory_label WHERE IBLOCK_ID = ' . (int)$iblockId);

        foreach ($labels as $code => $field) {
            if (!is_string($code) && !is_numeric($code)) {
                continue;
            }
            $code = strtoupper(trim((string)$code));
            $field = strtoupper(trim((string)$field));
            if ($code === '' || $field === '') {
                continue;
            }
            if (!self::isValidFieldName($field)) {
                continue;
            }
            $allowed = $validFieldsByCode[$code] ?? [];
            if ($allowed !== [] && !in_array($field, $allowed, true)) {
                continue;
            }

            $connection->queryExecute(
                'INSERT INTO hcaig_directory_label (IBLOCK_ID, PROPERTY_CODE, LABEL_FIELD) VALUES ('
                . (int)$iblockId . ', '
                . $helper->convertToDbString($code) . ', '
                . $helper->convertToDbString($field) . ')'
            );
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getDirectoryPropertiesMetadata(int $iblockId): array
    {
        IblockCatalogService::ensureIblock();

        $savedMap = self::getLabelFieldMap($iblockId);
        $items = [];
        $rs = CIBlockProperty::GetList(
            ['SORT' => 'ASC', 'NAME' => 'ASC'],
            ['IBLOCK_ID' => $iblockId, 'ACTIVE' => 'Y']
        );

        while ($prop = $rs->Fetch()) {
            if ((string)($prop['PROPERTY_TYPE'] ?? '') !== 'S') {
                continue;
            }
            if (strtolower(trim((string)($prop['USER_TYPE'] ?? ''))) !== 'directory') {
                continue;
            }

            $code = strtoupper(trim((string)($prop['CODE'] ?? '')));
            if ($code === '') {
                continue;
            }

            $tableName = self::resolveDirectoryTableName($prop);
            $physicalColumns = $tableName !== '' ? self::getPhysicalUfColumns($tableName) : [];
            $fields = $tableName !== '' ? self::getHighloadStringFields($tableName, (int)($prop['ID'] ?? 0)) : [];
            $defaultField = self::pickDefaultLabelField($fields);

            $items[] = [
                'code' => $code,
                'id' => 'PROPERTY_' . $code,
                'label' => (string)($prop['NAME'] ?? $code),
                'tableName' => $tableName,
                'physicalColumns' => $physicalColumns,
                'fields' => $fields,
                'defaultField' => $defaultField,
                'selectedField' => self::resolveSelectedField(
                    $savedMap[$code] ?? '',
                    $fields,
                    $defaultField
                ),
            ];
        }

        return $items;
    }

    /**
     * @param array<int, array{id: string, label: string}> $fields
     */
    private static function resolveSelectedField(string $savedField, array $fields, string $defaultField): string
    {
        $savedField = strtoupper(trim($savedField));
        $available = array_column($fields, 'id');
        if ($savedField !== '' && in_array($savedField, $available, true)) {
            return $savedField;
        }

        return $defaultField;
    }

    /**
     * @param array<string, mixed> $prop
     */
    public static function formatPropertyDisplayValue(array $prop, int $iblockId = 0): string
    {
        $xmlIds = self::extractXmlIds($prop);
        if ($xmlIds === []) {
            return '';
        }

        $iblockId = $iblockId > 0 ? $iblockId : (int)($prop['IBLOCK_ID'] ?? 0);
        $propertyCode = strtoupper(trim((string)($prop['CODE'] ?? '')));
        $tableName = self::resolveDirectoryTableName($prop);
        if ($tableName === '') {
            return implode(', ', $xmlIds);
        }

        $labelField = self::resolveLabelField($iblockId, $propertyCode, $tableName);
        $labels = [];
        foreach ($xmlIds as $xmlId) {
            $label = self::resolveXmlIdLabel($tableName, $xmlId, $labelField);
            if ($label !== '') {
                $labels[] = $label;
            }
        }

        if ($labels === []) {
            return implode(', ', $xmlIds);
        }

        return implode(', ', array_values(array_unique($labels)));
    }

    public static function resolveXmlIdLabel(string $tableName, string $xmlId, string $labelField): string
    {
        $xmlId = trim($xmlId);
        if ($xmlId === '' || $tableName === '' || !self::isValidFieldName($labelField)) {
            return '';
        }

        $cacheKey = $tableName . '|' . $xmlId . '|' . $labelField;
        if (isset(self::$labelCache[$cacheKey])) {
            return self::$labelCache[$cacheKey];
        }

        if (!Loader::includeModule('highloadblock')) {
            return '';
        }

        $hlblock = self::resolveHighloadBlockByTableName($tableName);
        if (!$hlblock) {
            return '';
        }

        $labelField = strtoupper($labelField);
        $physicalColumns = array_fill_keys(self::getPhysicalUfColumns($tableName), true);
        if (!isset($physicalColumns[$labelField])) {
            return '';
        }

        $entity = \Bitrix\Highloadblock\HighloadBlockTable::compileEntity($hlblock);
        if (!$entity->hasField($labelField)) {
            return '';
        }

        $dataClass = $entity->getDataClass();
        $row = $dataClass::getList([
            'select' => ['ID', 'UF_XML_ID', $labelField],
            'filter' => ['=UF_XML_ID' => $xmlId],
            'limit' => 1,
        ])->fetch();

        $label = trim(strip_tags((string)($row[$labelField] ?? '')));
        self::$labelCache[$cacheKey] = $label;

        return $label;
    }

    /**
     * @return array<int, array{id: string, label: string}>
     */
    public static function getHighloadStringFields(string $tableName, int $propertyId = 0): array
    {
        if ($tableName === '' || !Loader::includeModule('highloadblock')) {
            return [];
        }

        $hlblock = self::resolveHighloadBlockByTableName($tableName);
        if (!$hlblock) {
            return [];
        }

        $physicalColumns = self::getPhysicalUfColumns($tableName);
        if ($physicalColumns === []) {
            return [];
        }

        $userFields = self::getUserFieldMetaByHlblockId((int)$hlblock['ID']);
        $lang = defined('LANGUAGE_ID') ? LANGUAGE_ID : 'ru';
        $fields = [];

        foreach ($physicalColumns as $name) {
            if ($name === 'UF_XML_ID') {
                continue;
            }

            $meta = $userFields[$name] ?? null;
            $userType = strtolower(trim((string)($meta['USER_TYPE_ID'] ?? 'string')));
            if ($meta !== null && !self::isLabelCandidateUserType($userType)) {
                continue;
            }

            $title = $meta !== null
                ? self::resolveUserFieldLabel($meta, $lang)
                : $name;

            $fields[] = [
                'id' => $name,
                'label' => $title !== '' ? $title . ' (' . $name . ')' : $name,
            ];
        }

        usort($fields, static function (array $a, array $b): int {
            if ($a['id'] === 'UF_NAME') {
                return -1;
            }
            if ($b['id'] === 'UF_NAME') {
                return 1;
            }

            return strcmp($a['label'], $b['label']);
        });

        return $fields;
    }

    /**
     * @return array<int, string>
     */
    public static function getPhysicalUfColumns(string $tableName): array
    {
        static $cache = [];

        $tableName = trim($tableName);
        if ($tableName === '') {
            return [];
        }

        if (isset($cache[$tableName])) {
            return $cache[$tableName];
        }

        $connection = Application::getConnection();
        if (!$connection->isTableExists($tableName)) {
            $cache[$tableName] = [];

            return [];
        }

        $columns = [];
        foreach ($connection->getTableFields($tableName) as $fieldName => $_fieldInfo) {
            $name = strtoupper(trim((string)$fieldName));
            if ($name !== '' && str_starts_with($name, 'UF_')) {
                $columns[] = $name;
            }
        }

        sort($columns);
        $cache[$tableName] = $columns;

        return $columns;
    }

    /**
     * @return array<string, array<string, mixed>> FIELD_NAME => meta
     */
    private static function getUserFieldMetaByHlblockId(int $hlblockId): array
    {
        static $cache = [];

        if (isset($cache[$hlblockId])) {
            return $cache[$hlblockId];
        }

        $map = [];
        if ($hlblockId <= 0) {
            $cache[$hlblockId] = $map;

            return $map;
        }

        $entityId = 'HLBLOCK_' . $hlblockId;
        $rows = UserFieldTable::getList([
            'filter' => ['=ENTITY_ID' => $entityId],
            'select' => ['*'],
            'order' => ['SORT' => 'ASC', 'ID' => 'ASC'],
        ]);

        while ($row = $rows->fetch()) {
            $name = strtoupper(trim((string)($row['FIELD_NAME'] ?? '')));
            if ($name !== '') {
                $map[$name] = $row;
            }
        }

        if ($map === []) {
            $rs = \CUserTypeEntity::GetList(
                ['SORT' => 'ASC', 'FIELD_NAME' => 'ASC'],
                ['ENTITY_ID' => $entityId]
            );
            while ($uf = $rs->Fetch()) {
                $name = strtoupper(trim((string)($uf['FIELD_NAME'] ?? '')));
                if ($name !== '') {
                    $map[$name] = $uf;
                }
            }
        }

        $cache[$hlblockId] = $map;

        return $map;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function resolveHighloadBlockByTableName(string $tableName): ?array
    {
        static $cache = [];

        $tableName = trim($tableName);
        if ($tableName === '') {
            return null;
        }

        if (array_key_exists($tableName, $cache)) {
            return $cache[$tableName];
        }

        $row = \Bitrix\Highloadblock\HighloadBlockTable::getRow([
            'select' => ['ID', 'NAME', 'TABLE_NAME'],
            'filter' => ['=TABLE_NAME' => $tableName],
            'cache' => ['ttl' => 300],
        ]);

        $cache[$tableName] = $row ?: null;

        return $cache[$tableName];
    }

    /**
     * @param array<string, mixed> $prop
     */
    public static function resolveDirectoryTableName(array $prop): string
    {
        $settings = self::normalizeUserTypeSettings($prop['USER_TYPE_SETTINGS'] ?? null);
        $tableName = trim((string)($settings['TABLE_NAME'] ?? $settings['table_name'] ?? ''));
        if ($tableName !== '') {
            return $tableName;
        }

        $propertyId = (int)($prop['ID'] ?? 0);
        if ($propertyId <= 0 || !Loader::includeModule('iblock')) {
            return '';
        }

        $full = \Bitrix\Iblock\PropertyTable::getList([
            'select' => ['USER_TYPE_SETTINGS'],
            'filter' => ['=ID' => $propertyId],
            'limit' => 1,
        ])->fetch();

        if (!$full) {
            return '';
        }

        $settings = self::normalizeUserTypeSettings($full['USER_TYPE_SETTINGS'] ?? null);

        return trim((string)($settings['TABLE_NAME'] ?? $settings['table_name'] ?? ''));
    }

    /**
     * @param array<string, mixed> $userField
     */
    private static function resolveUserFieldLabel(array $userField, string $lang): string
    {
        foreach (['LIST_COLUMN_LABEL', 'EDIT_FORM_LABEL', 'LIST_FILTER_LABEL'] as $key) {
            $raw = $userField[$key] ?? null;
            if (is_array($raw)) {
                $label = trim((string)($raw[$lang] ?? reset($raw) ?: ''));
                if ($label !== '') {
                    return $label;
                }
            } elseif (is_string($raw) && trim($raw) !== '') {
                $label = \Hardcode\AiContentGenerator\Helper\BitrixSerializedData::localizedLabel($raw, $lang);
                if ($label !== '') {
                    return $label;
                }

                if (!\Hardcode\AiContentGenerator\Helper\BitrixSerializedData::toArray($raw)) {
                    return trim($raw);
                }
            }
        }

        return trim((string)($userField['FIELD_NAME'] ?? ''));
    }

    private static function isLabelCandidateUserType(string $userTypeId): bool
    {
        $userTypeId = strtolower(trim($userTypeId));
        if ($userTypeId === '') {
            return false;
        }

        static $denied = [
            'file' => true,
            'boolean' => true,
            'datetime' => true,
            'date' => true,
            'integer' => true,
            'double' => true,
            'url' => true,
            'hlblock' => true,
            'iblock_element' => true,
            'iblock_section' => true,
            'employee' => true,
            'crm' => true,
            'crm_status' => true,
        ];

        if (isset($denied[$userTypeId])) {
            return false;
        }

        return in_array($userTypeId, ['string', 'enumeration'], true)
            || str_contains($userTypeId, 'string');
    }

    /**
     * @param array<int, array{id: string, label: string}> $fields
     */
    public static function pickDefaultLabelField(array $fields): string
    {
        foreach ($fields as $field) {
            if (($field['id'] ?? '') === 'UF_NAME') {
                return 'UF_NAME';
            }
        }

        return (string)($fields[0]['id'] ?? 'UF_NAME');
    }

    /**
     * @param array<string, mixed> $prop
     * @return array<int, string>
     */
    private static function extractXmlIds(array $prop): array
    {
        $value = $prop['VALUE'] ?? '';
        $items = is_array($value) ? $value : [$value];
        $xmlIds = [];

        foreach ($items as $item) {
            $xmlId = trim((string)$item);
            if ($xmlId !== '') {
                $xmlIds[] = $xmlId;
            }
        }

        return $xmlIds;
    }

    private static function resolveLabelField(int $iblockId, string $propertyCode, string $tableName): string
    {
        $fields = self::getHighloadStringFields($tableName);
        $available = [];
        foreach ($fields as $field) {
            $available[$field['id']] = true;
        }

        if ($iblockId > 0 && $propertyCode !== '') {
            $map = self::getLabelFieldMap($iblockId);
            $saved = strtoupper(trim((string)($map[$propertyCode] ?? '')));
            if ($saved !== '' && isset($available[$saved])) {
                return $saved;
            }
        }

        return self::pickDefaultLabelField($fields);
    }

    /**
     * @param array<string, mixed> $prop
     * @deprecated use resolveDirectoryTableName()
     */
    public static function getTableNameFromProperty(array $prop): string
    {
        return self::resolveDirectoryTableName($prop);
    }

    /**
     * @param mixed $settings
     * @return array<string, mixed>
     */
    private static function normalizeUserTypeSettings($settings): array
    {
        if (is_array($settings)) {
            return $settings;
        }

        if (is_string($settings) && $settings !== '') {
            return \Hardcode\AiContentGenerator\Helper\BitrixSerializedData::toArray($settings);
        }

        return [];
    }

    private static function isValidFieldName(string $field): bool
    {
        return (bool)preg_match('/^UF_[A-Z0-9_]+$/', strtoupper($field));
    }
}
