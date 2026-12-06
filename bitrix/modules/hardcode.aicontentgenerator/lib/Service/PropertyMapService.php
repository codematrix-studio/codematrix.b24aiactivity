<?php

namespace Hardcode\AiContentGenerator\Service;

use Bitrix\Main\Application;
use CIBlockElement;

class PropertyMapService
{
    public static function getMap(int $iblockId): array
    {
        $connection = Application::getConnection();
        $rs = $connection->query(
            'SELECT MAP_TYPE, SOURCE_CODE FROM hcaig_property_map WHERE IBLOCK_ID = ' . (int)$iblockId
        );

        $map = [
            'name' => [],
            'description' => [],
            'price' => [],
            'characteristics' => [],
        ];

        while ($row = $rs->fetch()) {
            $type = (string)$row['MAP_TYPE'];
            if ($type === 'title') {
                $type = 'name';
            }
            if (!isset($map[$type])) {
                continue;
            }
            $map[$type][] = (string)$row['SOURCE_CODE'];
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $map
     * @return array<string, array<int, string>>
     */
    public static function normalizeMapInput(array $map): array
    {
        if (isset($map['title']) && !isset($map['name'])) {
            $map['name'] = $map['title'];
        }

        $normalized = [
            'name' => [],
            'description' => [],
            'price' => [],
            'characteristics' => [],
        ];

        foreach ($normalized as $type => $_) {
            if (empty($map[$type]) || !is_array($map[$type])) {
                continue;
            }
            foreach ($map[$type] as $code) {
                if (!is_string($code) && !is_numeric($code)) {
                    continue;
                }
                $code = trim((string)$code);
                if ($code !== '') {
                    $normalized[$type][] = $code;
                }
            }
        }

        return $normalized;
    }

    public static function saveMap(int $iblockId, array $map): void
    {
        if ($iblockId <= 0) {
            throw new \RuntimeException('Не выбран инфоблок для сохранения сопоставления');
        }

        $map = self::normalizeMapInput($map);
        $connection = Application::getConnection();
        $helper = $connection->getSqlHelper();
        $connection->queryExecute('DELETE FROM hcaig_property_map WHERE IBLOCK_ID = ' . (int)$iblockId);

        foreach ($map as $type => $codes) {
            if (!is_array($codes)) {
                continue;
            }
            foreach ($codes as $code) {
                $connection->queryExecute(
                    'INSERT INTO hcaig_property_map (IBLOCK_ID, MAP_TYPE, SOURCE_CODE) VALUES ('
                    . (int)$iblockId . ', '
                    . $helper->convertToDbString((string)$type) . ', '
                    . $helper->convertToDbString((string)$code) . ')'
                );
            }
        }
    }

    public static function buildElementContext(int $iblockId, int $elementId): array
    {
        IblockCatalogService::ensureIblock();
        $map = self::getMap($iblockId);
        $context = [];

        $element = CIBlockElement::GetList([], ['ID' => $elementId], false, false, ['ID', 'NAME', 'PREVIEW_TEXT', 'DETAIL_TEXT'])->Fetch();
        if (!$element) {
            return $context;
        }

        $context['NAME'] = (string)$element['NAME'];

        foreach (['PREVIEW_TEXT', 'DETAIL_TEXT'] as $fieldCode) {
            $value = trim(strip_tags((string)($element[$fieldCode] ?? '')));
            if ($value !== '') {
                $context[$fieldCode] = $value;
            }
        }

        foreach ($map as $type => $codes) {
            foreach ($codes as $code) {
                $value = self::resolveValue($elementId, $iblockId, $code, $element);
                if ($value !== '') {
                    $contextKey = self::mapTypeToContextKey((string)$type);
                    $context[$contextKey] = ($context[$contextKey] ?? '') . ($context[$contextKey] ? '; ' : '') . $value;
                }
            }
        }

        $priceInfo = IblockCatalogService::getElementPrice($iblockId, $elementId);
        if ($priceInfo['formatted'] !== '') {
            $context['PRICE'] = $priceInfo['formatted'];
        }
        if ($priceInfo['currency'] !== '') {
            $context['CURRENCY_ID'] = $priceInfo['currency'];
        }

        if (!empty($context['CHARACTERISTICS'])) {
            $context['PROPERTIES'] = $context['CHARACTERISTICS'];
        }

        self::appendElementPropertiesContext($context, $iblockId, $elementId);

        return $context;
    }

    /**
     * @param array<string, string> $context
     */
    private static function appendElementPropertiesContext(array &$context, int $iblockId, int $elementId): void
    {
        $rs = CIBlockElement::GetProperty($iblockId, $elementId, ['sort' => 'asc'], []);
        while ($prop = $rs->Fetch()) {
            $code = strtoupper(trim((string)($prop['CODE'] ?? '')));
            if ($code === '') {
                continue;
            }

            $value = self::formatPropertyValue($prop, $iblockId);
            if ($value === '') {
                continue;
            }

            if (!empty($context[$code])) {
                $context[$code] .= '; ' . $value;
            } else {
                $context[$code] = $value;
            }
        }
    }

    /**
     * @param array<string, mixed> $prop
     */
    private static function formatPropertyValue(array $prop, int $iblockId = 0): string
    {
        $type = (string)($prop['PROPERTY_TYPE'] ?? '');
        $iblockId = $iblockId > 0 ? $iblockId : (int)($prop['IBLOCK_ID'] ?? 0);

        if ($type === 'L') {
            $enumValue = trim((string)($prop['VALUE_ENUM'] ?? ''));
            if ($enumValue !== '') {
                return $enumValue;
            }
        }

        if ($type === 'E') {
            $linkedId = (int)($prop['VALUE'] ?? 0);
            if ($linkedId > 0) {
                $linked = CIBlockElement::GetList([], ['ID' => $linkedId], false, false, ['NAME'])->Fetch();
                if ($linked) {
                    return trim(strip_tags((string)($linked['NAME'] ?? '')));
                }
            }

            return '';
        }

        if ($type === 'S' && strtolower((string)($prop['USER_TYPE'] ?? '')) === 'directory') {
            return DirectoryLabelService::formatPropertyDisplayValue($prop, $iblockId);
        }

        $value = $prop['VALUE'] ?? '';
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $item) {
                $part = trim(strip_tags((string)$item));
                if ($part !== '') {
                    $parts[] = $part;
                }
            }

            return implode(', ', $parts);
        }

        return trim(strip_tags((string)$value));
    }

