<?php


namespace Despi\Aiconnector\Main\Iblock;

use Bitrix\Highloadblock\HighloadBlockTable;
use Bitrix\Main\Loader;

final class LinkedValuesReader
{
    




    public function fetchEnumValues(int $propertyId, int $limit, int $offset): array
    {
        Loader::includeModule('iblock');

        
        $all = [];

        $rs = \CIBlockPropertyEnum::GetList(
            ['SORT' => 'ASC', 'VALUE' => 'ASC'],
            ['PROPERTY_ID' => $propertyId],
        );

        while ($row = $rs->Fetch()) {
            $all[] = [
                'name' => (string) ($row['VALUE'] ?? ''),
                'value' => (int) ($row['ID'] ?? 0),
            ];
        }

        return [
            'items' => array_slice($all, $offset, $limit > 0 ? $limit : null),
            'total' => count($all),
        ];
    }

    




    public function fetchUfEnumValues(int $userFieldId, int $limit, int $offset): array
    {
        
        $all = [];

        $rs = \CUserFieldEnum::GetList(
            ['SORT' => 'ASC', 'VALUE' => 'ASC'],
            ['USER_FIELD_ID' => $userFieldId],
        );

        while ($row = $rs->Fetch()) {
            $all[] = [
                'name' => (string) ($row['VALUE'] ?? ''),
                'value' => (int) ($row['ID'] ?? 0),
            ];
        }

        return [
            'items' => array_slice($all, $offset, $limit > 0 ? $limit : null),
            'total' => count($all),
        ];
    }

    




    public function fetchIblockElements(int $linkIblockId, int $limit, int $offset): array
    {
        Loader::includeModule('iblock');

        $filter = ['=IBLOCK_ID' => $linkIblockId];
        $total = (int) \Bitrix\Iblock\ElementTable::getCount($filter);

        $params = [
            'select' => ['ID', 'NAME'],
            'filter' => $filter,
            'order' => ['NAME' => 'ASC'],
        ];
        if ($limit > 0) {
            $params['limit'] = $limit;
        }
        if ($offset > 0) {
            $params['offset'] = $offset;
        }

        
        $items = [];
        $rs = \Bitrix\Iblock\ElementTable::getList($params);
        while ($row = $rs->fetch()) {
            $items[] = [
                'name' => (string) ($row['NAME'] ?? ''),
                'value' => (int) ($row['ID'] ?? 0),
            ];
        }

        return ['items' => $items, 'total' => $total];
    }

    




    public function fetchIblockSections(int $linkIblockId, int $limit, int $offset): array
    {
        Loader::includeModule('iblock');

        $filter = ['=IBLOCK_ID' => $linkIblockId];
        $total = (int) \Bitrix\Iblock\SectionTable::getCount($filter);

        $params = [
            'select' => ['ID', 'NAME'],
            'filter' => $filter,
            'order' => ['NAME' => 'ASC'],
        ];
        if ($limit > 0) {
            $params['limit'] = $limit;
        }
        if ($offset > 0) {
            $params['offset'] = $offset;
        }

        
        $items = [];
        $rs = \Bitrix\Iblock\SectionTable::getList($params);
        while ($row = $rs->fetch()) {
            $items[] = [
                'name' => (string) ($row['NAME'] ?? ''),
                'value' => (int) ($row['ID'] ?? 0),
            ];
        }

        return ['items' => $items, 'total' => $total];
    }

    




    public function fetchHlblockDirectoryByTableName(string $tableName, int $limit, int $offset): array
    {
        if ($tableName === '') {
            return ['items' => [], 'total' => 0];
        }

        Loader::includeModule('highloadblock');

        $hlblock = HighloadBlockTable::getList([
            'filter' => ['=TABLE_NAME' => $tableName],
            'limit' => 1,
        ])->fetch();

        if ($hlblock === false) {
            return ['items' => [], 'total' => 0];
        }

        
        return $this->fetchHlblockEntries($hlblock, $limit, $offset);
    }

    




    public function fetchHlblockDirectoryById(int $hlblockId, int $limit, int $offset): array
    {
        if ($hlblockId <= 0) {
            return ['items' => [], 'total' => 0];
        }

        Loader::includeModule('highloadblock');

        $hlblock = HighloadBlockTable::getList([
            'filter' => ['=ID' => $hlblockId],
            'limit' => 1,
        ])->fetch();

        if ($hlblock === false) {
            return ['items' => [], 'total' => 0];
        }

        
        return $this->fetchHlblockEntries($hlblock, $limit, $offset);
    }

    



    private function fetchHlblockEntries(array $hlblock, int $limit, int $offset): array
    {
        HighloadBlockTable::compileEntity($hlblock);

        
        $entityClass = $hlblock['NAME'] . 'Table';

        $displayField = $this->resolveHlblockDisplayField((int) $hlblock['ID']);

        $select = ['ID'];
        if ($displayField !== 'ID') {
            $select[] = $displayField;
        }

        $total = (int) $entityClass::getCount();

        $params = [
            'select' => $select,
            'order' => ['ID' => 'ASC'],
        ];
        if ($limit > 0) {
            $params['limit'] = $limit;
        }
        if ($offset > 0) {
            $params['offset'] = $offset;
        }

        
        $items = [];
        $rs = $entityClass::getList($params);
        while ($row = $rs->fetch()) {
            $name = $displayField !== 'ID'
                ? (string) ($row[$displayField] ?? $row['ID'] ?? '')
                : (string) ($row['ID'] ?? '');
            $items[] = [
                'name' => $name,
                'value' => (int) ($row['ID'] ?? 0),
            ];
        }

        return ['items' => $items, 'total' => $total];
    }

