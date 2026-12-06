<?php


namespace Despi\Aiconnector\Main\Iblock\Section;

use Bitrix\Main\Loader;
use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Iblock\FieldDescriptor;
use Despi\Aiconnector\Main\Iblock\LinkedValuesReader;
use Despi\Aiconnector\Main\Iblock\UserField\UserFieldTypeResolver;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;

final class SectionReader
{
    public function __construct(
        private readonly UserFieldRegistry $userFields = new UserFieldRegistry(),
        private readonly LinkedValuesReader $linked = new LinkedValuesReader(),
    ) {
    }

    


    public function listFields(int $iblockId): array
    {
        Loader::includeModule('iblock');
        return array_merge(
            StandardFields::all(),
            SeoFields::all(),
            $this->userFieldDescriptors($iblockId),
        );
    }

    


    private function userFieldDescriptors(int $iblockId): array
    {
        
        $result = [];
        foreach ($this->userFields->getUserFields($iblockId) as $name => $field) {
            $type = $this->resolveUserFieldType($field);
            if ($type === null) {
                continue;
            }
            $multiple = ValueFormatter::asString($field['MULTIPLE'] ?? null, 'N') === 'Y';
            $isFile = $type === IblockFieldTypes::File || $type === IblockFieldTypes::FileMultiple;
            if ($multiple && $type === IblockFieldTypes::File) {
                $type = IblockFieldTypes::FileMultiple;
            }
            $title = $this->extractEditFormLabel($field) ?: ValueFormatter::asString($name);
            
            $extraFields = [];
            if ($type === IblockFieldTypes::String && !$multiple) {
                $extraFields['appendable'] = true;
            }
            $result[] = new FieldDescriptor(
                id: ValueFormatter::asString($name),
                name: $title,
                type: $type,
                isAttribute: true,
                isReadOnly: false,
                isFile: $isFile,
                multiple: $multiple,
                extraFields: $extraFields,
            );
        }
        return $result;
    }

    


    public function resolveUserFieldType(array $field): ?IblockFieldTypes
    {
        return UserFieldTypeResolver::resolveFromBitrixUserField($field);
    }

    public function readSnapshot(int $iblockId, int $sectionId): ?SectionSnapshot
    {
        Loader::includeModule('iblock');

        $section = \Bitrix\Iblock\SectionTable::getList([
            'select' => ['*'],
            'filter' => ['=ID' => $sectionId, '=IBLOCK_ID' => $iblockId],
            'limit' => 1,
        ])->fetch();

        if (!is_array($section)) {
            return null;
        }

        return $this->buildSnapshot($iblockId, $sectionId, $section);
    }

    



    public function readSnapshotsBatch(int $iblockId, array $sectionIds): array
    {
        if ($sectionIds === []) {
            return [];
        }

        Loader::includeModule('iblock');

        
        $rows = [];
        $rs = \Bitrix\Iblock\SectionTable::getList([
            'select' => ['*'],
            'filter' => ['=ID' => $sectionIds, '=IBLOCK_ID' => $iblockId],
        ]);
        while ($row = $rs->fetch()) {
            $rows[(int) ($row['ID'] ?? 0)] = $row;
        }

        $result = [];
        foreach ($sectionIds as $id) {
            if (!isset($rows[$id])) {
                continue;
            }
            $result[$id] = $this->buildSnapshot($iblockId, $id, $rows[$id]);
        }
        return $result;
    }

    


    private function buildSnapshot(int $iblockId, int $sectionId, array $section): SectionSnapshot
    {
        $rawFields = $section;
        [$rawUserFields, $userFieldFlat] = $this->readUserFieldValues($iblockId, $sectionId);
        $parentSectionData = $this->readParentSectionData($section);
        $rawSeo = $this->readSeoValues($iblockId, $sectionId);

        
        $flat = [];
        foreach ($section as $key => $value) {
            $flat[(string) $key] = $value;
        }
        foreach ($parentSectionData as $key => $value) {
            $flat[$key] = $value;
        }
        foreach ($userFieldFlat as $key => $value) {
            $flat[$key] = $value;
        }
        foreach ($rawSeo as $key => $value) {
            $flat[$key] = $value;
        }

        return new SectionSnapshot(
            iblockId: $iblockId,
            sectionId: $sectionId,
            flatData: ValueFormatter::flatten($flat),
            rawFields: $rawFields,
            rawUserFields: $rawUserFields,
            rawSeo: $rawSeo,
        );
    }

    