    private static function mapTypeToContextKey(string $type): string
    {
        return match ($type) {
            'name', 'title' => 'NAME',
            'characteristics' => 'CHARACTERISTICS',
            default => strtoupper($type),
        };
    }

    private static function resolveValue(int $elementId, int $iblockId, string $code, array $element): string
    {
        if (isset($element[$code])) {
            return trim(strip_tags((string)$element[$code]));
        }

        if (str_starts_with($code, 'PROPERTY_')) {
            $code = substr($code, 9);
        }

        $parts = [];
        $rs = CIBlockElement::GetProperty($iblockId, $elementId, [], ['CODE' => $code]);
        while ($prop = $rs->Fetch()) {
            $value = self::formatPropertyValue($prop, $iblockId);
            if ($value !== '') {
                $parts[] = $value;
            }
        }

        return implode(', ', array_values(array_unique($parts)));
    }

    public static function buildProductName(int $iblockId, int $elementId): string
    {
        IblockCatalogService::ensureIblock();
        $map = self::getMap($iblockId);
        $element = CIBlockElement::GetList(
            [],
            ['ID' => $elementId, 'IBLOCK_ID' => $iblockId],
            false,
            false,
            ['ID', 'NAME', 'PREVIEW_TEXT', 'DETAIL_TEXT']
        )->Fetch();

        if (!$element) {
            return '';
        }

        foreach ($map['name'] ?? [] as $code) {
            $value = self::resolveMappedPlainValue($iblockId, $elementId, (string)$code, $element);
            if ($value !== '') {
                return $value;
            }
        }

        return trim((string)($element['NAME'] ?? ''));
    }