    private function resolveHlblockDisplayField(int $hlblockId): string
    {
        $entityId = 'HLBLOCK_' . $hlblockId;

        
        global $USER_FIELD_MANAGER;

        
        $userFields = $USER_FIELD_MANAGER->GetUserFields($entityId);

        if (isset($userFields['UF_NAME'])) {
            return 'UF_NAME';
        }

        foreach ($userFields as $fieldName => $field) {
            if (($field['USER_TYPE_ID'] ?? '') === 'string' && ($field['MULTIPLE'] ?? 'N') === 'N') {
                return $fieldName;
            }
        }

        return 'ID';
    }

    


    public function resolveEnumValue(int $propertyId, int|string $value): ?string
    {
        $intValue = (int) $value;
        if ($intValue <= 0) {
            return null;
        }

        Loader::includeModule('iblock');

        $row = \CIBlockPropertyEnum::GetByID($intValue);
        if (!is_array($row)) {
            return null;
        }
        $val = $row['VALUE'] ?? null;
        return is_string($val) ? $val : null;
    }

    public function resolveUfEnumValue(int|string $value): ?string
    {
        $intValue = (int) $value;
        if ($intValue <= 0) {
            return null;
        }

        $rs = \CUserFieldEnum::GetList([], ['ID' => $intValue]);
        $row = $rs->Fetch();
        if ($row === false) {
            return null;
        }

        $val = $row['VALUE'] ?? null;
        return is_string($val) ? $val : null;
    }

    public function resolveIblockElementValue(int|string $value): ?string
    {
        $intValue = (int) $value;
        if ($intValue <= 0) {
            return null;
        }

        Loader::includeModule('iblock');

        $row = \Bitrix\Iblock\ElementTable::getList([
            'select' => ['NAME'],
            'filter' => ['=ID' => $intValue],
            'limit' => 1,
        ])->fetch();

        if ($row === false) {
            return null;
        }

        $val = $row['NAME'] ?? null;
        return is_string($val) ? $val : null;
    }

    public function resolveIblockSectionValue(int|string $value): ?string
    {
        $intValue = (int) $value;
        if ($intValue <= 0) {
            return null;
        }

        Loader::includeModule('iblock');

        $row = \Bitrix\Iblock\SectionTable::getList([
            'select' => ['NAME'],
            'filter' => ['=ID' => $intValue],
            'limit' => 1,
        ])->fetch();

        if ($row === false) {
            return null;
        }

        $val = $row['NAME'] ?? null;
        return is_string($val) ? $val : null;
    }

    public function resolveHlblockDirectoryValueByTableName(string $tableName, int|string $value): ?string
    {
        if ($tableName === '') {
            return null;
        }

        Loader::includeModule('highloadblock');

        $hlblock = HighloadBlockTable::getList([
            'filter' => ['=TABLE_NAME' => $tableName],
            'limit' => 1,
        ])->fetch();

        if ($hlblock === false) {
            return null;
        }

        
        return $this->resolveHlblockEntryName($hlblock, $value);
    }

    




    public function resolveHlblockXmlIdByTableName(string $tableName, int|string $value): ?string
    {
        if ($tableName === '') {
            return null;
        }

        $intValue = (int) $value;
        if ($intValue <= 0) {
            return null;
        }

        Loader::includeModule('highloadblock');

        $hlblock = HighloadBlockTable::getList([
            'filter' => ['=TABLE_NAME' => $tableName],
            'limit' => 1,
        ])->fetch();

        if ($hlblock === false) {
            return null;
        }

        HighloadBlockTable::compileEntity($hlblock);
        
        $entityClass = $hlblock['NAME'] . 'Table';

        $row = $entityClass::getList([
            'select' => ['UF_XML_ID'],
            'filter' => ['=ID' => $intValue],
            'limit' => 1,
        ])->fetch();

        if ($row === false) {
            return null;
        }

        $xmlId = $row['UF_XML_ID'] ?? null;
        return is_string($xmlId) && $xmlId !== '' ? $xmlId : null;
    }

    public function resolveHlblockDirectoryValueById(int $hlblockId, int|string $value): ?string
    {
        if ($hlblockId <= 0) {
            return null;
        }

        Loader::includeModule('highloadblock');

        $hlblock = HighloadBlockTable::getList([
            'filter' => ['=ID' => $hlblockId],
            'limit' => 1,
        ])->fetch();

        if ($hlblock === false) {
            return null;
        }

        
        return $this->resolveHlblockEntryName($hlblock, $value);
    }

    


    private function resolveHlblockEntryName(array $hlblock, int|string $value): ?string
    {
        $intValue = (int) $value;
        if ($intValue <= 0) {
            return null;
        }

        HighloadBlockTable::compileEntity($hlblock);

        
        $entityClass = $hlblock['NAME'] . 'Table';

        $displayField = $this->resolveHlblockDisplayField((int) $hlblock['ID']);

        $select = ['ID'];
        if ($displayField !== 'ID') {
            $select[] = $displayField;
        }

        $row = $entityClass::getList([
            'select' => $select,
            'filter' => ['=ID' => $intValue],
            'limit' => 1,
        ])->fetch();

        if ($row === false) {
            return null;
        }

        if ($displayField === 'ID') {
            return (string) ($row['ID'] ?? '');
        }

        $val = $row[$displayField] ?? null;
        return is_string($val) ? $val : null;
    }
}
