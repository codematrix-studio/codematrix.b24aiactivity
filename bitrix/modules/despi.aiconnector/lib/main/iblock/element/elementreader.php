<?php


namespace Despi\Aiconnector\Main\Iblock\Element;

use Bitrix\Main\Loader;
use Despi\Aiconnector\Main\Enum\IblockFieldTypes;
use Despi\Aiconnector\Main\Iblock\FieldDescriptor;
use Despi\Aiconnector\Main\Iblock\LinkedValuesReader;
use Despi\Aiconnector\Main\Iblock\ValueFormatter;

final class ElementReader
{
    public function __construct(
        private readonly PropertyRegistry $properties = new PropertyRegistry(),
        private readonly LinkedValuesReader $linked = new LinkedValuesReader(),
    ) {
    }

    




    public function listFields(int $iblockId): array
    {
        Loader::includeModule('iblock');

        return array_merge(
            StandardFields::all(),
            SeoFields::all(),
            $this->propertyDescriptors($iblockId),
        );
    }

    


    private function propertyDescriptors(int $iblockId): array
    {
        
        $result = [];
        foreach ($this->properties->getProperties($iblockId) as $prop) {
            $type = $this->resolvePropertyType($prop);
            if ($type === null) {
                continue;
            }
            $multiple = ValueFormatter::asString($prop['MULTIPLE'] ?? null, 'N') === 'Y';
            $isFile = $type === IblockFieldTypes::File || $type === IblockFieldTypes::FileMultiple;
            if ($multiple && $type === IblockFieldTypes::File) {
                $type = IblockFieldTypes::FileMultiple;
            }
            $userType = ValueFormatter::asString($prop['USER_TYPE'] ?? null);
            
            $extraFields = [];
            if ($type === IblockFieldTypes::String && !$multiple) {
                $extraFields['appendable'] = true;
            }
            if ($userType === 'HTML') {
                $extraFields['is_html_text'] = true;
            }
            $result[] = new FieldDescriptor(
                id: ValueFormatter::asString($prop['ID'] ?? null),
                name: ValueFormatter::asString($prop['NAME'] ?? null),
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

    


    public function resolvePropertyType(array $prop): ?IblockFieldTypes
    {
        $propType = ValueFormatter::asString($prop['PROPERTY_TYPE'] ?? null);
        $userType = ValueFormatter::asString($prop['USER_TYPE'] ?? null);

        if ($propType === 'F') {
            $multiple = ValueFormatter::asString($prop['MULTIPLE'] ?? null, 'N') === 'Y';
            return $multiple ? IblockFieldTypes::FileMultiple : IblockFieldTypes::File;
        }

        return match (true) {
            $propType === 'S' && $userType === '' => IblockFieldTypes::String,
            $propType === 'S' && $userType === 'HTML' => IblockFieldTypes::String,
            $propType === 'S' && $userType === 'DateTime' => IblockFieldTypes::DateTime,
            $propType === 'S' && $userType === 'Date' => IblockFieldTypes::Date,
            $propType === 'S' && $userType === 'directory' => IblockFieldTypes::HlblockElementBinding,
            $propType === 'N' => IblockFieldTypes::Double,
            $propType === 'L' => IblockFieldTypes::List,
            $propType === 'E' => IblockFieldTypes::IblockElementBinding,
            default => null,
        };
    }

    


    public function readSnapshot(int $iblockId, int $elementId): ?ElementSnapshot
    {
        Loader::includeModule('iblock');

        $element = \Bitrix\Iblock\ElementTable::getList([
            'select' => ['*'],
            'filter' => ['=ID' => $elementId, '=IBLOCK_ID' => $iblockId],
            'limit' => 1,
        ])->fetch();

        if (!is_array($element)) {
            return null;
        }

        return $this->buildSnapshot($iblockId, $elementId, $element);
    }

    





    public function readSnapshotsBatch(int $iblockId, array $elementIds): array
    {
        if ($elementIds === []) {
            return [];
        }

        Loader::includeModule('iblock');

        
        $rows = [];
        $rs = \Bitrix\Iblock\ElementTable::getList([
            'select' => ['*'],
            'filter' => ['=ID' => $elementIds, '=IBLOCK_ID' => $iblockId],
        ]);
        while ($row = $rs->fetch()) {
            $rows[ValueFormatter::asInt($row['ID'] ?? null)] = $row;
        }

        $result = [];
        foreach ($elementIds as $id) {
            if (!isset($rows[$id])) {
                continue;
            }
            $result[$id] = $this->buildSnapshot($iblockId, $id, $rows[$id]);
        }
        return $result;
    }

    


    private function buildSnapshot(int $iblockId, int $elementId, array $element): ElementSnapshot
    {
        $rawFields = $element;
        $sectionData = $this->readMainSectionData($elementId);
        [$rawProperties, $propertyFlat] = $this->readProperties($iblockId, $elementId);
        $rawSeo = $this->readSeoValues($iblockId, $elementId);

        
        $flat = [];
        foreach ($element as $key => $value) {
            $flat[(string) $key] = $value;
        }
        foreach ($sectionData as $key => $value) {
            $flat[$key] = $value;
        }
        foreach ($propertyFlat as $key => $value) {
            $flat[$key] = $value;
        }
        foreach ($rawSeo as $key => $value) {
            $flat[$key] = $value;
        }

        return new ElementSnapshot(
            iblockId: $iblockId,
            elementId: $elementId,
            flatData: ValueFormatter::flatten($flat),
            rawFields: $rawFields,
            rawProperties: $rawProperties,
            sectionData: $sectionData,
            rawSeo: $rawSeo,
        );
    }

    












    private function readSeoValues(int $iblockId, int $elementId): array
    {
        Loader::includeModule('iblock');

        
        $rows = [];
        $rs = \Bitrix\Iblock\InheritedPropertyTable::getList([
            'select' => ['CODE', 'TEMPLATE'],
            'filter' => [
                '=IBLOCK_ID' => $iblockId,
                '=ENTITY_TYPE' => 'E',
                '=ENTITY_ID' => (string) $elementId,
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

    








    public function readCurrentSeoTemplate(int $iblockId, int $elementId, string $code): ?string
    {
        Loader::includeModule('iblock');

        $row = \Bitrix\Iblock\InheritedPropertyTable::getList([
            'select' => ['TEMPLATE'],
            'filter' => [
                '=IBLOCK_ID' => $iblockId,
                '=ENTITY_TYPE' => 'E',
                '=ENTITY_ID' => (string) $elementId,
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

    


    private function readProperties(int $iblockId, int $elementId): array
    {
        $values = \CIBlockElement::GetPropertyValues($iblockId, ['ID' => $elementId], true)->Fetch();
        if (!is_array($values)) {
            return [[], []];
        }

        
        $rawProperties = [];
        
        $flat = [];

        foreach ($this->properties->getProperties($iblockId) as $prop) {
            $propId = ValueFormatter::asInt($prop['ID'] ?? null);
            if ($propId <= 0) {
                continue;
            }
            $multiple = ValueFormatter::asString($prop['MULTIPLE'] ?? null, 'N') === 'Y';
            $type = $this->resolvePropertyType($prop);
            $typeStr = $type === null ? '' : $type->value;
            $rawValue = $values[$propId] ?? null;

            $normalized = $this->normalizePropertyValue($rawValue, $multiple);

            $rawProperties[$propId] = [
                'value' => $normalized,
                'id' => $propId,
                'type' => $typeStr,
                'multiple' => $multiple,
            ];

            $rendered = $this->renderPropertyValue($prop, $normalized, $multiple);

            
            $flatKey = 'PROPERTY_' . $propId;
            $flat[$flatKey] = $rendered['display'];
            if ($rendered['raw'] !== null) {
                $flat[$flatKey . '_ID'] = $rendered['raw'];
            }
        }

        return [$rawProperties, $flat];
    }

    private function normalizePropertyValue(mixed $value, bool $multiple): mixed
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

    



    private function renderPropertyValue(array $prop, mixed $normalized, bool $multiple): array
    {
        $type = $this->resolvePropertyType($prop);

        if ($type === null) {
            return ['display' => $normalized, 'raw' => null];
        }

        if ($type === IblockFieldTypes::List) {
            $propId = ValueFormatter::asInt($prop['ID'] ?? null);
            return $this->resolveDisplay(
                $normalized,
                $multiple,
                fn(int|string $v): ?string => $this->linked->resolveEnumValue($propId, $v),
            );
        }

        if ($type === IblockFieldTypes::IblockElementBinding) {
            return $this->resolveDisplay(
                $normalized,
                $multiple,
                fn(int|string $v): ?string => $this->linked->resolveIblockElementValue($v),
            );
        }

        if ($type === IblockFieldTypes::HlblockElementBinding) {
            $tableName = $this->extractDirectoryTableName($prop);
            return $this->resolveDisplay(
                $normalized,
                $multiple,
                fn(int|string $v): ?string => $this->linked->resolveHlblockDirectoryValueByTableName($tableName, $v),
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

    


    private function extractDirectoryTableName(array $prop): string
    {
        $settings = $prop['USER_TYPE_SETTINGS_LIST'] ?? $prop['USER_TYPE_SETTINGS'] ?? [];
        if (is_string($settings)) {
            $settings = unserialize($settings, ['allowed_classes' => false]);
            if (!is_array($settings)) {
                $settings = [];
            }
        }
        if (!is_array($settings)) {
            return '';
        }
        $table = $settings['TABLE_NAME'] ?? '';
        return is_string($table) ? $table : '';
    }

    


    private function readMainSectionData(int $elementId): array
    {
        $data = [
            'SECTION_ID' => null,
            'SECTION_NAME' => null,
            'SECTION_CODE' => null,
        ];

        $rs = \CIBlockElement::GetElementGroups($elementId, true, ['ID', 'NAME', 'CODE']);
        $section = $rs->Fetch();
        if (is_array($section)) {
            $data['SECTION_ID'] = ValueFormatter::asInt($section['ID'] ?? null);
            $data['SECTION_NAME'] = $section['NAME'] ?? null;
            $data['SECTION_CODE'] = $section['CODE'] ?? null;
        }

        return $data;
    }

    public function readCurrentField(int $iblockId, int $elementId, string $fieldId): mixed
    {
        Loader::includeModule('iblock');

        $row = \Bitrix\Iblock\ElementTable::getList([
            'select' => [$fieldId],
            'filter' => ['=ID' => $elementId, '=IBLOCK_ID' => $iblockId],
            'limit' => 1,
        ])->fetch();

        if (!is_array($row)) {
            return null;
        }

        return $row[$fieldId] ?? null;
    }

    





    public function readCurrentProperty(int $iblockId, int $elementId, array $propertyMeta): mixed
    {
        $raw = $this->readCurrentPropertyRaw($iblockId, $elementId, $propertyMeta);
        if (!$this->isSingleHtmlProperty($propertyMeta)) {
            return $raw;
        }

        $html = HtmlPropertyValue::fromRaw($raw);
        return $html === null ? null : $html['text'];
    }

    






    public function readCurrentHtmlProperty(int $iblockId, int $elementId, array $propertyMeta): ?array
    {
        return HtmlPropertyValue::fromRaw($this->readCurrentPropertyRaw($iblockId, $elementId, $propertyMeta));
    }

    


    private function readCurrentPropertyRaw(int $iblockId, int $elementId, array $propertyMeta): mixed
    {
        Loader::includeModule('iblock');

        $values = \CIBlockElement::GetPropertyValues($iblockId, ['ID' => $elementId], true)->Fetch();
        if (!is_array($values)) {
            return null;
        }

        $propId = ValueFormatter::asInt($propertyMeta['ID'] ?? null);
        return $values[$propId] ?? null;
    }

    


    private function isSingleHtmlProperty(array $propertyMeta): bool
    {
        return ValueFormatter::asString($propertyMeta['USER_TYPE'] ?? null) === 'HTML'
            && ValueFormatter::asString($propertyMeta['MULTIPLE'] ?? null, 'N') !== 'Y';
    }
}