    private function readSeoValues(int $iblockId, int $sectionId): array
    {
        Loader::includeModule('iblock');

        
        $rows = [];
        $rs = \Bitrix\Iblock\InheritedPropertyTable::getList([
            'select' => ['CODE', 'TEMPLATE'],
            'filter' => [
                '=IBLOCK_ID' => $iblockId,
                '=ENTITY_TYPE' => 'S',
                '=ENTITY_ID' => (string) $sectionId,
            ],
        ]);
        while ($row = $rs->fetch()) {
            $code = ValueFormatter::asString($row['CODE'] ?? '');
            if ($code === '') {
                continue;
            }
            $rows[$code] = ValueFormatter::asString($row['TEMPLATE'] ?? '');
        }

        $result = [];
        foreach (SeoFields::ids() as $code) {
            $result[$code] = $rows[$code] ?? '';
        }
        return $result;
    }

    





    public function readCurrentSeoTemplate(int $iblockId, int $sectionId, string $code): ?string
    {
        Loader::includeModule('iblock');

        $row = \Bitrix\Iblock\InheritedPropertyTable::getList([
            'select' => ['TEMPLATE'],
            'filter' => [
                '=IBLOCK_ID' => $iblockId,
                '=ENTITY_TYPE' => 'S',
                '=ENTITY_ID' => (string) $sectionId,
                '=CODE' => $code,
            ],
            'limit' => 1,
        ])->fetch();

        if (!is_array($row)) {
            return null;
        }

        $template = $row['TEMPLATE'] ?? null;
        return is_string($template) ? $template : null;
    }

    







    private function readParentSectionData(array $section): array
    {
        $defaults = [
            'SECTION_ID' => '',
            'SECTION_NAME' => '',
            'SECTION_CODE' => '',
            'SECTION_CODE_PATH' => '',
        ];

        $parentId = isset($section['IBLOCK_SECTION_ID']) && is_numeric($section['IBLOCK_SECTION_ID'])
            ? (int) $section['IBLOCK_SECTION_ID']
            : 0;
        if ($parentId <= 0) {
            return $defaults;
        }

        $parent = \Bitrix\Iblock\SectionTable::getList([
            'select' => ['ID', 'NAME', 'CODE'],
            'filter' => ['=ID' => $parentId],
            'limit' => 1,
        ])->fetch();
        if (!is_array($parent)) {
            return $defaults;
        }

        return [
            'SECTION_ID' => (string) ($parent['ID'] ?? ''),
            'SECTION_NAME' => ValueFormatter::asString($parent['NAME'] ?? null),
            'SECTION_CODE' => ValueFormatter::asString($parent['CODE'] ?? null),
            'SECTION_CODE_PATH' => $this->buildSectionCodePath($parentId),
        ];
    }

    private function buildSectionCodePath(int $sectionId): string
    {
        \Bitrix\Main\Loader::includeModule('iblock');
        
        $nav = \CIBlockSection::GetNavChain(0, $sectionId, ['CODE']);
        $codes = [];
        while ($row = $nav->Fetch()) {
            $code = (string) ($row['CODE'] ?? '');
            if ($code !== '') {
                $codes[] = $code;
            }
        }
        return implode('/', $codes);
    }

    


    private function readUserFieldValues(int $iblockId, int $sectionId): array
    {
        $entityId = 'IBLOCK_' . $iblockId . '_SECTION';

        
        global $USER_FIELD_MANAGER;

        
        $values = $USER_FIELD_MANAGER->GetUserFields($entityId, $sectionId, 'ru');

        
        $rawUserFields = [];
        
        $flat = [];
        foreach ($values as $name => $field) {
            $type = $this->resolveUserFieldType($field);
            $typeStr = $type === null ? '' : $type->value;
            $multiple = ValueFormatter::asString($field['MULTIPLE'] ?? null, 'N') === 'Y';
            $rawValue = $field['VALUE'] ?? null;

            $normalized = $this->normalizeValue($rawValue, $multiple);

            $key = ValueFormatter::asString($name);
            $rawUserFields[$key] = [
                'value' => $normalized,
                'id' => isset($field['ID']) ? ValueFormatter::asInt($field['ID']) : null,
                'type' => $typeStr,
                'multiple' => $multiple,
            ];

            $rendered = $this->renderUserFieldValue($field, $type, $normalized, $multiple);
            $flat[$key] = $rendered['display'];
            if ($rendered['raw'] !== null) {
                $flat[$key . '_ID'] = $rendered['raw'];
            }
        }

        return [$rawUserFields, $flat];
    }