    public static function buildSpecificationsText(int $iblockId, int $elementId, bool $forSeoPro = false): string
    {
        IblockCatalogService::ensureIblock();
        $map = self::getMap($iblockId);
        $element = CIBlockElement::GetList(
            [],
            ['ID' => $elementId, 'IBLOCK_ID' => $iblockId],
            false,
            false,
            ['ID', 'NAME', 'PREVIEW_TEXT', 'DETAIL_TEXT']
        )->Fetch();

        if (!$element) {
            return '';
        }

        $lines = [];
        $hasPriceLine = false;
        $mapTypes = $forSeoPro ? ['characteristics'] : ['description', 'price', 'characteristics'];

        foreach ($mapTypes as $mapType) {
            foreach ($map[$mapType] ?? [] as $code) {
                $line = self::buildSpecificationLine($iblockId, $elementId, (string)$code, $element);
                if ($line === '') {
                    continue;
                }
                $lines[] = $line;
                if ($mapType === 'price') {
                    $hasPriceLine = true;
                }
            }
        }

        if (!$forSeoPro && !$hasPriceLine) {
            $priceInfo = IblockCatalogService::getElementPrice($iblockId, $elementId);
            if ($priceInfo['formatted'] !== '') {
                $lines[] = 'Цена: ' . $priceInfo['formatted'];
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $element
     * @return array{label: string, value: string}
     */
    private static function resolveFieldLine(int $iblockId, int $elementId, string $code, array $element): array
    {
        $propCode = str_starts_with($code, 'PROPERTY_') ? substr($code, 9) : $code;

        if (isset($element[$code]) || isset($element[$propCode])) {
            $label = self::resolveFieldLabel($propCode);
            $value = trim(strip_tags((string)($element[$code] ?? $element[$propCode] ?? '')));

            return ['label' => $label, 'value' => $value];
        }

        $property = self::fetchPropertyValues($iblockId, $elementId, $propCode);

        return [
            'label' => $property['label'],
            'value' => $property['value'],
        ];
    }

    /**
     * @return array{label: string, value: string}
     */
    private static function fetchPropertyValues(int $iblockId, int $elementId, string $propCode): array
    {
        $label = $propCode;
        $parts = [];
        $rs = CIBlockElement::GetProperty($iblockId, $elementId, ['sort' => 'asc'], ['CODE' => $propCode]);
        while ($prop = $rs->Fetch()) {
            $value = self::formatPropertyValue($prop, $iblockId);
            if ($value !== '') {
                $parts[] = $value;
            }
            if (!empty($prop['NAME'])) {
                $label = trim((string)$prop['NAME']);
            }
        }

        return [
            'label' => $label,
            'value' => implode(', ', array_values(array_unique($parts))),
        ];
    }

    /**
     * @param array<string, mixed> $element
     */
    private static function resolveMappedPlainValue(int $iblockId, int $elementId, string $code, array $element): string
    {
        return self::resolveFieldLine($iblockId, $elementId, $code, $element)['value'];
    }

    /**
     * @param array<string, mixed> $element
     */
    private static function buildSpecificationLine(int $iblockId, int $elementId, string $code, array $element): string
    {
        $line = self::resolveFieldLine($iblockId, $elementId, $code, $element);
        if ($line['value'] === '') {
            return '';
        }

        return $line['label'] . ': ' . $line['value'];
    }

    private static function resolveFieldLabel(string $code): string
    {
        return match ($code) {
            'NAME' => 'Название',
            'PREVIEW_TEXT' => 'Анонс',
            'DETAIL_TEXT' => 'Описание',
            default => $code,
        };
    }
}