    private function normalizeValue(mixed $value, bool $multiple): mixed
    {
        if ($value === null || $value === false) {
            return $multiple ? [] : null;
        }

        if (!is_array($value)) {
            return $multiple ? [$value] : $value;
        }

        $clean = array_values(array_filter($value, static fn(mixed $v): bool => $v !== null && $v !== false && $v !== ''));
        if ($multiple) {
            return $clean;
        }
        return $clean === [] ? null : $clean[0];
    }

    



    private function renderUserFieldValue(array $field, ?IblockFieldTypes $type, mixed $normalized, bool $multiple): array
    {
        if ($type === null) {
            return ['display' => $normalized, 'raw' => null];
        }

        if ($type === IblockFieldTypes::List) {
            return $this->resolveDisplay(
                $normalized,
                $multiple,
                fn(int|string $v): ?string => $this->linked->resolveUfEnumValue($v),
            );
        }

        if ($type === IblockFieldTypes::IblockElementBinding) {
            $userTypeId = ValueFormatter::asString($field['USER_TYPE_ID'] ?? null);
            $resolver = $userTypeId === 'iblock_section'
                ? fn(int|string $v): ?string => $this->linked->resolveIblockSectionValue($v)
                : fn(int|string $v): ?string => $this->linked->resolveIblockElementValue($v);
            return $this->resolveDisplay($normalized, $multiple, $resolver);
        }

        if ($type === IblockFieldTypes::HlblockElementBinding) {
            $hlblockId = $this->extractHlblockId($field);
            return $this->resolveDisplay(
                $normalized,
                $multiple,
                fn(int|string $v): ?string => $this->linked->resolveHlblockDirectoryValueById($hlblockId, $v),
            );
        }

        if ($type === IblockFieldTypes::File || $type === IblockFieldTypes::FileMultiple) {
            return ['display' => '', 'raw' => $normalized];
        }

        return ['display' => $normalized, 'raw' => null];
    }

    



    private function resolveDisplay(mixed $normalized, bool $multiple, callable $resolver): array
    {
        if ($normalized === null) {
            return ['display' => null, 'raw' => null];
        }

        if ($multiple && is_array($normalized)) {
            $names = [];
            $ids = [];
            foreach ($normalized as $one) {
                if (!is_int($one) && !is_string($one)) {
                    continue;
                }
                $name = $resolver($one);
                if ($name !== null) {
                    $names[] = $name;
                }
                $ids[] = (string) $one;
            }
            return [
                'display' => implode(', ', $names),
                'raw' => implode(', ', $ids),
            ];
        }

        if (is_int($normalized) || is_string($normalized)) {
            return [
                'display' => $resolver($normalized) ?? '',
                'raw' => (string) $normalized,
            ];
        }

        return ['display' => '', 'raw' => null];
    }

    


    private function extractHlblockId(array $field): int
    {
        $settings = $field['SETTINGS'] ?? [];
        if (is_array($settings)) {
            $id = $settings['HLBLOCK_ID'] ?? $settings['HLFIELD_ID'] ?? 0;
            return is_numeric($id) ? (int) $id : 0;
        }
        return 0;
    }

    


    private function extractEditFormLabel(array $field): ?string
    {
        $label = $field['EDIT_FORM_LABEL'] ?? null;
        if (is_array($label)) {
            $ru = $label['ru'] ?? $label['en'] ?? null;
            if (is_string($ru) && $ru !== '') {
                return $ru;
            }
            foreach ($label as $value) {
                if (is_string($value) && $value !== '') {
                    return $value;
                }
            }
            return null;
        }
        return is_string($label) && $label !== '' ? $label : null;
    }

    public function readCurrentField(int $iblockId, int $sectionId, string $fieldId): mixed
    {
        Loader::includeModule('iblock');

        $row = \Bitrix\Iblock\SectionTable::getList([
            'select' => [$fieldId],
            'filter' => ['=ID' => $sectionId, '=IBLOCK_ID' => $iblockId],
            'limit' => 1,
        ])->fetch();

        if (!is_array($row)) {
            return null;
        }
        return $row[$fieldId] ?? null;
    }

    public function readCurrentUserField(int $iblockId, int $sectionId, string $userFieldName): mixed
    {
        $entityId = 'IBLOCK_' . $iblockId . '_SECTION';

        
        global $USER_FIELD_MANAGER;

        
        $values = $USER_FIELD_MANAGER->GetUserFields($entityId, $sectionId, 'ru');

        if (!isset($values[$userFieldName])) {
            return null;
        }
        return $values[$userFieldName]['VALUE'] ?? null;
    }
}
